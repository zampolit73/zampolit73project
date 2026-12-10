import assert from 'node:assert/strict';
import { newYearCountdown } from '../../resources/js/lib/newYearCountdown.js';

const check = (iso, expected) => {
    const result = newYearCountdown(new Date(iso));
    assert.deepEqual(result, expected, iso + ' (device TZ ' + process.env.TZ + ')');
};
for (const tz of ['UTC', 'Europe/Moscow', 'Europe/Berlin', 'America/New_York', 'Pacific/Auckland']) {
    process.env.TZ = tz;
    const target = Date.parse('2026-12-31T20:00:00Z');
    check('2026-12-30T18:57:56Z', {year:2027,target,days:1,hours:'01',minutes:'02',seconds:'04'});
    check('2026-12-31T19:59:59Z', {year:2027,target,days:0,hours:'00',minutes:'00',seconds:'01'});
    check('2026-12-31T19:59:59.999Z', {year:2027,target,days:0,hours:'00',minutes:'00',seconds:'01'});
    check('2026-12-31T20:00:00Z', {year:2028,target:Date.parse('2027-12-31T20:00:00Z'),days:365,hours:'00',minutes:'00',seconds:'00'});
    check('2027-12-31T20:00:00Z', {year:2029,target:Date.parse('2028-12-31T20:00:00Z'),days:366,hours:'00',minutes:'00',seconds:'00'});
}
console.log('PASS New Year countdown: five device zones, local midnight, subsecond boundary and leap-year rollover');
