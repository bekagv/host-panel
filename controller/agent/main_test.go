package main

import "testing"

func TestOrigin(t *testing.T) {
	for _, s := range []string{"http://example.com", "https://user@example.com", "https://example.com/path", "https://example.com/?x=1"} {
		if _, e := origin(s); e == nil {
			t.Fatalf("accepted %s", s)
		}
	}
	if s, e := origin("https://example.com/"); e != nil || s != "https://example.com" {
		t.Fatal(s, e)
	}
}
func TestMetrics(t *testing.T) {
	m := metrics()
	for _, k := range []string{"hostname", "cores", "ram_total", "disk_total", "interfaces"} {
		if m[k] == nil {
			t.Fatal(k)
		}
	}
}
