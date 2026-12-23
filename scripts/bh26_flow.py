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
        if a.sender != 'N' or a.destination is not Destination.N_GROUP:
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



def route_lena(
    ledger: Path, *,
    review: Callable[[Destination], BenchReview],
    handoff: Callable[[Card, str], Receipt | None],
) -> tuple[Outcome, Outcome]:
    """Run the existing route in order. No second channel on an uncertain first."""
    group = Destination.L_GROUP
    owner = Destination.L_OWNER
    blocked = (Outcome.BLOCKED, Outcome.BLOCKED)
    try:
        source = review(group)
        if not isinstance(source, BenchReview) or source.approval.destination is not group:
            return blocked
        match = _card_input(source)
        if match is None:
            return blocked
    except Exception:
        return blocked

    def checked(dest: Destination) -> BenchReview:
        candidate = review(dest)
        if (not isinstance(candidate, BenchReview)
                or candidate.approval.destination is not dest
                or candidate.request != source.request
                or candidate.specialist != source.specialist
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
