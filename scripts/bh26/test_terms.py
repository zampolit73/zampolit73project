import unittest,sqlite3
from terms import rate_check,review_terms
class Test(unittest.TestCase):
    def test_unknown(self):
        for a in ('0','-', '', 'от 2000','-100'):
            self.assertEqual(rate_check('1000 ₽/ч',a),'profile_missing')
        self.assertEqual(rate_check('Нужен senior','2\xa0000 ₽'),'ask')
    def test_bounds(self):
        for b,v in [('ставка до 2 000 ₽/ч','nominal'),('1999 руб/час','below'),('2500 рублей в час','nominal'),('2000 ₽/ч без НДС','manual'),('2500-3000 ₽/ч','manual'),('2000 ₽/ч и 2300 ₽/ч','manual'),('от 2300 ₽/ч','manual'),('2200 в час','manual')]:
            self.assertEqual(rate_check(b,'2 000 ₽'),v)
    def test_context(self):
        from terms import quote
        self.assertEqual(rate_check('.NET 3+ года 2500 ₽/ч','2500'),'nominal')
        self.assertEqual(rate_check('.NET 3+ года','2500'),'ask')
        self.assertEqual(quote('2500 ₽/ч с НДС')[2],128|8|32)
        self.assertEqual(quote('2500 ₽/ч без НДС')[2],128|8|16)
        self.assertEqual(quote('NET 2500 ₽/ч')[0],'manual')
        self.assertEqual(quote('2500 ₽/ч gross')[2],128|64)
    def test_refresh(self):
        db=sqlite3.connect(':memory:')
        db.execute('CREATE TABLE work_inbox(ref,mid,version,body,stage,stamp)')
        db.executemany('INSERT INTO work_inbox VALUES(?,?,?,?,?,?)',[(b'a',1,1,'1500 ₽/ч','stack_grade',90000),(b'a',1,2,'2300 ₽/ч','stack_grade',90000)])
        db.execute("INSERT INTO work_inbox VALUES(X'62',2,1,'3000 ₽/ч','stack_grade',100000)")
        def run(price,stamp):
            review_terms(db,[('a',price,'location','limit',stamp)],100000,lambda v:v,lambda t,e:['review/'+e+'/a'])
            return db.execute('SELECT flag,version FROM work_terms').fetchall()
        self.assertEqual(run('2200 ₽',99999),[('nominal',2)])
        self.assertEqual(run('2400 ₽',99999),[('below',2)])
        self.assertEqual(run('2200 ₽',56800),[('stale',2)])
        db.execute("INSERT INTO work_inbox VALUES(X'61',1,3,'closed','review',90000)")
        self.assertEqual(run('2200 ₽',99999),[])
        db.close()
if __name__=='__main__':unittest.main()
