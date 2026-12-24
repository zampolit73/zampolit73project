"""Exercise reader interval reuse on synthetic state. No network."""
import ast,sqlite3,sys,unittest
from pathlib import Path
tree=ast.parse(Path(sys.argv.pop(1)).read_text())
for node in tree.body:
    if isinstance(node,ast.FunctionDef) and node.name in ('merge_history','sync_allowance'):
        exec(compile(ast.Module([node],type_ignores=[]),'reader','exec'))

start=1798100100
end=start+900
slot='n'
class Merge(unittest.TestCase):
    def setUp(self):
        d=self.d=sqlite3.connect(':memory:')
        self.addCleanup(d.close)
        d.executescript("""CREATE TABLE work_peer(ref PRIMARY KEY,floor,ceiling,off);
        CREATE TABLE work_pending(ref PRIMARY KEY);
        CREATE TABLE bhwindows(start,stop);
        CREATE TABLE progress(ts,ref,done,PRIMARY KEY(ts,ref));""")
        d.executemany('INSERT INTO work_peer VALUES(?,?,?,0)',[(i,start,start) for i in range(89)])
        for stop in [end,end+900]:
            d.execute('INSERT INTO bhwindows VALUES(?,?)',(stop-900,stop))
            d.execute('INSERT INTO progress SELECT ?,ref,1 FROM work_peer',(stop,))
        d.commit()
    def test_contiguous(self):
        self.assertEqual(merge_history(self.d,end),89)
        self.assertEqual(merge_history(self.d,end),0)
        self.assertEqual(merge_history(self.d,end+900),89)
        self.assertEqual(self.d.execute('SELECT min(floor),max(ceiling) FROM work_peer').fetchone(),(end+900,end+900))
        self.assertEqual(sync_allowance(self.d,end,end+900),1)
    def test_gaps(self):
        d=self.d
        d.execute('UPDATE work_peer SET floor=floor-1 WHERE ref=1')
        d.execute('UPDATE work_peer SET off=9 WHERE ref=2')
        d.execute('INSERT INTO work_pending VALUES(3)')
        d.execute('UPDATE progress SET done=0 WHERE ref=4 AND ts=?',(end,))
        d.execute('DELETE FROM progress WHERE ref=5 AND ts=?',(end,))
        d.execute('UPDATE work_peer SET floor=?,ceiling=? WHERE ref=6',(end+3600,end+3600))
        self.assertEqual(merge_history(d,end+900),2*(89-6))
        self.assertEqual(d.execute('SELECT ref FROM work_peer WHERE floor<? ORDER BY ref',(end,)).fetchall(),[(i,) for i in range(1,6)])
        self.assertEqual(d.execute('SELECT floor FROM work_peer WHERE ref=6').fetchone(),(end+3600,))
        self.assertEqual(sync_allowance(d,end,end+900),5)
    def test_archive(self):
        self.d.execute('UPDATE bhwindows SET start=1797969600,stop=1797992100')
        self.d.execute('UPDATE work_peer SET floor=1797969600')
        self.assertEqual(merge_history(self.d,end+900),0)
    def test_rollback(self):
        d=self.d
        d.executescript("CREATE TRIGGER abort_merge BEFORE UPDATE ON work_peer WHEN NEW.floor>%d BEGIN SELECT RAISE(ABORT,'fail'); END;"%end)
        with self.assertRaises(sqlite3.IntegrityError):merge_history(d,end+900)
        self.assertEqual(d.execute('SELECT max(floor) FROM work_peer').fetchone(),(start,))
if __name__=='__main__':unittest.main()
