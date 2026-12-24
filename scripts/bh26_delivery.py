"""Local at-most-once handoff for BH26. No network client or scheduler.

Use one pre-provisioned private SQLite file shared by both discovery paths.
The caller supplies stable canonical keys across sources, never row numbers.
The existing sender must be the sole owner of both this gate and the route.
It must recheck the authoritative ledger, destination and membership before
sending, use plain text with previews off, and return a verified receipt only
for that destination. Never mark an uncertain send as new or automatically
release an outstanding reservation. No message content is stored here.
"""
from __future__ import annotations

import hashlib
import json
import os
from pathlib import Path
import sqlite3
from contextlib import closing
from dataclasses import dataclass
from enum import Enum
from typing import Callable

from .bh26_cards import Approval, Card, Destination, Finding, Match, render


class Outcome(Enum):
    BLOCKED = "blocked"
    HOLD = "manual_review"
    ALREADY_SENT = "already_sent"
    SENT = "sent"


@dataclass(frozen=True)
class Receipt:
    destination: Destination
    delivery_id: str
    confirmed: bool = False


def _id(card: Card, *, group=False) -> str:
    parts = list(card.key)
    if group:
        parts[2] = {Destination.N_OWNER: Destination.N_GROUP.value,
                    Destination.L_OWNER: Destination.L_GROUP.value}[card.destination]
    return hashlib.sha256(json.dumps(
        ["bh26-v1", *parts], separators=(",", ":")
    ).encode()).hexdigest()


def _connect(path: Path) -> sqlite3.Connection:
    if not path.is_absolute() or path.resolve(strict=True) != path:
        raise ValueError("private absolute path required")
    for entry in (path.parent, path):
        info = entry.stat()
        if info.st_uid != os.geteuid() or info.st_mode & 0o077:
            raise PermissionError("private storage required")
    if not path.is_file() or path.stat().st_nlink != 1:
        raise PermissionError("expected a single regular file")
    db = sqlite3.connect(path.as_uri() + "?mode=rw", uri=True, timeout=3)
    db.execute("PRAGMA trusted_schema=OFF")
    db.execute("PRAGMA synchronous=FULL")
    if db.execute("PRAGMA journal_mode").fetchone()[0] not in ("delete", "wal"):
        db.close()
        raise ValueError("durable journal required")
    return db


def provision(empty_file: Path) -> None:
    """Explicit one-time provisioning, never called by the send path."""
    if empty_file.stat().st_size:
        raise FileExistsError("ledger already initialized")
    with closing(_connect(empty_file)) as db, db:
        db.execute("""CREATE TABLE bh26_delivery(
            id TEXT PRIMARY KEY NOT NULL,
            state TEXT NOT NULL CHECK(state IN ('HOLD','SENT')),
            created_utc TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            confirmed_utc TEXT
        ) WITHOUT ROWID""")


def group_recorded(path: Path, approval: Approval, item: Match | Finding) -> bool:
    """Check an existing confirmation without creating a claim or sending."""
    from dataclasses import replace
    if approval.destination not in (Destination.N_GROUP, Destination.L_GROUP) or approval.ledger_state != "SENT":
        return False
    card = render(replace(approval, ledger_state="NEW"), item)
    if card is None:
        return False
    with closing(_connect(path)) as db:
        return bool(db.execute(
            "SELECT 1 FROM bh26_delivery WHERE id=? AND state='SENT' AND confirmed_utc IS NOT NULL",
            (_id(card),)
        ).fetchone())


def deliver_once(
    path: Path, item: Match | Finding, *,
    review: Callable[[], Approval],
    handoff: Callable[[Card, str], Receipt | None],
) -> Outcome:
    """Review twice around a durable claim. Never retry a handoff."""
    card = render(review(), item)
    if card is None:
        return Outcome.BLOCKED
    token = _id(card)
    with closing(_connect(path)) as db:
        with db:
            db.execute("BEGIN IMMEDIATE")
            existing = db.execute(
                "SELECT state FROM bh26_delivery WHERE id=?", (token,)
            ).fetchone()
            if existing:
                return Outcome.ALREADY_SENT if existing == ("SENT",) else Outcome.HOLD
            if card.destination in (Destination.N_OWNER, Destination.L_OWNER):
                # Same request, version and pair. A speculative owner notice
                # would claim there is a card when publication is still unclear.
                proof = db.execute(
                    "SELECT state,confirmed_utc FROM bh26_delivery WHERE id=?",
                    (_id(card, group=True),)
                ).fetchone()
                if not proof or proof[0] != "SENT" or not proof[1]:
                    return Outcome.BLOCKED
            db.execute("INSERT INTO bh26_delivery(id,state) VALUES(?,'HOLD')", (token,))
        # A crash from this point leaves HOLD on disk, including lost receipts.
        try:
            if render(review(), item) != card:
                return Outcome.HOLD
            receipt = handoff(card, token)
            if (not isinstance(receipt, Receipt) or receipt.confirmed is not True
                    or receipt.destination is not card.destination
                    or receipt.delivery_id != token):
                return Outcome.HOLD
            with db:
                changed = db.execute(
                    """UPDATE bh26_delivery SET state='SENT',confirmed_utc=CURRENT_TIMESTAMP
                       WHERE id=? AND state='HOLD'""", (token,)
                )
                if changed.rowcount != 1:
                    return Outcome.HOLD
        except Exception:
            # Do not log exception text, card, identifiers or destination data.
            return Outcome.HOLD
        return Outcome.SENT

