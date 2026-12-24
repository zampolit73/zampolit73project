import sqlite3,sys,textwrap
from pathlib import Path
src=Path(sys.argv[1]).read_text()
decision=textwrap.dedent(src[src.index('                full=db.execute'):src.index('                if time.monotonic()',src.index('                full=db.execute'))])
db=sqlite3.connect(':memory:')
db.executescript("""CREATE TABLE topics(stop,ref,complete);
CREATE TABLE topic_index(stop,ref,topic);
CREATE TABLE topic_probe(stop,ref,topic,tid,done DEFAULT 0,PRIMARY KEY(stop,ref,topic));
INSERT INTO topics VALUES(10,2,0);
INSERT INTO topic_index VALUES(10,2,4);
INSERT INTO topic_index VALUES(10,2,5);
INSERT INTO topic_probe VALUES(10,2,4,4,1);""")
def check(n,deferred=False):
    env=dict(deferred=deferred,db=db,attempts={2:n},ref=2,until=10,result=None)
    exec("for _ in (0,):\n"+textwrap.indent(decision+"result=reconcile","    "),env)
    return env['result']
assert check(3,True) and check(0) and check(2) and not check(3)
line=next(x.strip() for x in src.splitlines() if 'INTO topic_probe(stop,ref,topic,tid) SELECT' in x)
for t in (4,5,6):exec(line,dict(db=db,until=10,ref=2,t=t,key=t))
assert db.execute("SELECT topic,done FROM topic_probe ORDER BY topic").fetchall()==[(4,1),(5,0)]
assert check(0)==False
assert db.execute("SELECT complete FROM topics").fetchone()==(0,)
db.execute("UPDATE topics SET complete=1")
assert check(0) is None
exec(src[src.index('def defer_sync'):src.index('async def collect')])
stamp=1798061400
for tbl in ['topic_index','topic_probe']:db.execute('UPDATE '+tbl+' SET stop=?',(stamp,))
assert not defer_sync(db,stamp,1,9,True)
db.execute('DELETE FROM topic_probe WHERE topic=5')
assert defer_sync(db,stamp,1,9,True)
for a,b,c in [(0,9,True),(1,4,True),(1,9,False),(1,7,True)]:
    assert not defer_sync(db,stamp,a,b,c)
db.close()
print('ok')

# A retry has already seen some keys. LIMIT must count usable probes only.
db=sqlite3.connect(':memory:')
db.executescript("""CREATE TABLE topic_probe(stop,ref,topic,tid,off,done,tries);
INSERT INTO topic_probe VALUES(100,2,1,1,0,0,0),(100,2,2,2,0,0,0),
(100,2,3,3,8,0,1),(100,2,4,4,0,0,2),(100,2,5,5,9,1,1),
(100,2,6,6,0,0,2),(99,2,7,7,0,0,0);""")
part=textwrap.dedent(src[src.index('    probes=db.execute("""SELECT ref,topic,tid,off'):src.index('    for ref,key,tid,offset in probes:')])
for n,expected in [(0,[]),(1,[3]),(2,[3,4]),(3,[3,4,6])]:
    env=dict(db=db,until=100,probe_budget=n,attempted_threads={(2,2)})
    exec(part,env)
    assert [r[2] for r in env['probes']]==expected
db.close()
