// Wikipedia time: the taps of the room at the pace of Wikipedia when the race
// started, as a clock and in words, for the phones and the deck.
const pad = (value) => String(value).padStart(2, '0');

export function clock(seconds) {
    const s = Math.floor(seconds);

    return `${Math.floor(s / 3600)}:${pad(Math.floor(s / 60) % 60)}:${pad(s % 60)}`;
}

export function words(seconds) {
    const s = Math.floor(seconds);
    if (s >= 3600) return `${Math.floor(s / 3600)} h ${pad(Math.floor(s / 60) % 60)} min`;
    if (s >= 60) return `${Math.floor(s / 60)} min ${pad(s % 60)} s`;

    return `${s} s`;
}

// when the record was set, in the time zone of the screen
function when(timestamp) {
    return new Date(timestamp * 1000).toLocaleString('en-GB', { weekday: 'long', hour: '2-digit', minute: '2-digit' });
}

// what to beat, before and during a race
export function recordLine(room) {
    return room.record ? `Record to beat: ${words(room.record.seconds)}, set ${when(room.record.at)}` : '';
}

// what the last race did to the record
export function resultLine(room) {
    if (!room.record) return '';
    if (room.newRecord) return room.record.beat ? `A new record, up from ${words(room.record.beat)}.` : '';

    return `The record stays at ${words(room.record.seconds)}, set ${when(room.record.at)}.`;
}
