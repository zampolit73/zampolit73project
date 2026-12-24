"""Disabled until an exclusive route and independently verified pins exist.

Called by the synchronous delivery ledger on a worker thread, never by
the reader. The account event loop owns the already authenticated client.
No session creation, dialog search, fallback recipients or automatic retry.
"""
import asyncio
from dataclasses import dataclass, field
from time import monotonic

from .bh26_cards import Destination
from .bh26_audience import Audience, Live
from .bh26_delivery import Receipt, _id


@dataclass(frozen=True, repr=False)
class Pins:
    n: int
    l: int
    n_group: int
    l_group: int
    owner: int

    def route(self, dest):
        people = (self.n, self.l, self.owner)
        groups = (self.n_group, self.l_group)
        if (any(type(x) is not int or x <= 0 for x in people)
                or len(set(people)) != 3 or self.n_group == self.l_group
                or any(type(x) is not int or x >= 0 for x in groups)):
            raise ValueError("invalid route")
        return {
            Destination.N_GROUP: ('N', self.n, self.n_group),
            Destination.N_OWNER: ('N', self.n, self.owner),
            Destination.L_GROUP: ('L', self.l, self.l_group),
            Destination.L_OWNER: ('L', self.l, self.owner),
        }[dest]


@dataclass(frozen=True, repr=False)
class Check:
    # Supplied by the trusted local authority, never by message content.
    pins: Pins
    exclusive: bool
    audience: Live
    admitted: bool
    valid_until: float  # monotonic deadline of the current claim
    claim: str
    # Never persist the owner access hash. A fresh, non-minimal User from
    # the authenticated working group's metadata is the only source.
    owner_peer: object = field(default=None, repr=False, compare=False)

    def accepts(self, token, approved, role):
        return (self.exclusive is True and self.audience.matches(approved, self.pins, role)
                and self.admitted is True and self.claim == token
                and monotonic() < self.valid_until < float('inf'))


def owner_from_group(reply, pins, approved, role, types, input_peer):
    """Resolve the owner on the current account without a private dialog lookup."""
    expected = pins.route(Destination.N_GROUP if role == 'N' else Destination.L_GROUP)[2]
    if role not in ('N', 'L') or approved.group != expected or pins.owner != approved.owner:
        return None
    info = reply.full_chat
    if not isinstance(info, types.ChatFull) or info.id != -expected:
        return None
    members = info.participants
    if not isinstance(members, types.ChatParticipants) or members.chat_id != info.id:
        return None
    ids = tuple(p.user_id for p in members.participants)
    if len(ids) != len(approved.members) or frozenset(ids) != approved.members or pins.owner not in ids:
        return None
    users = [u for u in reply.users if isinstance(u, types.User) and u.id == pins.owner]
    if len(users) != 1:
        return None
    user = users[0]
    if user.bot or user.deleted or user.min or not user.access_hash:
        return None
    peer = input_peer(user)
    if (not isinstance(peer, types.InputPeerUser) or peer.user_id != pins.owner
            or peer.access_hash != user.access_hash):
        return None
    return peer


def bind(*, client, loop, pins, role, approved: Audience, verify, peer_id, flood_error, pause):
    """verify(card,token) freshly checks claim, audience, pause and sole ownership.
    pause(role,seconds) durably blocks this account before another operation.
    Supply Telethon utils.get_peer_id and FloodWaitError from the pinned runtime.
    The caller serializes all operations for this account. No default approval.
    """
    async def transfer(card, token, deadline):
        try:
            sender, account, target = pins.route(card.destination)
            if (sender != role or card.sender != sender or token != _id(card)
                    or card.key[2] != card.destination.value or card.preview is not False):
                return None
            check = await verify(card, token)
            if check.pins != pins or not check.accepts(token, approved, role):
                return None
            user = await client.get_me()
            if not user or user.bot or user.id != account:
                return None
            personal = card.destination in (Destination.N_OWNER, Destination.L_OWNER)
            peer = check.owner_peer if personal else await client.get_input_entity(target)
            if peer is None or peer_id(peer) != target:
                return None
            current = await verify(card, token)
            if (current.pins != pins or not current.accepts(token, approved, role)
                    or not check.accepts(token, approved, role) or monotonic() >= deadline):
                return None
            if personal:
                if current.owner_peer is None or peer_id(current.owner_peer) != target:
                    return None
                peer = current.owner_peer
            sent = await client.send_message(peer, card.text, parse_mode=None,
                                             link_preview=False)
            if (sent.out is True and type(sent.id) is int and sent.id > 0
                    and sent.sender_id == account and peer_id(sent.peer_id) == target
                    and sent.message == card.text):
                return Receipt(card.destination, token, True)
        except flood_error as error:
            pause(role, max(1, int(error.seconds)) + 1)
        return None

    def handoff(card, token):
        if not loop.is_running():
            return None
        try:
            if asyncio.get_running_loop() is loop:
                return None
        except RuntimeError:
            pass
        future = asyncio.run_coroutine_threadsafe(
            transfer(card, token, monotonic() + 20), loop)
        try:
            return future.result(timeout=25)
        except Exception:
            future.cancel()
            # Even cancellation may follow acceptance. Keep the durable HOLD.
            return None
    return handoff


async def dispatch_pair(*, ledger, role, client, pins, approved, admitted,
                        review, verify, peer_id, flood_error, pause):
    """One reviewed pair on an existing account loop. No background work.

    The host must hold exclusive delivery ownership until return. A cancellation
    revokes pending work and joins the ledger worker before releasing ownership.
    """
    from threading import Event
    from contextlib import closing
    from .bh26_delivery import _connect
    from .bh26_flow import natasha_action, lena_action

    if role not in ('N', 'L'):
        return 0, 0
    stopped = Event()

    def active():
        return not stopped.is_set() and admitted() is True

    def reserved(token):
        with closing(_connect(ledger)) as db:
            return db.execute(
                "SELECT state,confirmed_utc FROM bh26_delivery WHERE id=?", (token,)
            ).fetchone() == ('HOLD', None)

    async def guarded(card, token):
        if stopped.is_set() or token != _id(card):
            raise PermissionError("inactive claim")
        snapshot = await verify(card, token)
        if not await asyncio.to_thread(reserved, token) or not await asyncio.to_thread(active) or stopped.is_set():
            raise PermissionError("lost claim")
        return snapshot

    handoff = bind(client=client, loop=asyncio.get_running_loop(), pins=pins,
                   role=role, approved=approved, verify=guarded, peer_id=peer_id,
                   flood_error=flood_error, pause=pause)
    action = natasha_action if role == 'N' else lena_action
    worker = asyncio.create_task(asyncio.to_thread(
        action(ledger, admitted=active, review=review, handoff=handoff)))
    try:
        return await asyncio.shield(worker)
    except asyncio.CancelledError:
        stopped.set()
        await asyncio.shield(worker)
        raise
