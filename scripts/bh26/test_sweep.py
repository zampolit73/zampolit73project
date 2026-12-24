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
