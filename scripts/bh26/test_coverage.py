from window_proof import coverage
import sqlite3,unittest
class Check(unittest.TestCase):
    def setUp(self):
        db=self.db=sqlite3.connect(':memory:')
        self.addCleanup(db.close)
        db.executescript("""CREATE TABLE bhwindows(start,stop);
        CREATE TABLE work_peer(ref,forum,floor);
        CREATE TABLE work_pending(ref);
        CREATE TABLE progress(ts,ref,done);
        CREATE TABLE topics(stop,ref,total,dated,complete);
        CREATE TABLE topic_conflict(stop,ref);
        CREATE TABLE topic_index(stop,ref,topic,dated);
        CREATE TABLE topic_probe(stop,ref,topic,done,seen);
        CREATE TABLE topic_history(stop,ref,topic);""")
        db.executemany("INSERT INTO work_peer VALUES(?,?,?)",[(i,int(i<7),1798055100) for i in range(75)])
        db.execute("INSERT INTO progress SELECT 1797992100,ref,0 FROM work_peer")
        for end in (1798054200,1798055100):
            db.execute("INSERT INTO bhwindows VALUES(?,?)",(end-900,end))
            db.execute("INSERT INTO progress SELECT ?,ref,1 FROM work_peer",(end,))
            for table,fields in [('topics','1,1,1'),('topic_index','10,1'),('topic_probe','10,1,1'),('topic_history','10')]:
                db.execute('INSERT INTO '+table+' SELECT ?,ref,'+fields+' FROM work_peer WHERE forum=1',(end,))
        db.commit()
    def proof(self):return coverage(self.db,'l',1798055100)
    def test_good(self):
        self.db.execute('PRAGMA query_only=ON')
        self.assertEqual(self.proof()[-1],2)
    def test_missing(self):
        for change in ['DELETE FROM topic_history','DELETE FROM topic_probe','DELETE FROM topics',
                'UPDATE topic_probe SET done=0','UPDATE progress SET done=0','UPDATE work_peer SET floor=0',
                'INSERT INTO work_pending VALUES(5)','UPDATE topics SET dated=0',
                'INSERT INTO topic_conflict VALUES(1798055100,1)']:
            with self.subTest(change=change):
                self.db.execute(change)
                self.assertEqual(self.proof()[-1],0)
                self.db.rollback()
    def test_gap(self):
        self.db.execute('UPDATE bhwindows SET start=start+1 WHERE stop=1798055100')
        self.assertEqual(self.proof()[-1],1)
    def test_scope(self):
        self.db.execute('DELETE FROM work_peer WHERE ref=2')
        self.assertEqual(self.proof(),[-1])
if __name__=='__main__':unittest.main()
