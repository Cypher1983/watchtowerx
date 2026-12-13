const MS_PER_MINUTE = 60 * 1000;
const MINUTES_PER_HOUR = 60;
const HOURS_PER_DAY = 24;

/**
 * How old something is, short enough for a tile: "12 min", "5 h", "3 d".
 * Null without a date; "just now" under a minute (and for a clock running behind).
 */
export function shortAge(iso, now = Date.now()) {
    if (!iso) return null;
    const minutes = Math.floor((now - new Date(iso).getTime()) / MS_PER_MINUTE);
    if (Number.isNaN(minutes)) return null;
    if (minutes < 1) return 'just now';
    if (minutes < MINUTES_PER_HOUR) return `${minutes} min`;
    const hours = Math.floor(minutes / MINUTES_PER_HOUR);
    if (hours < HOURS_PER_DAY) return `${hours} h`;

    return `${Math.floor(hours / HOURS_PER_DAY)} d`;
}
