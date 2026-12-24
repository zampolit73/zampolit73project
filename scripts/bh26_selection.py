"""BH26 local selection, no I/O. Inputs must be normalized and verified upstream.

Use the same stable canonical request and material version across both accounts.
Never derive identity from the chat, sender, discovery slot or roster row number.
A candidate group is evidence for review, not an authorization to send.
"""
from __future__ import annotations

from dataclasses import dataclass, field
from datetime import date, datetime, timedelta
from decimal import Decimal
from enum import Enum
from hashlib import sha256
from itertools import combinations
import json
import unicodedata

from .bh26_cards import Finding, Match, key


@dataclass(frozen=True, repr=False)
class Observation:
    intermediary: str
    role: str
    # Distinct, verified non-generic features. Role and stack alone do not qualify.
    project: str = ""
    product: str = ""
    interview: str = ""
    project_reference: str = ""
    verified: bool = False


@dataclass(frozen=True, repr=False)
class Attribution:
    company: str
    # Markers independently corroborated for this company.
    project: str = ""
    product: str = ""
    interview: str = ""
    project_reference: str = ""
    direct_confirmation: bool = False


def market(observations: tuple[Observation, ...],
           attributions: tuple[Attribution, ...]) -> Finding | None:
    """N: compare intermediaries without reading any employee information.

    Conservative rule: matching reference or two distinct specific markers.
    Never claim a confirmed company solely from a publication similarity.
    """
    def canonical(value):
        return " ".join(unicodedata.normalize("NFKC", value).casefold().split())
    labels = {"project": "Описание проекта", "product": "Продукт",
              "interview": "Этапы интервью", "project_reference": "Код проекта"}
    matches = {}
    for left, right in combinations(observations, 2):
        if left.verified is not True or right.verified is not True:
            continue
        if not left.role.strip() or left.role != right.role:
            continue
        if not left.intermediary.strip() or not right.intermediary.strip():
            continue
        if canonical(left.intermediary) == canonical(right.intermediary):
            continue
        for company in attributions:
            records = (left, right, company)
            if not company.company.strip():
                continue
            refs = {r.project_reference for r in records if r.project_reference.strip()}
            if len(refs) > 1:
                continue
            common = {k for k in labels if getattr(left, k).strip()
                      and getattr(left, k) == getattr(right, k) == getattr(company, k)}
            if "project_reference" not in common and len({canonical(getattr(left, k)) for k in common}) < 2:
                continue
            identity = (company.company, left.role)
            brokers, signals, confirmed = matches.setdefault(identity, (set(), set(), set()))
            brokers.update(canonical(r.intermediary) for r in (left, right))
            signals.update(common)
            confirmed.add(company.direct_confirmation is True)
    if len(matches) != 1:
        return None
    (name, _), (brokers, signals, confirmed) = next(iter(matches.items()))
    return Finding(name, len(brokers), tuple(labels[k] for k in labels if k in signals),
                   confirmed == {True})


@dataclass(frozen=True, repr=False)
class Request:
    canonical: str
    version: str
    role: str
    grades: frozenset[str]
    stack: frozenset[str]
    years: int | None
    locations: frozenset[str]
    latest_start: date | None
    expires: datetime
    source_url: str
    # All rates must share currency, time unit and tax basis.
    rate_basis: str
    ceiling: Decimal | None
    external_tm: bool = False
    conditions_verified: bool = False
    russia_only: bool = False


@dataclass(frozen=True, repr=False)
class Profile:
    stable_id: str
    role: str
    grade: str
    stack: frozenset[str]
    years: int | None
    location: str
    available: date | None
    rate_basis: str
    rate: Decimal
    as_of: datetime
    name: str = field(repr=False)
    contact: str = field(repr=False)
    resume: str = field(repr=False)
    active: bool = False
    compatible: bool = False


class Result(Enum):
    REVIEW = "Проверить"
    EXCLUDE = "Не подходит"
    ASK_RATE = "Уточнить ставку"
    MATCH = "Совпадение"


@dataclass(frozen=True, repr=False)
class Selection:
    result: Result
    points: tuple[int, int, int, int, int] | None = None
    card: Match | None = None


def select(req: Request, person: Profile, now: datetime) -> Selection:
    """L: apply eligibility gates first. Never use the score as a send threshold."""
    hold = Selection(Result.REVIEW)
    no = Selection(Result.EXCLUDE)
    if any(t.tzinfo is None or t.utcoffset() is None for t in (now, req.expires, person.as_of)):
        return hold
    if not timedelta(0) <= now - person.as_of <= timedelta(hours=12):
        return hold
    if now >= req.expires or req.russia_only or not person.active:
        return no
    if not all(x is True for x in (req.external_tm, req.conditions_verified,
                                    person.active, person.compatible)):
        return hold
    if not all((req.role, req.stack, req.grades, person.role, person.grade, person.location,
                person.stack, person.available, person.rate_basis)):
        return hold
    if any(not x.strip() for x in req.stack | req.grades | req.locations):
        return hold
    if req.role != person.role or person.grade not in req.grades or not req.stack <= person.stack:
        return no
    if req.locations and person.location not in req.locations:
        return no
    if req.latest_start and person.available > req.latest_start:
        return no
    if req.years is not None:
        if person.years is None or min(person.years, req.years) < 0:
            return hold
        if person.years < req.years:
            return no
    if not person.rate.is_finite() or person.rate <= 0:
        return hold
    if req.ceiling is not None:
        if req.rate_basis != person.rate_basis or not req.ceiling.is_finite() or req.ceiling <= 0:
            return hold
        if person.rate > req.ceiling:
            return no
    key(req.version)
    pair = sha256(json.dumps([key(req.canonical), key(person.stable_id)]).encode()).hexdigest()
    points = (35, 25 if req.years is not None else 0, 15,
              15 if req.ceiling is not None else 0, 10 if req.latest_start else 0)
    rate = "" if req.ceiling is None else f"{req.ceiling} {req.rate_basis}"
    card = Match(pair, req.role, person.grade, req.source_url, rate, person.name,
                 f"{person.rate} {person.rate_basis}", ", ".join(sorted(req.stack)),
                 person.location, person.available.isoformat(), person.contact, person.resume,
                 "Ставку заказчика" if not rate else "")
    return Selection(Result.MATCH if rate else Result.ASK_RATE, points, card)

