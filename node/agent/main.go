package main

import (
	"bufio"
	"bytes"
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"errors"
	"flag"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"os/signal"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
	"syscall"
	"time"
)

type config struct {
	Controller string `json:"controller"`
	Key        string `json:"key"`
}
type iface struct {
	Name      string   `json:"name"`
	Addresses []string `json:"addresses"`
}

var client = &http.Client{Timeout: 12 * time.Second, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}

func origin(s string) (string, error) {
	u, e := url.Parse(s)
	if e != nil || u.Scheme != "https" || u.Hostname() == "" || u.User != nil || u.RawQuery != "" || u.Fragment != "" || (u.Path != "" && u.Path != "/") {
		return "", errors.New("controller must be an HTTPS origin")
	}
	return strings.TrimRight(s, "/"), nil
}
func post(c config, route string, payload any, authenticated bool) error {
	b, e := json.Marshal(payload)
	if e != nil {
		return e
	}
	r, e := http.NewRequest("POST", c.Controller+"/api/v1/agent/"+route, bytes.NewReader(b))
	if e != nil {
		return e
	}
	r.Header.Set("Content-Type", "application/json")
	r.Header.Set("Accept", "application/json")
	if authenticated {
		r.Header.Set("Authorization", "Bearer "+c.Key)
	}
	resp, e := client.Do(r)
	if e != nil {
		return e
	}
	defer resp.Body.Close()
	io.Copy(io.Discard, io.LimitReader(resp.Body, 8192))
	if resp.StatusCode != 200 {
		return fmt.Errorf("%s returned HTTP %d", route, resp.StatusCode)
	}
	return nil
}
func path() (string, error) {
	d, e := os.UserConfigDir()
	return filepath.Join(d, "host-node", "config.json"), e
}
func save(p string, c config) error {
	if e := os.MkdirAll(filepath.Dir(p), 0700); e != nil {
		return e
	}
	b, e := json.Marshal(c)
	if e != nil {
		return e
	}
	f, e := os.OpenFile(p, os.O_WRONLY|os.O_CREATE|os.O_EXCL, 0600)
	if e != nil {
		return e
	}
	_, e = f.Write(b)
	ce := f.Close()
	if e != nil {
		return e
	}
	return ce
}
func enroll(args []string) error {
	fs := flag.NewFlagSet("enroll", flag.ContinueOnError)
	s := fs.String("controller", "", "HTTPS controller origin")
	if e := fs.Parse(args); e != nil {
		return e
	}
	u, e := origin(*s)
	if e != nil {
		return e
	}
	p, e := path()
	if e != nil {
		return e
	}
	if _, e = os.Stat(p); !os.IsNotExist(e) {
		return errors.New("config already exists; see manual for re-enrollment")
	}
	fmt.Print("Enrollment token (one-time): ")
	t, e := bufio.NewReader(os.Stdin).ReadString('\n')
	if e != nil && e != io.EOF {
		return e
	}
	t = strings.TrimSpace(t)
	if len(t) != 64 {
		return errors.New("invalid token length")
	}
	if _, e = hex.DecodeString(t); e != nil {
		return errors.New("invalid token")
	}
	k := make([]byte, 32)
	if _, e = rand.Read(k); e != nil {
		return e
	}
	c := config{u, hex.EncodeToString(k)}
	if e = save(p, c); e != nil {
		return e
	}
	if e = post(c, "enroll", map[string]string{"token": t, "agent_key": c.Key}, false); e != nil {
		return fmt.Errorf("enrollment uncertain; configuration retained; check dashboard before retrying: %w", e)
	}
	fmt.Println("Enrolled. Starting monitoring; Ctrl+C stops it.")
	return run(c)
}
func load() (config, error) {
	var c config
	p, e := path()
	if e != nil {
		return c, e
	}
	b, e := os.ReadFile(p)
	if e != nil {
		return c, e
	}
	e = json.Unmarshal(b, &c)
	if e != nil {
		return c, e
	}
	c.Controller, e = origin(c.Controller)
	return c, e
}
func read(p string) string   { b, _ := os.ReadFile(p); return string(b) }
func number(s string) uint64 { n, _ := strconv.ParseUint(s, 10, 64); return n }
func cpu() (uint64, uint64) {
	l := strings.Split(read("/proc/stat"), "\n")[0]
	f := strings.Fields(l)
	if len(f) < 5 {
		return 0, 0
	}
	var total uint64
	for i := 1; i < len(f) && i <= 8; i++ {
		total += number(f[i])
	}
	idle := number(f[4])
	if len(f) > 5 {
		idle += number(f[5])
	}
	return total, idle
}
func metrics() map[string]any {
	h, _ := os.Hostname()
	if h == "" {
		h = "unknown"
	}
	osname := "Linux"
	for _, l := range strings.Split(read("/etc/os-release"), "\n") {
		if strings.HasPrefix(l, "PRETTY_NAME=") {
			osname = strings.Trim(strings.TrimPrefix(l, "PRETTY_NAME="), "\"")
		}
	}
	m := map[string]uint64{}
	for _, l := range strings.Split(read("/proc/meminfo"), "\n") {
		f := strings.Fields(l)
		if len(f) > 1 {
			m[strings.TrimSuffix(f[0], ":")] = number(f[1]) * 1024
		}
	}
	var st syscall.Statfs_t
	if err := syscall.Statfs("/", &st); err != nil {
		st = syscall.Statfs_t{}
	}
	total := st.Blocks * uint64(st.Bsize)
	used := (st.Blocks - st.Bfree) * uint64(st.Bsize)
	up := 0.0
	f := strings.Fields(read("/proc/uptime"))
	if len(f) > 0 {
		up, _ = strconv.ParseFloat(f[0], 64)
	}
	interfaces := []iface{}
	ii, _ := net.Interfaces()
	for _, i := range ii {
		a, _ := i.Addrs()
		ss := []string{}
		for _, v := range a {
			ss = append(ss, v.String())
		}
		interfaces = append(interfaces, iface{i.Name, ss})
	}
	return map[string]any{"hostname": h, "os": osname, "cores": runtime.NumCPU(), "ram_total": m["MemTotal"], "ram_used": m["MemTotal"] - min(m["MemAvailable"], m["MemTotal"]), "disk_total": total, "disk_used": used, "disk_available": st.Bavail * uint64(st.Bsize), "agent_version": "0.9.1-dev", "uptime": uint64(up), "interfaces": interfaces}
}
func installation() map[string]any {
	result := map[string]any{"stage": "unknown", "state": "unknown", "timestamp": 0}
	var v struct {
		Stage     string `json:"stage"`
		State     string `json:"state"`
		Timestamp int64  `json:"timestamp"`
	}
	if b, e := os.ReadFile("/var/lib/host-node-status/install.json"); e == nil && len(b) < 4096 && json.Unmarshal(b, &v) == nil {
		result["stage"] = v.Stage
		result["state"] = v.State
		result["timestamp"] = v.Timestamp
	}
	services := map[string]string{}
	for _, name := range []string{"lshttpd", "mysqld", "pdns", "postfix", "dovecot", "chronyd"} {
		ctx, cancel := context.WithTimeout(context.Background(), 1*time.Second)
		b, e := exec.CommandContext(ctx, "/usr/bin/systemctl", "is-active", name).Output()
		cancel()
		state := strings.TrimSpace(string(b))
		if e != nil && state == "" {
			state = "unknown"
		}
		services[name] = state
	}
	result["services"] = services
	return result
}
func run(c config) error {
	ctx, stop := signal.NotifyContext(context.Background(), os.Interrupt, syscall.SIGTERM)
	defer stop()
	t0, i0 := cpu()
	timer := time.NewTicker(15 * time.Second)
	defer timer.Stop()
	for {
		m := metrics()
		m["installation"] = installation()
		t1, i1 := cpu()
		if t1 > t0 && i1 >= i0 && i1-i0 <= t1-t0 {
			m["cpu_pct"] = 100 * float64((t1-t0)-(i1-i0)) / float64(t1-t0)
		}
		t0, i0 = t1, i1
		if e := post(c, "heartbeat", m, true); e != nil {
			fmt.Fprintln(os.Stderr, e)
		}
		select {
		case <-ctx.Done():
			return nil
		case <-timer.C:
		}
	}
}
func main() {
	var e error
	if len(os.Args) < 2 {
		e = errors.New("usage: host-node enroll --controller https://panel.example.com | run")
	} else {
		switch os.Args[1] {
		case "enroll":
			e = enroll(os.Args[2:])
		case "run":
			var c config
			c, e = load()
			if e == nil {
				e = run(c)
			}
		default:
			e = errors.New("unknown command")
		}
	}
	if e != nil {
		fmt.Fprintln(os.Stderr, e)
		os.Exit(1)
	}
}
