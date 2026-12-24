"""Synthetic tests only. No sessions, network or Telegram dependencies."""
import asyncio
import tempfile
import unittest
from dataclasses import replace
from pathlib import Path
from types import SimpleNamespace as Obj
from time import monotonic
from unittest.mock import AsyncMock

from .bh26_cards import Approval, Card, Destination as D, Finding
from .bh26_delivery import _id, provision, deliver_once, Outcome
from .bh26_transport import bind, Check, Pins, owner_from_group


from .bh26_audience import Audience, Live, baseline


class Flood(Exception):
    seconds = 123


class TransportTests(unittest.IsolatedAsyncioTestCase):
    def setUp(self):
        self.pins = Pins(11, 22, -31, -32, 33)
        self.pauses = []
        self.client = Obj(get_me=AsyncMock(return_value=Obj(id=11, bot=False)),
                          get_input_entity=AsyncMock(side_effect=lambda target: target),
                          send_message=AsyncMock(side_effect=lambda peer, text, **kw:
                              Obj(out=True, id=5, sender_id=11, peer_id=peer, message=text)))
        self.verify = AsyncMock(side_effect=lambda card, token:
            Check(self.pins, True, Live(-31 if card.sender=='N' else -32,
                (11,22), 2, True, True, True), True, monotonic()+60, token, owner_peer=33))

    def bound(self, role):
        return bind(client=self.client, loop=asyncio.get_running_loop(),
                    pins=self.pins, role=role, approved=Audience(-31 if role=="N" else -32,33,frozenset((11,22))), verify=self.verify, peer_id=int,
                    flood_error=Flood, pause=lambda *p: self.pauses.append(p))

    async def run_card(self, dest, role):
        card = Card(role, dest, ('event','revision',dest.value), 'test **plain**')
        return await asyncio.to_thread(self.bound(role), card, _id(card))

    async def test_destinations(self):
        for dest in D:
            role, account, target = self.pins.route(dest)
            self.client.get_me.return_value.id = account
            self.client.send_message.side_effect = lambda peer, text, **kw: Obj(
                out=True, id=3, sender_id=account, peer_id=peer, message=text)
            receipt = await self.run_card(dest, role)
            self.assertEqual(receipt.destination, dest)
            self.client.send_message.assert_awaited_with(
                target, 'test **plain**', parse_mode=None, link_preview=False)

    async def test_owner_resolution(self):
        self.assertIsNotNone(await self.run_card(D.N_OWNER,'N'))
        good=self.verify.side_effect
        for target in (None,44):
            self.verify.side_effect=lambda c,t:replace(good(c,t),owner_peer=target)
            self.assertIsNone(await self.run_card(D.N_OWNER,'N'))
        self.client.get_input_entity.assert_not_awaited()
        self.assertEqual(self.client.send_message.await_count,1)

    def test_member_metadata(self):
        types=Obj(ChatFull=Obj,ChatParticipants=Obj,User=Obj,InputPeerUser=Obj)
        allowed=Audience(-31,33,frozenset((11,33)))
        member=Obj(id=33,access_hash=123,bot=False,min=False,deleted=False)
        people=Obj(chat_id=31,participants=[Obj(user_id=11),Obj(user_id=33)])
        response=Obj(full_chat=Obj(id=31,participants=people),users=[member])
        def lookup():
            return owner_from_group(response,self.pins,allowed,'N',types,
                                    lambda u: Obj(user_id=u.id,access_hash=u.access_hash))
        self.assertEqual(lookup().user_id,33)
        for name in ('min','deleted','bot'):
            setattr(member,name,True)
            self.assertIsNone(lookup())
            setattr(member,name,False)
        people.participants.append(Obj(user_id=77))
        self.assertIsNone(lookup())

    async def test_wrong_route(self):
        self.assertIsNone(await self.run_card(D.L_GROUP, 'N'))
        self.assertIsNone(await self.run_card(D.L_GROUP, 'L'))
        self.client.get_input_entity.side_effect = lambda peer: -32
        self.assertIsNone(await self.run_card(D.N_GROUP, 'N'))
        self.client.send_message.assert_not_awaited()

    async def test_revoked(self):
        good = self.verify.side_effect
        for changes in (dict(exclusive=False), 
                        dict(admitted=False), dict(valid_until=0), dict(claim='old'),
                        dict(pins=replace(self.pins, owner=44))):
            self.verify.side_effect = lambda c,t: replace(good(c,t), **changes)
            self.assertIsNone(await self.run_card(D.N_GROUP, 'N'))
        calls = []
        def revoke(card, token):
            calls.append(token)
            return replace(good(card, token), exclusive=len(calls)==1)
        self.verify.side_effect = revoke
        self.assertIsNone(await self.run_card(D.N_GROUP, 'N'))
        self.assertEqual(len(calls), 2)
        self.client.send_message.assert_not_awaited()

    async def test_mismatch(self):
        for field, value in [('peer_id',-32),('sender_id',22),('out',False),
                             ('id',0),('message','other')]:
            def response(peer, text, **kw):
                msg = Obj(out=True, id=1, sender_id=11, peer_id=peer, message=text)
                setattr(msg,field,value)
                return msg
            self.client.send_message.side_effect = response
            self.assertIsNone(await self.run_card(D.N_GROUP,'N'))

    async def test_ambiguous_not_repeated(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder)/'ledger'
            path.touch(mode=0o600)
            provision(path)
            self.client.send_message.side_effect = TimeoutError()
            approval = Approval('N', D.N_GROUP,'sample','v1','NEW',True,True,True,True,True)
            for _ in range(2):
                outcome = await asyncio.to_thread(deliver_once, path,
                    Finding('Example',2,('test',)),review=lambda:approval,handoff=self.bound('N'))
                self.assertIs(outcome, Outcome.HOLD)
            self.client.send_message.assert_awaited_once()

    async def test_audience_change(self):
        good = self.verify.side_effect
        for changes in (dict(complete=False),dict(private=False),dict(can_post_as_self=False),
                        dict(group=-32),dict(members=(11,99)),dict(members=(11,11)),
                        dict(reported=3),dict(members=(11,)),dict(members=(11,22,33))):
            def changed(card,token):
                check = good(card,token)
                return replace(check,audience=replace(check.audience,**changes))
            self.verify.side_effect = changed
            self.assertIsNone(await self.run_card(D.N_GROUP,'N'))
            self.assertIsNone(await self.run_card(D.N_OWNER,'N'))
        self.client.send_message.assert_not_awaited()

    def test_baseline(self):
        rows = [['role','kind','peer_id','basis','as_of_utc']]
        for k,v in [('GROUP','-31'),('OWNER','33'),('MEMBER','11')]:
            rows.append(['N', k,v,'CONFIG','2025-01-01T00:00:00Z'])
        self.assertEqual(baseline(rows,'N'),Audience(-31,33,frozenset([11])))
        for bad in (rows[:-1],rows+[rows[-1]],rows+[['N','MEMBER','=12','CONFIG',rows[-1][-1]]]):
            with self.assertRaises(ValueError):
                baseline(bad,'N')

    def test_web_requires_independent_binding(self):
        rows = [['role','kind','peer_id','basis','as_of_utc']]
        for k,v in [('GROUP_WEB','-31'),('OWNER','33'),('MEMBER','11')]:
            rows.append(['N', k,v,'CONFIG','2025-01-01T00:00:00Z'])
        for group in (None, -32, 31, -1000000000031):
            with self.assertRaises(ValueError):
                baseline(rows,'N',work_group=group)
        self.assertEqual(baseline(rows,'N',work_group=-31).group,-31)

    async def test_flood(self):
        self.client.send_message.side_effect = Flood()
        self.assertIsNone(await self.run_card(D.N_GROUP,'N'))
        self.assertEqual(self.pauses, [('N',124)])
        self.client.send_message.assert_awaited_once()
