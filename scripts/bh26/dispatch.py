import json,os,subprocess,time,sqlite3,stat
from pathlib import Path
slot=int(time.time())//900*900
base=Path('/var/lib/bh26-collector')
permit=Path('/run/bh26-collector/permit')
unit="bh26-collector.service"
def active(u):
    return int(subprocess.run(['systemctl','is-active','--quiet',u],capture_output=True).returncode==0)
def summary():
    return [active(u) for u in [unit,'zampolit73project-telegram-ws-bridge.service','zampolit73project-telegram-reader.service']]
def query():
    p=base/'runs.sqlite'
    if not p.exists():return None
    db=sqlite3.connect(p.as_uri()+'?mode=ro',uri=True)
    row=db.execute('SELECT result FROM runs WHERE slot=?',(slot,)).fetchone()
    db.close()
    return None if not row else json.loads(row[0] or '{}')
def eligible(now,ts):
    return 1798030800<=ts and now<1799798400 and ts==int(now)//900*900 and 60<now-ts<670

def main():
    os.umask(0o077)
    if not eligible(time.time(),slot):return [88]
    if summary()!=[1,1,1] or not 60<time.time()-slot<670:return [99]+summary()
    import hashlib
    for name,digest in [('read3.py','ae0ff991b7a7a25c62a0fee016fa1ddd419b94c14758612e3ce9c5644a164239'),('gate.py','0b2977e1260ccfef32f0a7a227aa53ae92f54375ab3194f2c42a6d81adfd4e64'),('selection3.py','16045ed2826ee2a5fbc6df80da0c6f749d0883100d4d5bc9453e8a2424b29203')]:
        p=Path('/opt/bh26-collector')/name
        if p.is_symlink() or p.stat().st_uid or p.stat().st_mode&0o022 or hashlib.sha256(p.read_bytes()).hexdigest()!=digest:return [95]
    record=query()
    if record is not None:return [92]
    if record is None:
        if any(active('bh26-reader-'+s+'.service') for s in ('n','l')):return [98]
        db=sqlite3.connect((base/'runs.sqlite').as_uri()+'?mode=ro',uri=True)
        prior=db.execute("SELECT slot,result FROM runs ORDER BY slot DESC LIMIT 1").fetchone()
        resume=db.execute("SELECT resume FROM config WHERE k=1").fetchone()[0]
        db.close()
        if not prior or not prior[1] or prior[0]>=slot or time.time()<=resume:return [94]
        selection=permit.parent/'selection'
        if selection.exists() or selection.is_symlink() or permit.exists():return [93]
        import fcntl
        with open(base/'dispatch.lock','a') as guard:
            fcntl.flock(guard,fcntl.LOCK_EX|fcntl.LOCK_NB)
            if query() is not None or selection.exists():return [92]
            try:
                ready=subprocess.run(['/usr/bin/python3','-I','-B','/opt/bh26-collector/selection3.py',str(slot)],capture_output=True,timeout=40)
                if ready.returncode or not selection.exists():return [91]+summary()
                if not eligible(time.time(),slot) or time.time()-slot>=715 or summary()!=[1,1,1]:return [90]+summary()
                with open(permit,'x') as p:p.write(str(slot))
                try:
                    result=subprocess.run(['systemctl','reload',unit],timeout=112,capture_output=True)
                finally:
                    permit.unlink(missing_ok=True)
            finally:
                selection.unlink(missing_ok=True)
            if result.returncode!=0:return [97]+summary()
            record=query()
    
    if not record:return [96]
    return [0]+[record.get(k,[0]*13+[8])[13] for k in ('n','l')]

if __name__=='__main__':
    try:
        result=main()
    except BaseException:
        result=[80]
    print(json.dumps(dict(slot=slot,code=result[0],state=result[1:])))
    raise SystemExit(int(result[0] not in (0,88,92,94)))
