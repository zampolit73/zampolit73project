import dispatch as d
from unittest.mock import patch
import tempfile,sqlite3,time,unittest,hashlib,os
from pathlib import Path
class Dispatch(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        d.base=Path(self.temp.name)
        d.permit=d.base/'permit'
        d.slot=1798030800
        self.db=sqlite3.connect(d.base/'runs.sqlite')
        self.addCleanup(self.db.close)
        self.db.executescript('CREATE TABLE runs(slot INTEGER PRIMARY KEY,result TEXT);CREATE TABLE config(k,resume);INSERT INTO config VALUES(1,0);INSERT INTO runs VALUES(1798029900,"{}");')
    def test_bounds(self):
        for sec in [0,60,670,899,900]:self.assertFalse(d.eligible(d.slot+sec,d.slot))
        self.assertTrue(d.eligible(d.slot+180,d.slot))
        self.assertFalse(d.eligible(1799798400+180,1799798400))
    def test_hash(self):
        with patch.object(d,'summary',return_value=[1]*3),patch.object(time,'time',return_value=d.slot+180):
            with self.assertRaises(FileNotFoundError):d.main()
    def test_guards(self):
        src=Path('dispatch.py').read_text()
        a=src.index('    import hashlib')
        b=src.index('    record=query()')
        ns=dict(vars(d))
        exec(src[src.index('def main()'):a]+src[b:src.index("if __name__")],ns)
        ns.update(summary=lambda:[1]*3,active=lambda x:False)
        with patch.object(time,'time',return_value=d.slot+180),patch.object(d.subprocess,'run') as runner:
            self.db.execute("UPDATE config SET resume=?",(d.slot+220,))
            self.db.commit()
            self.assertEqual(ns['main'](),[94])
            self.db.execute("UPDATE config SET resume=0")
            self.db.commit()
            d.permit.touch()
            self.assertEqual(ns['main'](),[93])
            d.permit.unlink()
            self.db.execute("INSERT INTO runs VALUES(?,NULL)",(d.slot,))
            self.db.commit()
            self.assertEqual(ns['main'](),[92])
            runner.assert_not_called()
            self.db.execute('DELETE FROM runs WHERE slot=?',(d.slot,))
            self.db.commit()
            def run(cmd,**kwargs):
                if cmd[0]=='systemctl':
                    self.assertEqual(d.permit.read_text(),str(d.slot))
                    self.db.execute('INSERT INTO runs VALUES(?,?)',(d.slot,'{"n":[0,0,0,0,0,0,0,0,0,0,0,0,0,0],"l":[0,0,0,0,0,0,0,0,0,0,0,0,0,0]}'))
                    self.db.commit()
                else:(d.base/'selection').touch()
                return d.subprocess.CompletedProcess(cmd,0)
            runner.side_effect=run
            self.assertEqual(ns['main'](),[0,0,0])
            self.assertEqual(ns['main'](),[92])
            self.assertFalse(d.permit.exists())
            self.assertFalse((d.base/'selection').exists())
            self.assertEqual(runner.call_count,2)
if __name__=='__main__':unittest.main()
