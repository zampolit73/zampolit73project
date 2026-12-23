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
def check(n):
    env=dict(db=db,attempts={2:n},ref=2,until=10,result=None)
    exec("for _ in (0,):\n"+textwrap.indent(decision+"result=reconcile","    "),env)
    return env['result']
assert check(0) and check(2) and not check(3)
line=next(x.strip() for x in src.splitlines() if 'INTO topic_probe(stop,ref,topic,tid) SELECT' in x)
for t in (4,5,6):exec(line,dict(db=db,until=10,ref=2,t=t,key=t))
assert db.execute("SELECT topic,done FROM topic_probe ORDER BY topic").fetchall()==[(4,1),(5,0)]
assert check(0)==False
assert db.execute("SELECT complete FROM topics").fetchone()==(0,)
db.execute("UPDATE topics SET complete=1")
assert check(0) is None
db.close()
print('ok')
