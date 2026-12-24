"""Synthetic scope and group checks against the reviewed reader."""
import ast, sqlite3, asyncio, sys, unittest
from pathlib import Path
from types import SimpleNamespace as Box
from unittest.mock import AsyncMock

T=Box(**{key:type(key,(Box,),{}) for key in ('ChatFull','Chat','ChatParticipants','User','InputPeerChat')})
F=Box(messages=Box(GetFullChatRequest=Box))
class RPCError(Exception):pass
class FloodWaitError(RPCError):pass
tree=ast.parse(Path(sys.argv.pop(1)).read_text())
for node in tree.body:
    if isinstance(node,(ast.FunctionDef,ast.AsyncFunctionDef)) and node.name in ('assess_group','check_group'):
        exec(compile(ast.Module([node],type_ignores=[]),'reader','exec'))

class Check(unittest.IsolatedAsyncioTestCase):
    def setUp(self):
        global status, target, client_id, audience
        status=[0]*28
        target=1
        client_id=[11]
        audience=[-7,33,[11,33]]
        self.db=sqlite3.connect(':memory:')
        self.addCleanup(self.db.close)
        self.roster=T.ChatParticipants(chat_id=7,participants=[Box(user_id=v) for v in (11,33)])
        self.chat=T.Chat(id=7,left=False,deactivated=False,migrated_to=None,participants_count=2)
        self.data=Box(full_chat=T.ChatFull(id=7,participants=self.roster),chats=[self.chat],
                      users=[T.User(id=v,bot=False,deleted=False,access_hash=123) for v in (11,33)])
        self.plan={1:(T.InputPeerChat(),-7,False)}
    def assess(self):return assess_group(self.data,audience[0],audience[2],audience[1],11)
    def test_results(self):
        self.assertEqual(self.assess(),1)
        for obj,key,value,code in [(self.chat,'left',True,2),(self.chat,'participants_count',3,3),
              (self.roster.participants[1],'user_id',99,4),(self.data.users[1],'deleted',True,5),
              (self.data.users[1],'bot',True,6),(self.data.users[1],'access_hash',None,7)]:
            old=getattr(obj,key)
            setattr(obj,key,value)
            self.assertEqual(self.assess(),code)
            setattr(obj,key,old)
        self.chat.default_banned_rights=Box(send_messages=True)
        self.assertEqual(self.assess(),8)
    async def test_scope(self):
        global target
        client=AsyncMock(return_value=self.data)
        await check_group(self.db,client,{})
        await check_group(self.db,client,{1:(Box(),-7,False)})
        client.assert_not_awaited()
        await check_group(self.db,client,self.plan)
        target+=1
        await check_group(self.db,client,self.plan)
        client.assert_awaited_once()
        self.assertEqual(self.db.execute('SELECT result FROM audience_audit').fetchone(),(1,))
    async def test_flood(self):
        client=AsyncMock(side_effect=FloodWaitError())
        with self.assertRaises(FloodWaitError):await check_group(self.db,client,self.plan)
        self.assertEqual(self.db.execute('SELECT result FROM audience_audit').fetchone(),(0,))
if __name__=='__main__':unittest.main()
