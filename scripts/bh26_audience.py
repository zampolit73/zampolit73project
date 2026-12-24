"""Local comparison only. No discovery or membership grants from the sheet.

Caller checks the file ACL and rejects formulas before passing raw string rows.
An incomplete baseline must never serve as an independent approval.
"""
from dataclasses import dataclass
from datetime import datetime, timezone
import re


@dataclass(frozen=True, repr=False)
class Audience:
    group: int
    owner: int
    members: frozenset[int]


def baseline(rows, role, *, work_group=None):
    if role not in ('N', 'L') or not rows or rows[0] != [
            'role','kind','peer_id','basis','as_of_utc']:
        raise ValueError('invalid schema')
    found = {k: set() for k in ('GROUP','OWNER','MEMBER','GROUP_WEB')}
    for row in rows[1:]:
        if len(row) != 5 or any(type(x) is not str for x in row):
            raise ValueError('invalid row')
        who, kind, raw, basis, stamp = row
        if who not in ('N','L') or kind not in found or basis != 'CONFIG':
            raise ValueError('unexpected data')
        if not re.fullmatch(r'-?[1-9][0-9]{0,18}', raw):
            raise ValueError('invalid peer')
        value = int(raw)
        if abs(value) >= 2**63 or (value < 0) != (kind in ('GROUP','GROUP_WEB')):
            raise ValueError('unexpected peer type')
        if not re.fullmatch(r'[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.[0-9]{1,6})?Z',stamp):
            raise ValueError('invalid date')
        try:
            when = datetime.fromisoformat(stamp[:-1]+'+00:00')
        except ValueError:
            raise ValueError('invalid date') from None
        if when > datetime.now(timezone.utc):
            raise ValueError('future date')
        if role != who:
            continue
        if value in found[kind]:
            raise ValueError('duplicate')
        found[kind].add(value)
    if found['GROUP_WEB']:
        # 'work_group' comes only from the independently authenticated
        # account's unique, approved basic Chat (never from the sheet).
        if (found['GROUP'] or type(work_group) is not int
                or not -10**12 < work_group < 0 or found['GROUP_WEB'] != {work_group}):
            raise ValueError('unverified web reference')
        found['GROUP'].add(work_group)
    if len(found['GROUP']) != 1 or len(found['OWNER']) != 1 or not found['MEMBER']:
        raise ValueError('incomplete baseline')
    return Audience(found['GROUP'].pop(), found['OWNER'].pop(), frozenset(found['MEMBER']))


@dataclass(frozen=True, repr=False)
class Live:
    group: int
    members: tuple[int, ...]
    reported: int
    complete: bool
    private: bool
    can_post_as_self: bool

    def matches(self, approved, pins, role):
        if role not in ('N', 'L'):
            return False
        sender, group = (pins.n, pins.n_group) if role == 'N' else (pins.l, pins.l_group)
        return (self.complete is True and self.private is True
                and self.can_post_as_self is True
                and type(self.group) is int and self.group == group == approved.group
                and pins.owner == approved.owner
                and type(self.reported) is int and type(self.members) is tuple
                and self.reported == len(self.members) == len(approved.members)
                and all(type(v) is int and v > 0 for v in self.members)
                and sender in approved.members
                and frozenset(self.members) == approved.members)
