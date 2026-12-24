"""BH26. Pure local renderer for verified, new delivery records only.

No network or persistence. Use plain text, link previews disabled. The existing
sender must recheck the audience and atomically claim the destination-specific
delivery key before sending. An uncertain send must never be retried here.
"""
from dataclasses import dataclass, field
from enum import Enum
import re
import unicodedata
from urllib.parse import urlsplit


class Destination(Enum):
    N_GROUP = "N_GROUP"
    N_OWNER = "N_OWNER"
    L_GROUP = "L_GROUP"
    L_OWNER = "L_OWNER"


@dataclass(frozen=True, repr=False)
class Approval:
    sender: str
    destination: Destination
    request_key: str
    version_key: str
    ledger_state: str
    binding_verified: bool = False
    members_verified: bool = False
    two_cycles_each: bool = False
    local_handler_accepted: bool = False
    source_verified: bool = False
    roster_current: bool = False
    pair_verified: bool = False
    separate_formats_approved: bool = False
    resume_access_verified: bool = False


@dataclass(frozen=True, repr=False)
class Match:
    pair_key: str
    role: str
    grade: str
    source_url: str
    client_rate: str
    employee: str
    bench_rate: str
    fit: str
    location: str
    availability: str
    contact: str
    resume_url: str
    checks: str = ""


@dataclass(frozen=True, repr=False)
class Finding:
    company: str
    intermediary_count: int
    evidence: tuple[str, ...]
    confirmed: bool = False


@dataclass(frozen=True)
class Card:
    sender: str
    destination: Destination
    key: tuple[str, ...] = field(repr=False)
    text: str = field(repr=False)
    preview: bool = field(default=False, init=False)


def clean(value: str, limit: int = 250) -> str:
    if not isinstance(value, str) or not value.strip() or len(value) > limit:
        raise ValueError("missing or oversized field")
    if any(unicodedata.category(c) in {"Cc", "Cf", "Cs", "Zl", "Zp"} for c in value):
        raise ValueError("unsafe character")
    return value.strip()


def key(value: str) -> str:
    if not isinstance(value, str) or not re.fullmatch(r"[A-Za-z0-9_-]{1,128}", value):
        raise ValueError("invalid canonical key")
    return value


def link(value: str, resume: bool = False) -> str:
    value = clean(value, 512)
    url = urlsplit(value)
    if url.scheme != "https" or url.query or url.fragment:
        raise ValueError("invalid link")
    if resume:
        valid = (url.netloc, url.path.split("/")[:3]) in (
            ("drive.google.com", ["", "file", "d"]),
            ("docs.google.com", ["", "document", "d"]),
        ) and re.fullmatch(r"/(?:file|document)/d/[\w-]+(?:/view|/edit|/preview)?", url.path, re.ASCII)
    else:
        valid = url.netloc == "t.me" and re.fullmatch(
            r"/(?:c/[1-9]\d*|[A-Za-z][A-Za-z0-9_]{3,31})/(?:[1-9]\d*/)?[1-9]\d*", url.path, re.ASCII)
    if not valid:
        raise ValueError("unverified link type")
    return value


def render(a: Approval, item: Match | Finding) -> Card | None:
    if a.ledger_state != "NEW" or not all(x is True for x in (
        a.binding_verified, a.members_verified, a.two_cycles_each,
        a.local_handler_accepted, a.source_verified,
    )):
        return None
    dest = a.destination
    if not isinstance(dest, Destination):
        return None
    try:
        # Never include the discovery account in the deduplication key.
        identity = (key(a.request_key), key(a.version_key), dest.value)
        if isinstance(item, Finding):
            if a.sender != "N" or dest not in (Destination.N_GROUP, Destination.N_OWNER):
                return None
            if type(item.intermediary_count) is not int or item.intermediary_count < 2:
                return None
            if not isinstance(item.evidence, tuple) or not 1 <= len(item.evidence) <= 6:
                return None
            status = "Подтверждённый заказчик" if item.confirmed is True else "Вероятный заказчик"
            lines = ["Наташа · Конечный заказчик", f"{status} — {clean(item.company)}",
                     f"Посредников — {item.intermediary_count}", "Основания"]
            lines.extend("• " + clean(reason) for reason in item.evidence)
            if dest is Destination.N_OWNER:
                if a.separate_formats_approved is not True:
                    return None
                lines = [f"Наташа · {status}",
                         f"Посредников — {item.intermediary_count}. Подробности в рабочей группе Наташи."]
        elif isinstance(item, Match):
            if a.sender != "L" or dest not in (Destination.L_OWNER, Destination.L_GROUP):
                return None
            if not all(x is True for x in (a.roster_current, a.pair_verified, a.separate_formats_approved)):
                return None
            identity += (key(item.pair_key),)
            source = link(item.source_url)
            title = f"Лена · {clean(item.role, 80)} · {clean(item.grade, 35)}"
            rate = clean(item.client_rate, 65) if item.client_rate else "уточнить"
            lines = [title, f"Ставка заказчика — {rate}"]
            if dest is Destination.L_OWNER:
                lines.append("Есть совпадение с бенчем. Подробности в рабочей группе.")
            else:
                if a.resume_access_verified is not True:
                    return None
                lines += [f"Специалист — {clean(item.employee)}",
                          f"Наша ставка — {clean(item.bench_rate, 65)}",
                          f"Локация — {clean(item.location)}",
                          f"Доступность — {clean(item.availability)}",
                          f"Совпадение — {clean(item.fit, 450)}",
                          f"Рабочий контакт — {clean(item.contact, 100)}",
                          f"Резюме — {link(item.resume_url, resume=True)}"]
                if item.checks:
                    lines.append("Уточнить — " + clean(item.checks))
                lines.append("Исходный запрос — " + source)
        else:
            return None
        text = "\n".join(lines)
        if len(text.encode("utf-16-le")) > 8192:
            return None
        return Card(a.sender, dest, identity, text)
    except ValueError:
        return None

