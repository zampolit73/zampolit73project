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
    # Issued by the reviewed corporate identity register only, never by Roster.
    in_approved_dec23_pool: bool = False
    exceptions_checked: bool = False
    specific_minimum: Decimal | None = None
    specific_basis: str = ""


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
    # The editor may append a local navigation target. Only the default
    # document tab is equivalent to the canonical document URL.
    if url.startswith("https://docs.google.com/document/d/"):
        url = re.sub(r"(?<=/edit)\?tab=t\.0(?:#heading=h\.[a-z0-9]{1,48})?\Z", "", url)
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
    # A verified individual agreement takes precedence. Never infer a rate
    # from the row position, the number of profiles, or a missing value.
    if a.exceptions_checked is not True:
        return None
    if a.specific_minimum is not None:
        minimum = a.specific_minimum
        if not a.specific_basis or a.specific_basis != profile.rate_basis:
            return None
    else:
        if a.specific_basis or a.in_approved_dec23_pool is not True:
            return None
        if profile.rate_basis not in ("RUB/h", "₽/ч"):
            return None
        raw = " ".join(unicodedata.normalize("NFKC", fields[5]).split())
        amount = re.fullmatch(r"([0-9]+|[0-9]{1,3}(?: [0-9]{3})+)([.,][0-9]{1,2})? ?(?:₽)?", raw)
        if not amount:
            return None
        minimum = Decimal(amount.group(1).replace(" ", "") + (amount.group(2) or "").replace(",", "."))
    if (not isinstance(minimum, Decimal) or not minimum.is_finite() or minimum <= 0
            or not profile.rate.is_finite() or minimum != profile.rate):
        return None
    return replace(profile, resume=r.resume_url.split("?")[0])

