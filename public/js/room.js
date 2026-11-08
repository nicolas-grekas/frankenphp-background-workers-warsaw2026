// The room on the slides: the snapshots of the room worker, pushed by the
// Mercure hub, rendered into the elements marked with data-room.
import { h, number, sparkline } from './live.js';

let latest = null;
let offset = 0; // the clock of the server minus this one, in seconds
const serverNow = () => Date.now() / 1000 + offset;

function clock(room) {
    if ('race' === room.phase && serverNow() < room.startsAt) return String(Math.ceil(room.startsAt - serverNow()));
    if ('race' === room.phase && serverNow() < room.endsAt) {
        const left = Math.ceil(room.endsAt - serverNow());

        return `${Math.floor(left / 60)}:${String(left % 60).padStart(2, '0')}`;
    }

    return 'lobby' === room.phase ? 'Ready?' : 'Done!';
}

function winner(room) {
    const ranking = [...room.teams].sort((a, b) => b.score - a.score);
    if (!ranking.length || !ranking[0].score) return '';

    return ranking.length > 1 && ranking[0].score === ranking[1].score ? "It's a tie." : `${ranking[0].name} wins.`;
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
    winner: (element, room) => (element.textContent = winner(room)),
    voters: (element, room) => (element.textContent = number.format(room.poll.voters)),
    votersLine: (element, room) => (element.textContent = room.poll.voters ? `${number.format(room.poll.voters)} of you answered.` : ''),
    answer: (element, room) => (element.textContent = room.poll.voters ? `${Math.round((100 * room.poll.answers[+element.dataset.option]) / room.poll.voters)}%` : ''),
    restarts: (element, room) => (element.textContent = room.restarts ? `Scores kept through ${room.restarts} ${1 === room.restarts ? 'deploy' : 'deploys'}.` : ''),
    teams(element, room) {
        const best = Math.max(1, ...room.teams.map((team) => team.score));
        element.replaceChildren(...room.teams.map((team) => h('li', { style: `--team: ${team.color}; --w: ${(100 * team.score) / best}%` },
            h('span', { class: 'name' }, team.name),
            h('span', { class: 'track' }, h('span', { class: 'bar' })),
            h('span', { class: 'score' }, number.format(team.score)),
        )));
    },
};

export function renderRoom(root, room) {
    offset = room.now - Date.now() / 1000;
    latest = room;
    for (const element of root.querySelectorAll('[data-room]')) {
        renderers[element.dataset.room.replace(/-(\w)/g, (_, c) => c.toUpperCase())]?.(element, room);
    }
}

// the clocks tick between two snapshots
setInterval(() => {
    if (!latest) return;
    for (const element of document.querySelectorAll('[data-room="clock"]')) element.textContent = clock(latest);
}, 250);
