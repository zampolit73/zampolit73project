"""Local BH26 adapter. No polling, transport, network calls or scheduler.

The authorized route supplies a fresh snapshot on each review. Only a verified
sender may implement the callback. Never call it from the read-only collector.
"""
from __future__ import annotations

from collections.abc import Callable
from dataclasses import dataclass, replace
from datetime import datetime, timezone
from pathlib import Path

from .bh26_cards import Approval, Card, Destination
from .bh26_binding import Snapshot, resolve
from .bh26_delivery import Outcome, Receipt, deliver_once, group_recorded
from .bh26_selection import Attribution, Observation, Profile, Request, market, select


@dataclass(frozen=True, repr=False)
class MarketReview:
    approval: Approval
    observations: tuple[Observation, ...]
    candidates: tuple[Attribution, ...]


@dataclass(frozen=True, repr=False)
class BenchReview:
    approval: Approval
    request: Request
    specialist: Profile
    snapshot: Snapshot
    fields: tuple[str, ...]


def _card_input(snapshot: MarketReview | BenchReview):
    a = snapshot.approval
    if isinstance(snapshot, MarketReview):
        if a.sender != 'N' or a.destination not in (Destination.N_GROUP, Destination.N_OWNER):
            return None
        return market(snapshot.observations, snapshot.candidates)
    if not isinstance(snapshot, BenchReview) or a.sender != 'L':
        return None
    if a.destination not in (Destination.L_GROUP, Destination.L_OWNER):
        return None
    req = snapshot.request
    if req.canonical != a.request_key or req.version != a.version_key:
        return None
    now = datetime.now(timezone.utc)
    person = resolve(snapshot.snapshot, snapshot.specialist, snapshot.fields, now)
    return select(req, person, now).card if person else None


def route(
    ledger: Path, *,
    review: Callable[[], MarketReview | BenchReview],
    handoff: Callable[[Card, str], Receipt | None],
) -> Outcome:
    """One destination per invocation. Hold if the snapshot changes after claim."""
    try:
        initial = review()
        item = _card_input(initial)
    except Exception:
        return Outcome.BLOCKED
    if item is None:
        return Outcome.BLOCKED
    claimed = False

    def checked() -> Approval:
        nonlocal claimed
        if not claimed:
            claimed = True
            return initial.approval
        current = review()
        if current != initial or _card_input(current) != item:
            return replace(initial.approval, ledger_state='HOLD')
        return current.approval

    return deliver_once(ledger, item, review=checked, handoff=handoff)



def _route_pair(
    ledger: Path, *,
    spec: tuple, review: Callable[[Destination], BenchReview | MarketReview],
    handoff: Callable[[Card, str], Receipt | None],
) -> tuple[Outcome, Outcome]:
    """Run the existing route in order. No second channel on an uncertain first."""
    group, owner, kind = spec
    blocked = (Outcome.BLOCKED, Outcome.BLOCKED)
    try:
        source = review(group)
        if not isinstance(source, kind) or source.approval.destination is not group:
            return blocked
        match = _card_input(source)
        if match is None:
            return blocked
    except Exception:
        return blocked

    def checked(dest: Destination) -> BenchReview | MarketReview:
        candidate = review(dest)
        if (not isinstance(candidate, kind)
                or candidate.approval.destination is not dest
                or candidate.approval.request_key != source.approval.request_key
                or candidate.approval.version_key != source.approval.version_key
                or replace(candidate, approval=source.approval) != source
                or _card_input(candidate) != match):
            raise ValueError("inconsistent destination snapshot")
        return candidate

    if source.approval.ledger_state == 'SENT':
        if not group_recorded(ledger, source.approval, match):
            return blocked
        first = Outcome.ALREADY_SENT
    elif source.approval.ledger_state == 'NEW':
        first = route(ledger, review=lambda: checked(group), handoff=handoff)
    else:
        return blocked
    if first not in (Outcome.SENT, Outcome.ALREADY_SENT):
        return first, Outcome.BLOCKED
    return first, route(ledger, review=lambda: checked(owner), handoff=handoff)


_L = (Destination.L_GROUP, Destination.L_OWNER, BenchReview)
_N = (Destination.N_GROUP, Destination.N_OWNER, MarketReview)


def route_lena(ledger: Path, *, review, handoff):
    return _route_pair(ledger, spec=_L, review=review, handoff=handoff)


def route_natasha(ledger: Path, *, review, handoff):
    return _route_pair(ledger, spec=_N, review=review, handoff=handoff)


def _action(
    ledger: Path, *,
    admitted: Callable[[], bool],
    spec: tuple, review: Callable[[Destination], BenchReview | MarketReview],
    handoff: Callable[[Card, str], Receipt | None],
) -> Callable[[], tuple[int, int]]:
    """Bind on the trusted side. The scheduler supplies no payload or address.

    Admission must be checked locally against the live acceptance record,
    exclusive sender ownership, current slot and authenticated channel.
    No callbacks are selected by incoming data. Return only numeric outcomes.
    """
    codes = {Outcome.BLOCKED: 0, Outcome.SENT: 1, Outcome.ALREADY_SENT: 2,
             Outcome.HOLD: 3}

    def require_admission() -> None:
        if admitted() is not True:
            raise PermissionError("route inactive")

    def snapshot(destination: Destination) -> BenchReview | MarketReview:
        require_admission()
        return review(destination)

    def transfer(card: Card, token: str) -> Receipt | None:
        require_admission()
        return handoff(card, token)

    def invoke() -> tuple[int, int]:
        try:
            group, owner = _route_pair(ledger, spec=spec, review=snapshot, handoff=transfer)
            return codes[group], codes[owner]
        except Exception:
            # Unknown outcome. Never feed an exception or an automatic retry
            # to the scheduler. The authoritative ledger requires inspection.
            return 3, 3

    return invoke


def lena_action(ledger: Path, *, admitted, review, handoff):
    return _action(ledger, spec=_L, admitted=admitted, review=review, handoff=handoff)


def natasha_action(ledger: Path, *, admitted, review, handoff):
    return _action(ledger, spec=_N, admitted=admitted, review=review, handoff=handoff)
