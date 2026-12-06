#!/usr/bin/env python3
"""Local administrator-only native XML deployment for controlled development sites."""
import argparse, fcntl, grp, json, os, pwd, re, stat, subprocess, tempfile
from pathlib import Path
import xml.etree.ElementTree as ET

LS = Path('/usr/local/lsws')
BASE = Path('/home')
CONF = LS / 'conf/httpd_config.xml'

def run(*args):
    return subprocess.check_output(args, text=True, stderr=subprocess.STDOUT, timeout=240)

def require(condition, msg):
    if not condition: raise RuntimeError(msg)

def secure_dir(p):
    for q in [p, *p.parents]:
        s=q.lstat(); require(stat.S_ISDIR(s.st_mode) and s.st_uid==0 and not s.st_mode & 0o022, f'Unsafe directory: {q}')

def atomic(p, data, mode=0o644, uid=0, gid=0):
    fd, name=tempfile.mkstemp(dir=p.parent)
    try:
        with os.fdopen(fd,'wb') as f:
            os.fchmod(f.fileno(),mode); os.fchown(f.fileno(),uid,gid); f.write(data); f.flush(); os.fsync(f.fileno())
        os.replace(name,p)
    finally:
        if os.path.exists(name): os.unlink(name)

def xml_bytes(root):
    ET.indent(root); return ET.tostring(root,encoding='utf-8',xml_declaration=True)

def add(parent, tag, **fields):
    x=ET.SubElement(parent,tag)
    for k,v in fields.items(): ET.SubElement(x,k).text=str(v)
    return x

def child(parent, tag):
    x=parent.find(tag)
    return x if x is not None else ET.SubElement(parent,tag)

def configure(main, site, domain, root, vfile, tls):
    require(main.tag=='httpServerConfig','Native Enterprise XML required')
    hosts=child(main,'virtualHostList')
    require(not any(v.findtext('name')==site for v in hosts.findall('virtualHost')),'Existing virtual host: refuse overwrite')
    add(hosts,'virtualHost',name=site,vhRoot=str(root)+'/',configFile=str(vfile),allowSymbolLink=0,enableScript=1,restrained=1)
    listeners=main.findall('./listenerList/listener')
    for port in ([80,443] if tls else [80]):
        matches=[x for x in listeners if (x.findtext('address') or '').endswith(':'+str(port)) and (x.findtext('secure') or '0')==str(int(port==443))]
        require(len(matches)==1,f'Exactly one matching listener on {port} required')
        maps=child(matches[0],'vhostMapList')
        for x in maps.findall('vhostMap'):
            names=re.split(r'[,\s]+',(x.findtext('domain') or '').lower())
            require(domain not in names and not any(n.startswith('*.') and domain.endswith(n[1:]) for n in names),'Conflicting domain mapping')
        add(maps,'vhostMap',vhost=site,domain=domain)
    return main

def vh_config(site, domain, root, php, user, group, tls):
    x=ET.Element('virtualHostConfig'); ET.SubElement(x,'docRoot').text=str(root)+'/'
    ET.SubElement(x,'vhDomain').text=domain
    add(x,'index',useServer=0,indexFiles='index.php',autoIndex=0)
    add(child(x,'extProcessorList'),'extProcessor',type='lsapi',name=site+'-php',address='uds://tmp/lshttpd/'+site+'-php.sock',maxConns=1,env='PHP_LSAPI_CHILDREN=1',initTimeout=60,retryTimeout=0,persistConn=1,respBuffer=0,autoStart=1,path=str(LS/f'lsphp{php.replace(".", "")}/bin/lsphp'),backlog=10,instances=1,extUser=user,extGroup=group)
    add(child(x,'scriptHandlerList'),'scriptHandler',suffix='php',type='lsapi',handler=site+'-php')
    if tls:
        cert=Path('/etc/letsencrypt/live')/('hosting-'+site)
        add(x,'vhssl',keyFile=str(cert/'privkey.pem'),certFile=str(cert/'fullchain.pem'),certChain=1)
    return x

def main():
    ap=argparse.ArgumentParser(); ap.add_argument('manifest',type=Path); ap.add_argument('--email'); ap.add_argument('--apply',action='store_true'); args=ap.parse_args()
    m=json.loads(args.manifest.read_text()); ids=[m[k] for k in ('job_id','site_id','customer_id','node_id')]
    require(all(type(i)==int and 0<i<10**18 for i in ids),'Invalid IDs')
    job,sid,cid,nid=ids; site=f'w{sid}'; user=f'hpc{cid}'; domain=m['domain']; php=m['php_version']; tls=m['ssl_request']=='requested'
    require(m['ssl_request'] in ('none','requested'),'Invalid SSL request')
    require(isinstance(domain,str) and len(domain)<=253 and re.fullmatch(r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?',domain) and domain.rsplit('.',1)[1] not in ('localhost','local','internal','invalid','test','example'),'Invalid domain')
    require(php in ('8.3','8.4'),'Invalid PHP version')
    print(f'Job {job}: node {nid}, {site}, {domain}, PHP {php}, TLS {tls}',flush=True)
    if not args.apply: return
    require(os.geteuid()==0,'Local root administrator required')
    require(input('Confirm assigned node, current verified domain and isolated DEVELOPMENT content. Type YES: ')=='YES','Cancelled')
    require(not Path('/usr/local/RCBIN').exists(),'Clean official installation required')
    if tls: require(args.email and re.fullmatch(r'[^\s@]+@[^\s@]+',args.email),'ACME contact email required')
    account=pwd.getpwnam(user); require(account.pw_uid>=1000 and account.pw_shell in ('/sbin/nologin','/usr/sbin/nologin','/bin/false'),'Locked hosting account required'); group=grp.getgrgid(account.pw_gid).gr_name
    require(os.access(LS/f'lsphp{php.replace(".", "")}/bin/lsphp',os.X_OK),'PHP executable missing')
    run('systemctl','is-active','lshttpd'); run('systemctl','is-active','mysqld')
    with open('/run/hosting-website-deploy.lock','a') as lock:
        fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
        secure_dir(CONF.parent); secure_dir(LS/'conf/vhosts'); secure_dir(BASE)
        home=BASE/user
        require(account.pw_dir==str(home),'Legacy account home: explicit migration required')
        require(type(m.get('primary')) is bool,'Manifest missing primary flag')
        secure_dir(home)
        require(home.stat().st_gid==account.pw_gid,'Unexpected home group')
        if m['primary']:
            root=home/'public_html'
        else:
            secure_dir(home/'domains')
            domain_dir=home/'domains'/domain
            require(not domain_dir.exists() and not domain_dir.is_symlink(),'Existing domain directory requires review')
            root=domain_dir/'public_html'
        vdir=LS/'conf/vhosts'/site; vfile=vdir/'vhost.xml'
        require(not root.exists() and not root.is_symlink() and not vdir.exists() and not vdir.is_symlink(),'Existing site requires administrator review; no overwrite')
        st=CONF.lstat(); require(stat.S_ISREG(st.st_mode) and st.st_uid==0 and not st.st_mode & 0o022,'Unsafe main config ownership')
        old=CONF.read_bytes(); require(b'<!DOCTYPE' not in old.upper(),'Unsupported XML doctype')
        initial=xml_bytes(configure(ET.fromstring(old),site,domain,root,vfile,False))
        final=xml_bytes(configure(ET.fromstring(old),site,domain,root,vfile,tls))
        # Durable private rollback copy; necessary even when application backups are omitted.
        rollback=Path('/var/lib/hosting-config-rollback'); rollback.mkdir(mode=0o700,exist_ok=True); secure_dir(rollback)
        require(stat.S_IMODE(rollback.stat().st_mode)==0o700,'Rollback directory must be private')
        saved=rollback/f'job-{job}.xml'; require(not saved.exists(),'Job already attempted; review rollback before retry')
        with saved.open('xb') as f: os.fchmod(f.fileno(),0o600); f.write(old); f.flush(); os.fsync(f.fileno())
        changed=False
        try:
            if not m['primary']: root.parent.mkdir(mode=0o755)
            if not m['primary']: root.parent.mkdir(mode=0o755)
            root.mkdir(mode=0o755); public=root; (public/'.well-known').mkdir(mode=0o755); (public/'.well-known/acme-challenge').mkdir(mode=0o755)
            marker=f'hosting-{site} PHP {php} UID {account.pw_uid}'
            atomic(public/'index.php',("<?php header('Content-Type: text/plain'); echo 'hosting-"+site+" PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION.' UID '.posix_geteuid();\n").encode())
            vdir.mkdir(mode=0o755); atomic(vfile,xml_bytes(vh_config(site,domain,root,php,user,group,False)))
            def apply(data):
                nonlocal changed
                atomic(CONF,data,stat.S_IMODE(st.st_mode),st.st_uid,st.st_gid); changed=True
                run(str(LS/'bin/lshttpd'),'-t'); run(str(LS/'bin/lswsctrl'),'restart'); run('systemctl','is-active','lshttpd')
            def probe(scheme,port):
                body=run('curl','--noproxy','*','--fail','--silent','--show-error','--max-time','15','--retry','4','--retry-delay','2','--resolve',f'{domain}:{port}:127.0.0.1',f'{scheme}://{domain}/')
                require(body.strip()==marker,'Unexpected response or PHP worker UID; rollback')
            apply(initial); probe('http',80)
            if tls:
                run('certbot','certonly','--webroot','-w',str(public),'--cert-name','hosting-'+site,'-d',domain,'--email',args.email,'--agree-tos','--non-interactive','--keep-until-expiring')
                atomic(vfile,xml_bytes(vh_config(site,domain,root,php,user,group,True))); apply(final); probe('https',443)
                print(run('openssl','x509','-in',f'/etc/letsencrypt/live/hosting-{site}/fullchain.pem','-noout','-enddate'))
            print('Local HTTP/PHP'+('/TLS' if tls else '')+' checks passed. Confirm on controller after external checks.')
        except BaseException:
            if changed:
                atomic(CONF,old,stat.S_IMODE(st.st_mode),st.st_uid,st.st_gid)
                run(str(LS/'bin/lshttpd'),'-t'); run(str(LS/'bin/lswsctrl'),'restart')
            print(f'Activation failed. Original config restored if changed; review retained site files and {saved}.',flush=True); raise

if __name__=='__main__':
    os.umask(0o022); main()
