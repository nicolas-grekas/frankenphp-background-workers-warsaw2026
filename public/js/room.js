// The room on the slides: the snapshots of the room worker, pushed by the
// Mercure hub, rendered into the elements marked with data-room.
import { number, sparkline } from './live.js';
import { clock as wikiClock, recordLine, resultLine, words } from './wiki-time.js';

let latest = null;
let receivedAt = 0;
let offset = 0; // the clock of the server minus this one, in seconds
let shown = { race: null, seconds: 0 };
const serverNow = () => Date.now() / 1000 + offset;
const racing = (room) => 'race' === room.phase && serverNow() >= room.startsAt && serverNow() < room.endsAt;

function clock(room) {
    if ('race' === room.phase && serverNow() < room.startsAt) return String(Math.ceil(room.startsAt - serverNow()));
    if (racing(room)) {
        const left = Math.ceil(room.endsAt - serverNow());

        return `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
    }

    return ['race', 'over'].includes(room.phase) ? 'Done!' : 'Ready?';
}

// the Wikipedia time of the room: between two snapshots it runs at the pace of
// the last second, and it never goes back during a race
function wikiSeconds(room) {
    if (!racing(room)) return room.wikiSeconds;
    if (shown.race !== room.startsAt) shown = { race: room.startsAt, seconds: 0 };
    const ahead = (Math.min(0.25, Date.now() / 1000 - receivedAt) * room.rate) / room.wikiRate;

    return (shown.seconds = Math.max(shown.seconds, room.wikiSeconds + ahead));
}

// sums the quarters of a second into seconds, for the last minute
function perSecond(buckets) {
    const seconds = [];
    for (let i = buckets.length % 4; i < buckets.length; i += 4) seconds.push(buckets[i] + buckets[i + 1] + buckets[i + 2] + buckets[i + 3]);

    return seconds.length > 1 ? seconds : [0, 0];
}

const renderers = {
    clock: (element, room) => (element.textContent = clock(room)),
    phones: (element, room) => (element.textContent = number.format(room.phones)),
    rate: (element, room) => (element.textContent = number.format(room.rate)),
    timeline: (element, room) => sparkline(element, perSecond(room.timeline)),
    taps: (element, room) => (element.textContent = number.format(room.taps)),
    run: (element, room) => (element.textContent = room.run),
    peakRate: (element, room) => (element.textContent = number.format(room.peaks.rate)),
    peakTasks: (element, room) => (element.textContent = number.format(room.peaks.tasks)),
    peakPhones: (element, room) => (element.textContent = number.format(room.peaks.phones)),
    wikiTime: (element, room) => (element.textContent = wikiClock(wikiSeconds(room))),
    wikiWords: (element, room) => (element.textContent = words(room.wikiSeconds)),
    raceSeconds: (element, room) => (element.textContent = Math.round(room.endsAt - room.startsAt) || 60),
    // how many Wikipedias the room taps like: live during a race, its peak after
    times(element, room) {
        const times = Math.round((racing(room) ? room.rate : room.peaks.rate) / room.wikiRate);
        element.textContent = `${number.format(times)}×`;
        element.closest('.times')?.classList.toggle('off', !times);
    },
    // the way to an hour of Wikipedia, and to the record
    wikiProgress(element, room) {
        const seconds = wikiSeconds(room);
        const scale = 1.08 * Math.max(room.target, room.record?.seconds ?? 0, seconds);
        element.style.setProperty('--w', `${(100 * seconds) / scale}%`);
        element.style.setProperty('--target', `${(100 * room.target) / scale}%`);
        element.style.setProperty('--record', `${(100 * (room.record?.seconds ?? 0)) / scale}%`);
        element.classList.toggle('reached', seconds >= room.target);
        element.classList.toggle('has-record', !!room.record);
    },
    recordLine: (element, room) => (element.textContent = recordLine(room)),
    resultLine: (element, room) => (element.textContent = resultLine(room)),
    // shown once the room has played at the opening, with what its best race counted
    opening: (element, room) => (element.hidden = !room.record),
    recordTaps: (element, room) => (element.textContent = number.format(room.record?.taps ?? 0)),
    recordPhones: (element, room) => (element.textContent = number.format(room.record?.phones ?? 0)),
};

export function renderRoom(root, room) {
    offset = room.now - Date.now() / 1000;
    receivedAt = Date.now() / 1000;
    latest = room;
    for (const element of root.querySelectorAll('[data-room]')) {
        renderers[element.dataset.room.replace(/-(\w)/g, (_, c) => c.toUpperCase())]?.(element, room);
    }
}

// the clocks tick between two snapshots
setInterval(() => {
    if (!latest) return;
    for (const element of document.querySelectorAll('[data-room="clock"], [data-room="wiki-time"], [data-room="wiki-progress"]')) {
        renderers[element.dataset.room.replace(/-(\w)/g, (_, c) => c.toUpperCase())](element, latest);
    }
}, 100);
