"""Synthetic full-path transport tests. Never opens a Telegram session."""
import asyncio
from dataclasses import replace
from datetime import datetime, timedelta, timezone
from decimal import Decimal
from pathlib import Path
from tempfile import TemporaryDirectory
from time import monotonic
from types import SimpleNamespace as Box
from unittest import IsolatedAsyncioTestCase

from scripts.bh26_cards import Approval, Destination as D
from scripts.bh26_binding import Identity, Record, Snapshot
from scripts.bh26_selection import Attribution, Observation, Profile, Request
from scripts.bh26_flow import BenchReview, MarketReview
from scripts.bh26_transport import Pins, Audience, Check, Live, dispatch_pair
from scripts.bh26_delivery import provision


class Flood(Exception):
    seconds = 12


class Pair(IsolatedAsyncioTestCase):
    def setUp(self):
        tmp = TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.path = Path(tmp.name)/'journal'
        self.path.touch(mode=0o600)
        provision(self.path)
        self.sent = []
        self.fail = None
        self.pins = Pins(11,22,-31,-32,33)

    async def deliver(self, role, exclusive=True):
        user, group = (11,-31) if role=='N' else (22,-32)
        now = datetime.now(timezone.utc)
        stack = frozenset(['svc'])
        def review(dest):
            a = Approval(role,dest,'job','v','NEW',True,True,True,True,True,True,True,True,True)
            if role=='N':
                x = Observation('one','role','project','product',verified=True)
                return MarketReview(a,(x,replace(x,intermediary='two')),
                                    (Attribution('TESTCO','project','product'),))
            req = Request('job','v','role',frozenset(['middle']),stack,2,frozenset(['AA']),
                          now.date(),now+timedelta(days=1),'https://t.me/c/1234/56/78','RUB/h',None,True,True)
            person = Profile('id','role','middle',stack,2,'AA',now.date(),'RUB/h',Decimal(2),now,
                             'TESTNAME','TESTCONTACT','https://docs.google.com/document/d/SYNTHETIC_DOC_10/edit',True,True)
            fields = ('direction','svc','middle','AA','','2 ₽','23.12.2026')
            row = Record(fields,person.name,person.contact,person.resume,True,frozenset(['user']),True)
            ident = Identity('id','SYNTHETIC_DOC_10',person.name,person.contact,True,True)
            return BenchReview(a,req,person,Snapshot(now,(fields,),(row,),(ident,),True,True,True),fields)
        async def verify(card, token):
            return Check(self.pins,exclusive,Live(group,(user,33),2,True,True,True),
                         True,monotonic()+20,token,owner_peer=33)
        async def get_me():return Box(id=user,bot=False)
        async def peer(v):
            self.assertLess(v,0)
            return v
        async def send(target, text, **options):
            self.sent.append((user,target,text))
            if target==self.fail:raise TimeoutError
            return Box(out=True,id=1,sender_id=user,peer_id=target,message=text)
        return await dispatch_pair(ledger=self.path, role=role, pins=self.pins,
            client=Box(get_me=get_me,get_input_entity=peer,send_message=send),
            approved=Audience(group,33,frozenset((user,33))),admitted=lambda:exclusive,
            review=review,verify=verify,peer_id=int,flood_error=Flood,pause=lambda *args:None)

    async def test_both_roles(self):
        self.assertEqual(await asyncio.gather(self.deliver('L'),self.deliver('N')),[(1,1),(1,1)])
        for role, sender, group in [('N',11,-31),('L',22,-32)]:
            self.assertEqual(await self.deliver(role),(2,2))
            self.assertEqual([p for u,p,_ in self.sent if u==sender],[group,33])
        self.assertEqual(len(self.sent),4)
        for _,target,text in self.sent:
            if target==33:
                for marker in ('TESTNAME','TESTCONTACT','TESTCO','https://'):
                    self.assertNotIn(marker,text)

    async def test_exclusive(self):
        self.assertEqual(await self.deliver('L',False),(0,0))
        self.assertFalse(self.sent)

    async def test_partial(self):
        self.fail=33
        self.assertEqual(await self.deliver('L'),(1,3))
        self.assertEqual(await self.deliver('L'),(2,3))
        self.assertEqual(len(self.sent),2)

    async def test_uncertain_group(self):
        self.fail=-31
        self.assertEqual(await self.deliver('N'),(3,0))
        self.assertEqual(await self.deliver('N'),(3,0))
        self.assertEqual(len(self.sent),1)
