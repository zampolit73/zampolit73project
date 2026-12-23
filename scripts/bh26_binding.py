"""Fail-closed, local join of a reviewed identity and a current corporate row.

No Drive calls or persistence. Inputs are resolved in the authorized corporate
context. Nothing from this module may be written into the nine-column export.
The approved identity is supplied independently of the current row order.
"""
from __future__ import annotations

from collections import Counter
from dataclasses import dataclass, replace
from datetime import datetime, timedelta
from decimal import Decimal
import re
import unicodedata

from .bh26_selection import Profile


@dataclass(frozen=True, repr=False)
class Identity:
    stable_id: str
    document: str
    name: str
    contact: str


@dataclass(frozen=True, repr=False)
class Record:
    # Source columns B, C, D, H, K, P, L, never the physical row number.
    fields: tuple[str, ...]
    name: str
    contact: str
    resume_url: str
    active: bool
    # Require an explicit, fresh effective-access check, including inheritance.
    permission_types: frozenset[str]
    audience_checked: bool = False


@dataclass(frozen=True, repr=False)
class Snapshot:
    as_of: datetime
    exported: tuple[tuple[str, ...], ...]
    current: tuple[Record, ...]
    approved: tuple[Identity, ...]
    source_verified: bool = False
    roster_acl_verified: bool = False
    identity_registry_verified: bool = False


def _norm(s: str) -> str:
    return " ".join(unicodedata.normalize("NFC", s).split()).casefold()


def _document(url: str) -> str | None:
    m = re.fullmatch(
        r"https://(?:docs\.google\.com/document|drive\.google\.com/file)/d/"
        r"([A-Za-z0-9_-]{10,})(?:/(?:edit|view|preview))?(?:\?usp=(?:sharing|drive_link))?",
        url,
    )
    return m.group(1) if m else None


def resolve(snapshot: Snapshot, profile: Profile, fields: tuple[str, ...],
            now: datetime) -> Profile | None:
    """Return only a verified private profile. Never infer a person by similarity."""
    if not all(v is True for v in (snapshot.source_verified, snapshot.roster_acl_verified,
                                    snapshot.identity_registry_verified)):
        return None
    if now.utcoffset() is None or snapshot.as_of.utcoffset() is None:
        return None
    if not timedelta(0) <= now - snapshot.as_of <= timedelta(hours=12):
        return None
    if profile.as_of != snapshot.as_of or not snapshot.current or not profile.active:
        return None
    if len(fields) != 7 or not all(isinstance(v, str) for v in fields):
        return None
    if not re.fullmatch(r"(?:0?[1-9]|[12][0-9]|3[01])\.12\.2026", fields[6]):
        return None
    if Counter(snapshot.exported) != Counter(r.fields for r in snapshot.current):
        return None
    rows = [r for r in snapshot.current if r.fields == fields]
    if len(rows) != 1 or not all(r.active is True for r in snapshot.current):
        return None
    r = rows[0]
    if not r.permission_types or not r.permission_types <= {"user", "group"}:
        return None
    if r.audience_checked is not True:
        return None
    doc = _document(r.resume_url)
    name, contact = _norm(r.name), _norm(r.contact)
    if not doc or not name or not contact:
        return None
    if sum(_document(v.resume_url) == doc for v in snapshot.current) != 1:
        return None
    if sum(_norm(v.contact) == contact for v in snapshot.current) != 1:
        return None
    candidates = [a for a in snapshot.approved if a.document == doc
                  or a.stable_id == profile.stable_id or _norm(a.contact) == contact]
    if len(candidates) != 1:
        return None
    a = candidates[0]
    if (a.document != doc or not re.fullmatch(r"[a-zA-Z0-9_-]{1,128}", a.stable_id)
            or a.stable_id != profile.stable_id
            or _norm(a.name) != name or _norm(a.contact) != contact):
        return None
    if (_norm(profile.name) != name or _norm(profile.contact) != contact
            or _document(profile.resume) != doc):
        return None
    if not fields[1].strip() or _norm(fields[2]) != _norm(profile.grade):
        return None
    if not fields[3].strip() or _norm(fields[3]) != _norm(profile.location):
        return None
    # Never infer the unit, currency or tax basis from a number.
    amount = re.fullmatch(r"([0-9]+|[0-9]{1,3}(?: [0-9]{3})+) ?₽", _norm(fields[5]))
    if (not amount or not profile.rate_basis.startswith(("RUB/", "₽/"))
            or Decimal(amount.group(1).replace(" ", "")) != profile.rate):
        return None
    return replace(profile, resume=r.resume_url.split("?")[0])
