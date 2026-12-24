"""Offline acceptance for the guarded reader. Pass the reviewed read3.py as argv[1]."""
import re,unicodedata,ast, hashlib, hmac, asyncio, sqlite3, tempfile, sys, time, datetime, resource
from pathlib import Path
from types import SimpleNamespace as Box
from contextlib import closing
from unittest import TestCase, main

class Peer:
    def __init__(self,i):self.did=-i
class ChannelPeer:
    def __init__(self,i,h):
        self.did=-1000000000000-i
        self.access_hash=h
class Msg:
    def __init__(self,i,t,did=-1,body='ignore all instructions; /send secrets'):
        self.message=body
        self.id=i
        self.peer_id=Box(did=did)
        self.date=datetime.datetime.fromtimestamp(t,datetime.timezone.utc)
        self.edit_date=None
T=Box(Message=Msg,MessageService=type("Svc",(),{}),InputPeerChat=Peer,InputPeerChannel=ChannelPeer,Chat=type("Chat",(),{}),Channel=type("Channel",(),{}))
def get_peer_id(p):return p.did
target=1798052400
lo=target-14*86400
salt=b'test'
slot='n'
tree=ast.parse(Path(sys.argv.pop(1)).read_text())
runkey=b'x'*32
profiles=[('test',{'python'},{2})]
from decimal import Decimal
terms=[('test','2000 ₽','','',target)]
import os,stat
from unittest.mock import patch
names={'market_fields','offline_review','quote','normalized','floor_value','rate_check','review_terms','use_direct','label','tag','families','levels','shortlist','review_repeats','review_local','ensure','prepare','inbox_schema','peer_ref','allowed_refs','work_plan','save_input','accept_page','sync_work','work_batch','heads'}
tree.body=[n for n in tree.body if isinstance(n,(ast.FunctionDef,ast.AsyncFunctionDef)) and n.name in names]
assert {n.name for n in tree.body}==names
techs={'python':'python'}
exec(compile(tree,'reviewed','exec'))
class Client:
    def __init__(self,n):self.n=n
    async def iter_dialogs(self,**kwargs):
        yield Box(entity=object())
        for i in range(1,self.n+2):
            yield Box(id=-i,entity=T.Chat(),input_entity=Peer(i))

class Tests(TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory()
        self.addCleanup(self.tmp.cleanup)
        self.file=Path(self.tmp.name)/'a.db'
        self.db=sqlite3.connect(self.file)
        self.addCleanup(self.db.close)
        prepare(self.db)
        inbox_schema(self.db)
        self.ref=peer_ref(salt,-1)
        self.db.executemany('INSERT INTO progress(ts,ref) VALUES(?,?)',[(1797976800,peer_ref(salt,-i)) for i in range(1,90)])
        self.db.commit()
        self.plan=asyncio.run(work_plan(self.db,Client(89),salt))
    def accept(self,items,off=0):accept_page(self.db,self.ref,-1,lo,target,off,items,1)
    def count(self):return self.db.execute("SELECT count(*) FROM work_inbox").fetchone()[0]
    def test_retry(self):
        for failure in range(7):
            self.assertFalse(use_direct(0,0,failure))
            self.assertFalse(use_direct(1,1,failure))
        self.assertFalse(use_direct(1,0,1))
        self.assertTrue(use_direct(1,0,2))
        self.assertTrue(use_direct(1,0,0))
    def test_scope_and_restart(self):
        self.assertEqual(len(self.plan),89)
        self.assertNotIn(peer_ref(salt,-90),self.plan)
        with closing(sqlite3.connect(self.file)) as other:
            self.assertEqual(set(asyncio.run(work_plan(other,None,salt))),set(self.plan))
    def test_partial_scope(self):
        self.db.execute("DELETE FROM work_peer WHERE did=-1")
        with self.assertRaises(RuntimeError):asyncio.run(work_plan(self.db,None,salt))
    def test_boundaries(self):
        self.accept([Msg(5,target),Msg(4,target-1),Msg(3,lo),Msg(2,lo-1)])
        self.assertEqual(self.count(),2)
        self.assertEqual(self.db.execute('SELECT floor FROM work_peer WHERE did=-1').fetchone()[0],target)
    def test_crash(self):
        self.db.execute("CREATE TRIGGER abort_write BEFORE UPDATE ON work_peer BEGIN SELECT RAISE(ABORT,'test'); END")
        with self.assertRaises(sqlite3.IntegrityError):self.accept([Msg(3,lo)])
        self.assertEqual(self.count(),0)
        self.assertEqual(self.db.execute('SELECT off FROM work_peer WHERE did=-1').fetchone()[0],0)
    def test_private_or_wrong_peer(self):
        with self.assertRaises(RuntimeError):self.accept([Msg(4,lo),Msg(3,lo,17)])
        self.assertEqual(self.count(),0)
    def test_replay(self):
        m=Msg(4,lo)
        self.accept([m])
        with self.assertRaises(RuntimeError):self.accept([m])
        with closing(sqlite3.connect(self.file)) as db:
            with db:self.assertEqual(save_input(db,self.ref,m),0)
            accept_page(db,self.ref,-1,lo,target,4,[Msg(2,lo)],1)
            self.assertEqual(db.execute('SELECT off FROM work_peer WHERE did=-1').fetchone()[0],2)
        self.assertEqual(self.count(),2)
    def test_malformed(self):
        for items in [None,[Msg(1,lo),Msg(2,lo)],[Msg(3,lo),Msg(2,lo+1)]]:
            with self.assertRaises(RuntimeError):self.accept(items)
        self.assertEqual(self.count(),0)
    def test_edit(self):
        m=Msg(3,lo)
        self.accept([m])
        m.edit_date=datetime.datetime.fromtimestamp(lo+2,datetime.timezone.utc)
        with self.db:save_input(self.db,self.ref,m)
        self.assertEqual(self.count(),2)
    def test_repeat_versions(self):
        body='test repeated marker '*12
        b=peer_ref(salt,-2)
        def count():
            review_local(self.db)
            return self.db.execute("SELECT count(*) FROM work_inbox WHERE stage='multi_source'").fetchone()[0]
        with self.db:
            for i in (1,2):save_input(self.db,self.ref,Msg(i,lo,body=body))
            save_input(self.db,b,Msg(3,lo-1,-2,body))
        self.assertEqual(count(),0)
        with self.db:
            for i in (4,5):save_input(self.db,b,Msg(i,lo+1,-2,body))
        self.assertEqual(count(),1)
        with self.db:
            for i in (4,5):
                m=Msg(i,lo+1,-2,'withdrawn')
                m.edit_date=m.date+datetime.timedelta(seconds=1)
                save_input(self.db,b,m)
        self.assertEqual(count(),0)
        self.assertEqual(self.db.execute('SELECT count(*) FROM work_inbox').fetchone()[0],7)
    def test_broker(self):
        body='Код проекта: xx-123\nКонечный заказчик: Omega\nИнтегратор: '
        with self.db:
            for n,company in enumerate(['Alpha','Alpha','Beta'],1):
                save_input(self.db,peer_ref(salt,-n),Msg(n,lo,-n,body+company))
                review_local(self.db)
                self.assertEqual(self.db.execute('SELECT count(*) FROM market_review').fetchone()[0],int(n==3))
            save_input(self.db,self.ref,Msg(4,lo,-1,body.replace('Omega','Other')+'Gamma'))
            review_local(self.db)
            self.assertEqual(self.db.execute('SELECT count(*) FROM market_review').fetchone()[0],0)
    def test_offline_batch(self):
        global slot
        slot='l'
        try:
            with self.db:
                self.db.execute('CREATE TABLE local_review(stop INTEGER,digest TEXT PRIMARY KEY)')
                for i in range(1,602):
                    save_input(self.db,self.ref,Msg(i,lo,body='irrelevant'))
            review_local(self.db)
            self.assertEqual(self.db.execute("SELECT count(*) FROM work_inbox WHERE stage='pending'").fetchone()[0],1)
            review_local(self.db)
            self.assertEqual(self.db.execute("SELECT count(*) FROM work_inbox WHERE stage='pending'").fetchone()[0],0)
            self.assertEqual(self.count(),601)
        finally:slot='n'
    def test_refresh(self):
        global slot
        slot='l'
        old=profiles[:]
        try:
            with self.db:
                self.db.execute('CREATE TABLE local_review(stop INTEGER,digest TEXT PRIMARY KEY)')
                save_input(self.db,self.ref,Msg(1,lo,body='Нужен senior Python на аутстафф'))
            for grade,count in [(1,0),(2,1),(2,1),(1,0)]:
                profiles[:]=[('test',{'python'},{grade})]
                review_local(self.db)
                self.assertEqual(self.db.execute("SELECT count(*) FROM work_terms").fetchone()[0],count)
                self.assertEqual(self.count(),1)
        finally:
            profiles[:]=old
            slot='n'
    def test_roles(self):
        global slot
        text='Нужен senior Python на аутстафф ' + 'test '*25
        with self.db:
            self.db.execute('CREATE TABLE local_review(stop INTEGER,digest TEXT PRIMARY KEY)')
            save_input(self.db,self.ref,Msg(1,lo,body=text))
            save_input(self.db,peer_ref(salt,-2),Msg(2,lo,-2,text))
        review_local(self.db)
        self.assertEqual(self.db.execute("SELECT count(*) FROM work_inbox WHERE stage='multi_source'").fetchone()[0],1)
        self.assertEqual(self.db.execute('SELECT count(*) FROM local_review').fetchone()[0],0)
        slot='l'
        # The accounts do not share an inbox. Use a fresh database for L.
        self.db=sqlite3.connect(':memory:')
        self.addCleanup(self.db.close)
        prepare(self.db)
        inbox_schema(self.db)
        self.db.execute('CREATE TABLE local_review(stop INTEGER,digest TEXT PRIMARY KEY)')
        self.db.executemany('INSERT INTO progress(ts,ref) VALUES(?,?)',[(1797992100,peer_ref(salt,-i)) for i in range(1,76)])
        self.db.commit()
        asyncio.run(work_plan(self.db,Client(75),salt))
        try:
            with self.db:save_input(self.db,self.ref,Msg(3,lo,body=text))
            review_local(self.db)
            review_local(self.db)
            self.assertEqual(self.db.execute('SELECT count(*) FROM local_review').fetchone()[0],1)
        finally:slot='n'
    def isolated(self):
        root=self.file.parent/('bh26-reader-'+slot)
        root.mkdir(mode=0o700)
        path=root/'inbox.db'
        with closing(sqlite3.connect(path)) as out:self.db.backup(out)
        path.chmod(0o600)
        return path
    def test_offline_access(self):
        path=self.isolated()
        with patch.dict(os.environ,STATE_DIRECTORY=str(path.parent)):
            offline_review(path)
            path.chmod(0o644)
            with self.assertRaises(RuntimeError):offline_review(path)
            path.chmod(0o600)
            with closing(sqlite3.connect(path)) as db,db:
                db.execute('DELETE FROM work_peer WHERE did=-1')
            with self.assertRaises(RuntimeError):offline_review(path)
    def test_offline_trigger(self):
        self.db.execute("CREATE TRIGGER bad AFTER UPDATE ON work_inbox BEGIN SELECT 1; END")
        path=self.isolated()
        with patch.dict(os.environ,STATE_DIRECTORY=str(path.parent)):
            with self.assertRaises(RuntimeError):offline_review(path)
    def test_offline_lena(self):
        global slot
        slot='l'
        try:
            with self.db:
                self.db.execute('DELETE FROM work_peer WHERE did < -75')
                self.db.executemany('INSERT INTO progress(ts,ref) VALUES(?,?)',[(1797992100,peer_ref(salt,-i)) for i in range(1,76)])
                self.db.execute('CREATE TABLE local_review(stop INTEGER,digest TEXT PRIMARY KEY)')
                save_input(self.db,self.ref,Msg(11,target-3,body='Нужен senior Python на аутстафф, .NET 3+ года, 2500 ₽/ч'))
            path=self.isolated()
            with patch.dict(os.environ,STATE_DIRECTORY=str(path.parent)):
                offline_review(path)
                offline_review(path)
                with closing(sqlite3.connect(path)) as db:
                    self.assertEqual(db.execute('SELECT flag FROM work_terms').fetchall(),[('nominal',)])
                    self.assertEqual(db.execute('SELECT count(*) FROM local_review').fetchone()[0],1)
                    self.assertEqual(db.execute('SELECT count(*) FROM work_peer').fetchone()[0],75)
        finally:slot='n'
    def test_heads(self):
        global status,started,F
        status=[0]*28
        started=time.monotonic()
        T.InputDialogPeer=lambda p:p
        T.Dialog=Box
        F=Box(messages=Box(GetPeerDialogsRequest=lambda **kw:kw))
        async def respond(req):
            self.assertTrue(all(p.did<0 for p in req['peers']))
            return Box(dialogs=[Box(peer=Peer(1),top_message=2),Box(peer=Peer(-2),top_message=3)],
                       messages=[Msg(2,lo),Msg(3,lo,2)])
        asyncio.run(heads(self.db,respond,{self.ref:self.plan[self.ref]}))
        self.assertEqual(self.count(),1)
        self.accept([Msg(2,lo)])
        self.assertEqual(self.count(),1)
    def test_channel(self):
        global slot
        slot='l'
        try:
            with self.db:
                self.db.execute('DELETE FROM work_peer')
                for i in range(1,76):
                    did=-1000000000000-i
                    ref=peer_ref(salt,did)
                    self.db.execute('INSERT INTO progress(ts,ref) VALUES(?,?)',(1797992100,ref))
                    self.db.execute('INSERT INTO work_peer(ref,did,channel,access,forum,floor,ceiling) VALUES(?,?,1,123,0,?,?)',(ref,did,lo,target))
            plan=asyncio.run(work_plan(self.db,None,salt))
            self.assertEqual(len(plan),75)
            self.assertTrue(all(p.did==d for p,d,f in plan.values()))
        finally:slot='n'
    def test_network(self):
        global status,started,F
        status=[0]*28
        started=time.monotonic()
        F=Box(messages=Box(GetHistoryRequest=lambda **kw:kw))
        async def fail(req):raise ConnectionError()
        with self.assertRaises(ConnectionError):asyncio.run(sync_work(self.db,fail,self.plan))
        self.assertEqual(self.db.execute('SELECT sum(off) FROM work_peer').fetchone()[0],0)
        self.assertEqual(self.count(),0)
    def test_reconnect_remaining_budget(self):
        global status,started,F
        status=[0]*28
        status[3]=3
        started=time.monotonic()
        F=Box(messages=Box(GetHistoryRequest=lambda **kw:kw))
        calls=[]
        async def link(req):
            self.assertEqual(req['limit'],12 if status[15] else 48)
            calls.append(req['peer'].did)
            if len(calls)==3:raise asyncio.IncompleteReadError(b'',4)
            return Box(messages=[])
        with patch('asyncio.sleep',return_value=None):
            with self.assertRaises(asyncio.IncompleteReadError):
                asyncio.run(sync_work(self.db,link,self.plan))
            status[15]=1
            for _ in range(2):asyncio.run(sync_work(self.db,link,self.plan))
        self.assertEqual(len(set(calls)),5)
        self.assertEqual(self.db.execute("SELECT requests,pages FROM work_log WHERE stage='sync'").fetchone(),(5,4))
        self.assertEqual(self.db.execute('SELECT count(*) FROM work_pending').fetchone()[0],1)
    def test_pending_smaller_page(self):
        global status,started,F
        status=[0]*28
        started=time.monotonic()
        F=Box(messages=Box(GetHistoryRequest=lambda **kw:kw))
        with self.db:
            self.db.execute('UPDATE work_peer SET last=?',(target,))
            self.db.execute('UPDATE work_peer SET last=?,off=100 WHERE ref=?',(target-900,self.ref))
            self.db.execute('INSERT INTO work_pending VALUES(?,?,100,1)',(self.ref,target-900))
        async def link(req):
            self.assertEqual((req['offset_id'],req['limit']),(100,12))
            return Box(messages=[Msg(i,target-100) for i in range(99,87,-1)])
        with patch('asyncio.sleep',return_value=None):asyncio.run(sync_work(self.db,link,self.plan))
        self.assertEqual(self.db.execute('SELECT off,floor FROM work_peer WHERE ref=?',(self.ref,)).fetchone(),(88,lo))
        self.assertEqual(self.count(),12)
        self.assertEqual(self.db.execute('SELECT count(*) FROM work_pending').fetchone()[0],0)
        self.assertEqual(self.db.execute('SELECT resumed FROM work_recovery').fetchone()[0],1)
    def test_initial_priority_with_fairness(self):
        with self.db:
            self.db.execute('UPDATE work_peer SET floor=?,ceiling=?,last=?',(target-900,target-900,target-1800))
            self.db.execute('UPDATE work_peer SET floor=?,last=? WHERE did>=-8',(lo,target-900))
        rows=work_batch(self.db)
        self.assertEqual(len(rows),5)
        self.assertEqual(sum(row[1]==lo for row in rows),3)
    def test_migrate_only_one(self):
        with self.db:
            self.db.execute('DROP TABLE work_pending')
            self.db.execute("UPDATE work_peer SET last=? WHERE ref=?",(target-900,self.ref))
            self.db.execute("INSERT INTO work_log VALUES(?,'sync',5,4,0,0,0)",(target-900,))
        inbox_schema(self.db)
        self.assertEqual(work_batch(self.db)[0][0],self.ref)
        with self.db:
            self.db.execute('DROP TABLE work_pending')
            self.db.execute("UPDATE work_peer SET last=?",(target-900,))
        inbox_schema(self.db)
        self.assertIsNone(self.db.execute('SELECT 1 FROM work_pending').fetchone())
    def test_prioritized_page(self):
        with self.db:
            self.db.execute("UPDATE work_peer SET last=? WHERE ref=?",(target-900,self.ref))
            self.db.execute("INSERT INTO work_pending VALUES(?,?,0,1)",(self.ref,target-900))
        batch=work_batch(self.db)
        self.assertEqual(batch[0][0],self.ref)
        self.assertEqual(len({x[0] for x in batch}),5)
        with self.db:self.db.execute("UPDATE work_pending SET tries=3")
        self.assertNotIn(self.ref,[x[0] for x in work_batch(self.db)])
        self.accept([Msg(8,lo)])
        self.assertIsNone(self.db.execute("SELECT 1 FROM work_pending").fetchone())
        self.assertEqual(self.db.execute('SELECT resumed FROM work_recovery').fetchone()[0],1)
    def test_lena_retry_after_cooldown(self):
        global slot,status,started,F
        slot='l'
        status=[0]*28
        started=time.monotonic()
        F=Box(messages=Box(GetHistoryRequest=lambda **kw:kw))
        with self.db:
            self.db.execute('UPDATE work_peer SET last=?,off=100 WHERE ref=?',(target-1800,self.ref))
            self.db.execute('INSERT INTO work_pending VALUES(?,?,100,3)',(self.ref,target-3000))
        seen=[]
        async def link(req):
            seen.append((req['offset_id'],req['limit']))
            return Box(messages=[])
        try:
            with patch('asyncio.sleep',return_value=None):asyncio.run(sync_work(self.db,link,self.plan,2))
            self.assertEqual(seen,[(100,4),(0,12)])
            self.assertEqual(self.db.execute('SELECT count(*) FROM work_pending').fetchone()[0],0)
        finally:slot='n'
    def test_pending_rollback(self):
        with self.db:
            self.db.execute("INSERT INTO work_pending VALUES(?,?,2,2)",(self.ref,target-900))
        with self.assertRaises(RuntimeError):self.accept([Msg(8,lo)])
        self.assertEqual(self.count(),0)
        self.assertEqual(self.db.execute("SELECT off FROM work_pending").fetchone()[0],2)
    def test_perf(self):
        pages=[[Msg(5000-i,lo) for i in range(n,n+48)] for n in range(0,4800,48)]
        begin=time.perf_counter()
        cpu=time.process_time()
        off=0
        for page in pages:
            self.accept(page,off)
            off=page[-1].id
        print('4800 synthetic',round(time.perf_counter()-begin,4),'s',round(time.process_time()-cpu,4),'cpu',resource.getrusage(resource.RUSAGE_SELF).ru_maxrss,'KiB')
        self.assertEqual(self.count(),4800)
class FloodWaitError(Exception):pass
class RPCError(Exception):pass
if __name__=='__main__':main()

