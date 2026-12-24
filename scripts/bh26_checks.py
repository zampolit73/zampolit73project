"""Offline only. No connection to the production database or Telegram."""
import unittest
from concurrent.futures import ThreadPoolExecutor
from dataclasses import replace
from datetime import datetime, timezone, timedelta
from decimal import Decimal
from pathlib import Path
from tempfile import TemporaryDirectory

from scripts.bh26_cards import Approval, Destination, Match, Finding, render
from scripts.bh26_delivery import Outcome, Receipt, deliver_once, provision
from scripts.bh26_selection import Attribution, Observation, Profile, Request, Result, market, select
from scripts.bh26_binding import Snapshot, Identity, Record, resolve
from scripts.bh26_flow import BenchReview, MarketReview, route, route_lena


class CardChecks(unittest.TestCase):
    def test_selection_and_handoff(self):
        f=Observation("vendor1","engineer","project","product",verified=True)
        g=replace(f,intermediary="vendor2")
        proof=Attribution("test_company","project","product")
        assert market((f,f),(proof,)) is None
        assert market((f,replace(g,intermediary="ＶＥＮＤＯＲ1 ")),(proof,)) is None
        same=lambda item:replace(item,product=" PROJECT ")
        assert market((same(f),same(g)),(same(proof),)) is None
        assert market((f,g),(replace(proof,project=""),)) is None
        assert market((f,g),(proof,replace(proof,company="other"))) is None
        assert market((f,g),(proof,)).confirmed is False
        assert market((f,g),(replace(proof,direct_confirmation=True),)).confirmed
        assert market((f,g,f),(proof,)).intermediary_count==2
        assert market((replace(f,project_reference='x'),replace(g,project_reference='y')),(proof,)) is None
        now=datetime.now(timezone.utc)
        r=Request('r','v','engineer',frozenset(['middle']),frozenset(['svc']),2,frozenset(['AA']),now.date(),now+timedelta(days=1),'https://t.me/c/1234/56/78','unit',Decimal(3),True,True)
        p=Profile('id','engineer','middle',frozenset(['svc','ui']),2,'AA',now.date(),'unit',Decimal(2),now,'name','contact','https://docs.google.com/document/d/FAKE/edit',True,True)
        s=select(r,p,now)
        assert s.result==Result.MATCH and sum(s.points)==100
        a=Approval('L',Destination.L_GROUP,r.canonical,r.version,'NEW',True,True,True,True,True,True,True,True,True)
        assert render(a,s.card).key==render(a,select(replace(r,source_url="https://t.me/c/9876/54"),p,now).card).key
        assert select(replace(r,russia_only=True),p,now).result==Result.EXCLUDE
        assert select(replace(r,ceiling=Decimal(1)),p,now).result==Result.EXCLUDE
        assert select(replace(r,rate_basis='other'),p,now).result==Result.REVIEW
        assert select(replace(r,ceiling=None),p,now).result==Result.ASK_RATE
        assert select(replace(r,ceiling=None),p,now).points[3]==0
        assert select(r,replace(p,as_of=now-timedelta(hours=13)),now).card is None
        assert select(r,replace(p,available=now.date()+timedelta(days=1)),now).card is None
        assert select(r,replace(p,location='CC'),now).card is None
        assert select(r,replace(p,grade='junior'),now).card is None
        assert select(r,replace(p,years=1),now).card is None
        assert select(r,replace(p,stack=frozenset(['ui'])),now).card is None
        with TemporaryDirectory() as d:
            path=Path(d)/'ledger'
            path.touch(mode=0o600)
            provision(path)
            calls=[]
            def transport(card,token):
                calls.append(card)
                return Receipt(card.destination,token,True)
            def call(read):
                return route(path,review=read,handoff=transport)
            r=replace(r,rate_basis="RUB/h")
            p=replace(p,rate_basis="RUB/h",resume="https://docs.google.com/document/d/SYNTHETIC_DOC_10/edit")
            fields=("direction","svc","middle","AA","","2 ₽","23.12.2026")
            row=Record(fields,p.name,p.contact,p.resume,True,frozenset({"user"}),True)
            other=replace(row,fields=("other",*fields[1:]),name="other",contact="other",
                          resume_url=p.resume.replace("DOC_10","DOC_20"))
            ident=Identity(p.stable_id,"SYNTHETIC_DOC_10",p.name,p.contact,True,True)
            ss=Snapshot(now,(fields,other.fields),(other,row),(ident,),True,True,True)
            snapshot=BenchReview(a,r,p,ss,fields)
            assert resolve(ss,p,fields,now)==p
            for fragment in ("?tab=t.0", "?tab=t.0#heading=h.123abc"):
                linked=replace(row,resume_url=p.resume+fragment)
                shown=replace(p,resume=linked.resume_url)
                assert resolve(replace(ss,current=(linked,other)),shown,fields,now)==p
                public=replace(linked,permission_types=frozenset({"user","anyone"}))
                assert resolve(replace(ss,current=(public,other)),shown,fields,now) is None
            for bad_link in ("?tab=t.0&next=x","?tab=t.1","?tab=t.0#heading=h.x/other",
                             "?tab=t.0#heading=h.a\n","?tab=t.0#evil","?tab=t.0?tab=t.0"):
                linked=replace(row,resume_url=p.resume+bad_link)
                assert resolve(replace(ss,current=(linked,other)),p,fields,now) is None
            for invalid in (replace(ident,in_approved_dec23_pool=False),
                            replace(ident,exceptions_checked=False),
                            replace(ident,specific_minimum=Decimal(4),specific_basis="RUB/h"),
                            replace(ident,specific_basis="RUB/h")):
                assert resolve(replace(ss,approved=(invalid,)),p,fields,now) is None
            individual=replace(ident,specific_minimum=Decimal(4),specific_basis="RUB/h")
            revised=replace(p,rate=Decimal(4))
            assert resolve(replace(ss,approved=(individual,)),revised,fields,now)==revised
            for raw in ("-", "0 ₽", "0", "-2", "2 ₽/день", "от 2"):
                vals=(*fields[:5],raw,fields[-1])
                changed=replace(ss,exported=(vals,),current=(replace(row,fields=vals),))
                assert resolve(changed,p,vals,now) is None
            vals=(*fields[:5],"2\u00a0000 ₽",fields[-1])
            changed=replace(ss,exported=(vals,),current=(replace(row,fields=vals),))
            high=replace(p,rate=Decimal(2000))
            assert resolve(changed,high,vals,now)==high
            assert resolve(replace(ss,current=(row,other)),p,fields,now)==p
            for bad in (replace(row,permission_types=frozenset({"anyone"})),
                        replace(row,audience_checked=False),replace(row,name="changed"),
                        replace(row,contact="changed"),replace(row,resume_url=other.resume_url),
                        replace(row,active=False),replace(row,fields=other.fields)):
                assert resolve(replace(ss,current=(bad,other)),p,fields,now) is None
            assert resolve(replace(ss,approved=()),p,fields,now) is None
            assert resolve(replace(ss,exported=(fields,fields),current=(row,row)),p,fields,now) is None
            assert call(lambda:snapshot)==Outcome.SENT
            assert call(lambda:replace(snapshot,request=replace(r,source_url='https://t.me/c/1111/22')))==Outcome.ALREADY_SENT
            assert call(lambda:replace(snapshot,request=replace(r,version='other')))==Outcome.BLOCKED
            own=replace(snapshot,approval=replace(a,destination=Destination.L_OWNER))
            assert call(lambda:own)==Outcome.SENT
            assert calls[-1].text!=calls[0].text and p.contact not in calls[-1].text
            n=MarketReview(replace(a,destination=Destination.N_GROUP,sender='N',roster_current=False),(f,g),(proof,))
            seq=iter([n,replace(n,candidates=())])
            assert call(lambda:next(seq))==Outcome.HOLD
            assert call(lambda:n)==Outcome.HOLD
            assert call(lambda:replace(n,approval=replace(n.approval,version_key='new')))==Outcome.SENT
            assert len(calls)==3
            assert calls[-1].sender=='N'

            def run_pair(snapshot,send=transport):
                return route_lena(path,review=lambda d:replace(snapshot,approval=replace(snapshot.approval,destination=d)),handoff=send)
            def fresh(ver):
                return replace(snapshot,approval=replace(a,version_key=ver),request=replace(r,version=ver))
            calls.clear()
            both=fresh("both")
            assert run_pair(both)==(Outcome.SENT,Outcome.SENT)
            assert run_pair(both)==(Outcome.ALREADY_SENT,Outcome.ALREADY_SENT)
            assert [c.destination for c in calls]==[Destination.L_GROUP,Destination.L_OWNER]
            lost=fresh("lost")
            assert run_pair(lost,lambda c,k:None)==(Outcome.HOLD,Outcome.BLOCKED)
            assert run_pair(lost)==(Outcome.HOLD,Outcome.BLOCKED)
            assert len(calls)==2
            partial=fresh("partial")
            assert run_pair(partial,lambda c,k:transport(c,k) if c.destination is Destination.L_GROUP else None)==(Outcome.SENT,Outcome.HOLD)
            assert run_pair(partial)==(Outcome.ALREADY_SENT,Outcome.HOLD)
            assert len(calls)==3
            unproven=fresh("unproven")
            def stale(dest):
                return replace(unproven,approval=replace(unproven.approval,destination=dest,
                    ledger_state='SENT' if dest is Destination.L_GROUP else 'NEW'))
            assert route_lena(path,review=stale,handoff=transport)==(Outcome.BLOCKED,Outcome.BLOCKED)
            unproven=both
            assert route_lena(path,review=stale,handoff=transport)==(Outcome.ALREADY_SENT,Outcome.ALREADY_SENT)
            assert len(calls)==3

            from scripts.bh26_flow import lena_action
            calls.clear()
            current=fresh("isolated")
            def read_local(dest):
                return replace(current,approval=replace(current.approval,destination=dest))
            def action(guard,send=transport):
                return lena_action(path,admitted=guard,review=read_local,handoff=send)
            for x in (False,None,1,"yes"):
                assert action(lambda:x)()==(0,0)
            assert not calls
            invoke=action(lambda:True)
            with self.assertRaises(TypeError):invoke("untrusted")
            assert invoke()==(1,1) and invoke()==(2,2)
            assert len(calls)==2
            current=fresh("revoked")
            flag=[True]
            def revoke(card,token):
                flag[0]=False
                return transport(card,token)
            assert action(lambda:flag[0],revoke)()==(1,0)
            assert invoke()==(2,1) and len(calls)==4
            current=fresh("uncertain")
            def fail(card,token):raise TimeoutError("private diagnostic")
            assert action(lambda:True,fail)()==(3,0)
            assert invoke()==(3,0) and len(calls)==4
            current=fresh("final_guard")
            permits=iter([True,True,True,False])
            assert action(lambda:next(permits))()==(3,0)
            assert len(calls)==4

    def test_natasha_two_destinations(self):
        from scripts.bh26_flow import natasha_action, lena_action
        from scripts.bh26_cards import Destination as D
        with TemporaryDirectory() as folder:
            p=Path(folder)/'journal'
            p.touch(mode=0o600)
            provision(p)
            a=Approval('N',D.N_GROUP,'q','v','NEW',True,True,True,True,True,
                       separate_formats_approved=True)
            x=Observation('one','role','project','product',verified=True)
            review=MarketReview(a,(x,replace(x,intermediary='two')),
                                (Attribution('TEST_COMPANY','project','product'),))
            calls=[]
            def source(dest):
                return replace(review,approval=replace(a,destination=dest))
            def accept(card,token):
                calls.append(card)
                return Receipt(card.destination,token,True)
            def run(transport=accept,read=source):
                return natasha_action(p,admitted=lambda:True,review=read,handoff=transport)()
            assert lena_action(p,admitted=lambda:True,review=source,handoff=accept)()==(0,0)
            assert route(p,review=lambda:source(D.N_OWNER),handoff=accept)==Outcome.BLOCKED
            assert not calls
            assert run()==(1,1) and run()==(2,2)
            assert [c.destination for c in calls]==[D.N_GROUP,D.N_OWNER]
            assert all(c.sender=='N' for c in calls)
            assert 'TEST_COMPANY' in calls[0].text and 'TEST_COMPANY' not in calls[1].text
            assert 'Вероятный' in calls[1].text
            a=replace(a,version_key='ambiguous')
            assert run(lambda c,k:Receipt(D.L_GROUP,k,True))==(3,0)
            assert run()==(3,0) and len(calls)==2
            a=replace(a,version_key='partial')
            assert run(lambda c,k:accept(c,k) if c.destination==D.N_GROUP else None)==(1,3)
            assert run()==(2,3) and len(calls)==3
            a=replace(a,version_key='changed')
            def change(d):
                return source(d) if d==D.N_GROUP else replace(source(d),approval=replace(a,destination=d,request_key='other'))
            assert run(read=change)==(1,0)
            assert run()==(2,1)
            assert len(calls)==5
            a=replace(a,version_key='unverified')
            review=replace(review,observations=(x,x))
            assert run()==(0,0) and len(calls)==5

    def test_idempotency_and_privacy(self):
        with TemporaryDirectory() as folder:
            p=Path(folder)/'out.sqlite'
            p.touch(mode=0o600)
            provision(p)
            a=Approval('L',Destination.L_GROUP,'request','version','NEW',True,True,True,True,True,True,True,True,True)
            m=Match('pair','ROLE','GRADE','https://t.me/c/1234/45/67','','PERSON','BENCH_RATE','OK','LOCATION','NOW','CONTACT','https://docs.google.com/document/d/FAKE/edit')
            sent=[]
            def ack(c,k):
                sent.append(c)
                return Receipt(c.destination,k,True)
            def go(x=a,handler=ack,item=m):
                return deliver_once(p,item,review=lambda:x,handoff=handler)
            for flag in list(Approval.__annotations__)[5:]:
                assert go(replace(a,**{flag:False}))==Outcome.BLOCKED
            for state in ('SENT','UNKNOWN','HOLD','LOCAL','CLOSED_INVALID',''):
                assert go(replace(a,ledger_state=state))==Outcome.BLOCKED
            owner=replace(a,destination=Destination.L_OWNER)
            assert go(owner)==Outcome.BLOCKED
            assert not sent
            with ThreadPoolExecutor(8) as workers:
                results=list(workers.map(lambda i:go(),range(16)))
            assert results.count(Outcome.SENT)==1 and sum(x in (Outcome.HOLD,Outcome.ALREADY_SENT) for x in results)==15 and go()==Outcome.ALREADY_SENT
            assert len(sent)==1 and m.source_url in sent[0].text and sent[0].preview is False
            assert go(replace(a,destination=Destination.L_OWNER))==Outcome.SENT
            assert all(x not in sent[-1].text for x in (m.employee,m.bench_rate,m.contact,m.resume_url,m.source_url))
            assert go(owner,item=replace(m,pair_key='second'))==Outcome.BLOCKED
            assert go(replace(owner,version_key='next'))==Outcome.BLOCKED
            b=replace(a,version_key='next')
            def lost(*args):raise TimeoutError()
            assert go(b,lost)==go(b)==Outcome.HOLD
            assert go(replace(owner,version_key='next'))==Outcome.BLOCKED
            b=replace(b,version_key='other')
            assert go(b,lambda c,k:Receipt(Destination.N_GROUP,k,True))==go(b)==Outcome.HOLD
            b=replace(b,version_key='changed')
            checks=iter([b,replace(b,members_verified=False)])
            assert deliver_once(p,m,review=lambda:next(checks),handoff=ack)==go(b)==Outcome.HOLD
            assert len(sent)==2
            partial=replace(a,version_key='partial')
            short=replace(partial,destination=Destination.L_OWNER)
            assert go(partial)==Outcome.SENT
            assert go(short,lost)==Outcome.HOLD
            assert go(partial)==Outcome.ALREADY_SENT and go(short)==Outcome.HOLD
            assert len(sent)==3
            n=replace(a,sender='N',destination=Destination.N_GROUP,roster_current=False)
            assert go(n)==Outcome.BLOCKED
            assert go(n,item=Finding('COMPANY',2,('fact',)))==Outcome.SENT
            assert all(x.encode() not in p.read_bytes() for x in (m.employee,m.source_url,m.resume_url,m.contact))


