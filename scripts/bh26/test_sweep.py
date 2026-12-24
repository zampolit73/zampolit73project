"""Offline large-forum regression. Use the reviewed collector as argument."""
import ast,sqlite3,sys,hmac,hashlib,datetime
from types import SimpleNamespace as Box
from pathlib import Path
src=Path(sys.argv[1]).read_text()
tree=ast.parse(src)
tree.body=[t for t in tree.body if isinstance(t,ast.FunctionDef) and t.name in {'ensure','topic_key','sweep_step','stage_list'}]
exec(compile(tree,'reader','exec'))
salt=b'fixture'
ref=b'f'
def setup():
    db=sqlite3.connect(':memory:')
    for line in src.splitlines():
        if any('CREATE TABLE IF NOT EXISTS '+t+'(' in line for t in ('sweep_item','sweep_cursor','topic_index','topic_history','topic_conflict','topics')):
            exec(line.strip())
    db.execute('CREATE TABLE topic_probe(stop,ref,topic,tid,done DEFAULT 0,PRIMARY KEY(stop,ref,topic))')
    return db
def ask(db,ids,count=103,order=False):
    state=db.execute('SELECT dd,mid,tid,reported,ordering,prior FROM sweep_cursor').fetchone() or (0,0,0,0,0,None)
    items=[Box(id=i,top_message=i,date=datetime.datetime.fromtimestamp(10000-i,datetime.timezone.utc)) for i in ids]
    page=Box(topics=items,count=count,order_by_create_date=order)
    return sweep_step(db,1,ref,salt,page,[(1,ref,topic_key(salt,ref,i),1) for i in ids],{i:i for i in ids},{t.id:t for t in items},state)
def run(db,n=105):
    for i in range(1,n+1,48):assert ask(db,range(i,min(i+48,n+1)))
    return ask(db,[])
def ready(db):return db.execute('SELECT complete FROM topics').fetchone()[0]
db=setup()
assert run(db) and not ready(db)
db.execute('UPDATE topic_probe SET done=1')
assert run(db) and ready(db)
assert db.execute('SELECT sum(done) FROM topic_probe').fetchone()[0]==105
db=setup()
assert run(db) and not run(db,104) and not ready(db)
assert run(db) and not ready(db)
assert ask(db,range(1,49)) and not ask(db,range(49,87),104)
assert not ready(db)
assert ask(db,range(1,49)) and not ask(db,range(1,49))
assert not ready(db)
db=setup()
assert run(db)
db.execute('INSERT INTO topic_history VALUES(1,?,?)',(ref,b'unknown'))
assert not run(db) and not ready(db)
print('sweep tests ok')

# A large list cannot close on a reported count alone. Resume after process loss.
db=setup()
assert ask(db,range(1,49)) and ask(db,range(49,97))
saved=sqlite3.connect(':memory:')
db.commit()
db.backup(saved)
db.close()
assert ask(saved,range(97,106)) and ask(saved,[]) and not ready(saved)
assert run(saved) and ready(saved)
saved.close()

# The in-process bridge is allowed to retain numeric classifications only.
tree=ast.parse(src)
tree.body=[t for t in tree.body if isinstance(t,ast.ClassDef) and t.name=='BridgeCounters']
exec(compile(tree,'reader','exec'))
for reason,num in [('upstream: ws_close',2),('upstream: tcp_reset',3),
                   ('client: dummy',8),('normal',1),('upstream: unknown',7)]:
    meter=BridgeCounters()
    meter.info('synthetic WS session closed (%s)',object(),object(),reason,'size',4,'size',0,5)
    meter.debug('WS OP_CLOSE from upstream: code=%s reason=%r',1001,object())
    meter.warning('WS connect failed',object())
    assert (meter.reason,meter.close,meter.up,meter.down,meter.connect)==(num,1001,1,0,2)
    assert all(type(v) is int for v in vars(meter).values())
    meter.debug('WS OP_CLOSE from upstream: code=%s reason=%r',4023,object())
    assert meter.close==999

tree=ast.parse(src)
tree.body=[t for t in tree.body if isinstance(t,ast.FunctionDef) and t.name=='forum_limit']
exec(compile(tree,'reader','exec'))
db=setup()
db.execute('CREATE TABLE forum_inflight(stop,ref,amount,PRIMARY KEY(stop,ref))')
def size(retry=False,snapshot=False,tail=False):
    return forum_limit(db,1,ref,'l',retry,not snapshot,snapshot,tail,False)
assert size()==24 and size(True)==12
db.execute('INSERT INTO forum_inflight VALUES(1,?,24)',(ref,))
assert size()==12 and size(snapshot=True)==100 and size(tail=True)==4
assert ask(db,range(1,25))
for start in range(25,106,12):
    assert ask(db,range(start,min(start+12,106)))
assert ask(db,[]) and not ready(db)
assert run(db) and ready(db)
db.close()

tree=ast.parse(src)
tree.body=[t for t in tree.body if isinstance(t,ast.FunctionDef) and t.name=='resume_forum']
exec(compile(tree,'reader','exec'))
db=setup()
db.execute('CREATE TABLE forum_inflight(stop,ref,amount,PRIMARY KEY(stop,ref))')
db.execute('INSERT INTO forum_inflight VALUES(1,?,24)',(ref,))
for stop,attempt,phase,n in [(1,0,7,1),(1,1,7,3),(1,1,8,1),(2,1,7,1)]:
    interrupted_forum=[ref]
    attempted_forums={ref}
    assert resume_forum(db,stop,attempt,phase,n,3) is None
    assert ref in attempted_forums
interrupted_forum=[ref]
assert resume_forum(db,1,1,7,1,3)==ref
assert ref not in attempted_forums
assert forum_limit(db,1,ref,'l',1,True,False,False,False)==12
assert resume_forum(db,1,1,7,2,3) is None
db.close()
