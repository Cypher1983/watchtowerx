import { usePage } from '@inertiajs/vue3';

/**
 * Dates and times shown the same way on every page, always in the app timezone
 * (shared as `appTimezone`), whatever the viewer's browser is set to:
 *
 *   formatDateTime → 21 Nov 2026 14:05      (matches the server's 'd M Y H:i')
 *   formatDate     → 21 Nov 2026
 *   formatTime     → 14:05
 *   formatRelative → 5 minutes ago
 *
 * Accepts Date objects, epoch milliseconds, ISO strings with a zone (what Laravel
 * serialises models to) and zone-less 'YYYY-MM-DD HH:mm[:ss]' strings, which are
 * read as app-timezone wall-clock time.
 */

const formatters = new Map();

function formatter(timeZone, options) {
    const key = timeZone + JSON.stringify(options);

    if (!formatters.has(key)) {
        formatters.set(key, new Intl.DateTimeFormat('en-GB', { timeZone, hourCycle: 'h23', ...options }));
    }

    return formatters.get(key);
}

function partsOf(date, timeZone, options) {
    return Object.fromEntries(
        formatter(timeZone, options).formatToParts(date).map(({ type, value }) => [type, value]),
    );
}

/** Milliseconds the zone is ahead of UTC at the given instant. */
function zoneOffset(date, timeZone) {
    const p = partsOf(date, timeZone, {
        year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit',
    });
    const asUtc = Date.UTC(p.year, p.month - 1, p.day, p.hour % 24, p.minute, p.second);

    return asUtc - (date.getTime() - date.getMilliseconds());
}

const NAIVE = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?$/;

export function parseDate(value, timeZone = 'UTC') {
    if (value === null || value === undefined || value === '') return null;
    if (value instanceof Date) return Number.isNaN(value.getTime()) ? null : value;
    if (typeof value === 'number') return new Date(value);

    const naive = NAIVE.exec(String(value).trim());
    if (naive) {
        const [, y, mo, d, h = 0, mi = 0, s = 0] = naive;
        const wallClockAsUtc = Date.UTC(y, mo - 1, d, h, mi, s);
        // Shift by the zone's offset at that moment (re-checked once for DST edges).
        let instant = wallClockAsUtc - zoneOffset(new Date(wallClockAsUtc), timeZone);
        instant = wallClockAsUtc - zoneOffset(new Date(instant), timeZone);

        return new Date(instant);
    }

    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? null : date;
}

export function useDateTime() {
    const page = usePage();
    const timeZone = () => page.props.appTimezone || 'UTC';

    const formatDate = (value, fallback = '—') => {
        const date = parseDate(value, timeZone());
        if (!date) return fallback;

        const p = partsOf(date, timeZone(), { day: '2-digit', month: 'short', year: 'numeric' });

        return `${p.day} ${p.month} ${p.year}`;
    };

    const formatTime = (value, { seconds = false } = {}, fallback = '—') => {
        const date = parseDate(value, timeZone());
        if (!date) return fallback;

        const p = partsOf(date, timeZone(), {
            hour: '2-digit', minute: '2-digit', ...(seconds ? { second: '2-digit' } : {}),
        });

        return seconds ? `${p.hour}:${p.minute}:${p.second}` : `${p.hour}:${p.minute}`;
    };

    const formatDateTime = (value, { seconds = false } = {}, fallback = '—') => {
        const date = parseDate(value, timeZone());
        if (!date) return fallback;

        return `${formatDate(date)} ${formatTime(date, { seconds })}`;
    };

    const relative = new Intl.RelativeTimeFormat('en', { numeric: 'auto' });
    const UNITS = [
        ['year', 31536000], ['month', 2592000], ['week', 604800],
        ['day', 86400], ['hour', 3600], ['minute', 60], ['second', 1],
    ];

    const formatRelative = (value, fallback = '—') => {
        const date = parseDate(value, timeZone());
        if (!date) return fallback;

        const seconds = Math.round((date.getTime() - Date.now()) / 1000);
        const [unit, size] = UNITS.find(([, s]) => Math.abs(seconds) >= s) || ['second', 1];

        return relative.format(Math.round(seconds / size), unit);
    };

    // datetime-local inputs hold wall-clock time without a zone: fill them in the app
    // timezone and turn what the user picks back into an exact instant.
    const toInputValue = (value) => {
        const date = parseDate(value, timeZone());
        if (!date) return '';

        const p = partsOf(date, timeZone(), {
            year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
        });

        return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
    };

    const fromInputValue = (local) => parseDate(local, timeZone())?.toISOString() ?? null;

    return {
        formatDate,
        formatTime,
        formatDateTime,
        formatRelative,
        toInputValue,
        fromInputValue,
        parseDate: (value) => parseDate(value, timeZone()),
        timeZone,
    };
}
