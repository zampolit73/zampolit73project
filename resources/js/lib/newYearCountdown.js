const zone = 'Europe/Ulyanovsk';
const localClock = new Intl.DateTimeFormat('en-GB', {
    timeZone: zone,
    year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
});

function localParts(date) {
    return Object.fromEntries(localClock.formatToParts(date)
        .filter(part => part.type !== 'literal')
        .map(part => [part.type, Number(part.value)]));
}

function midnightInUlyanovsk(year) {
    const wall = Date.UTC(year, 0, 1, 0, 0, 0);
    let instant = wall;
    // Translate a civil midnight into a UTC instant using the IANA zone rules.
    // No parsing of localized dates or dependence on the browser's own zone.
    for (let i = 0; i < 3; i++) {
        const p = localParts(new Date(instant));
        const localAsUtc = Date.UTC(p.year, p.month - 1, p.day, p.hour, p.minute, p.second);
        const adjustment = wall - localAsUtc;
        if (!adjustment) break;
        instant += adjustment;
    }
    return instant;
}

export function newYearCountdown(now = new Date()) {
    const year = localParts(now).year + 1;
    const target = midnightInUlyanovsk(year);
    let remaining = Math.max(0, Math.ceil((target - now.getTime()) / 1000));
    const days = Math.floor(remaining / 86400);
    remaining %= 86400;
    const hours = Math.floor(remaining / 3600);
    remaining %= 3600;
    const minutes = Math.floor(remaining / 60);
    const seconds = remaining % 60;
    const pad = value => String(value).padStart(2, '0');
    return { year, target, days, hours: pad(hours), minutes: pad(minutes), seconds: pad(seconds) };
}
