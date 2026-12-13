// How soon a TLS certificate or domain registration expires, for badges.
// Mirrors ExpiryCheckService: warnings start 30 days out, critical from 7.
export const EXPIRY_WARNING_DAYS = 30;
export const EXPIRY_CRITICAL_DAYS = 7;

const DAY_MS = 24 * 60 * 60 * 1000;

export function daysUntil(dateString, now = new Date()) {
    if (!dateString) return null;
    const time = new Date(dateString).getTime();
    if (Number.isNaN(time)) return null;
    return Math.floor((time - now.getTime()) / DAY_MS);
}

// { days, tone: 'ok' | 'warning' | 'critical', text } or null without a date.
export function expiryState(dateString, now = new Date()) {
    const days = daysUntil(dateString, now);
    if (days === null) return null;

    const tone = days <= EXPIRY_CRITICAL_DAYS ? 'critical' : days <= EXPIRY_WARNING_DAYS ? 'warning' : 'ok';
    const text = days < 0 ? 'expired' : days === 0 ? 'today' : days === 1 ? '1 day' : `${days} days`;

    return { days, tone, text };
}

export const expiryToneClass = {
    ok: 'text-green-400 bg-green-400/10 border-green-400/20',
    warning: 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20',
    critical: 'text-red-400 bg-red-400/10 border-red-400/20',
};
