// How a package advisory's severity shows: a label, a tone for the dashboard's
// status badges, and Tailwind classes for pages styled with utilities.
const SEVERITY_BADGES = {
    critical: { label: 'Critical', tone: 'error', classes: 'bg-red-500/15 text-red-300' },
    high: { label: 'High', tone: 'error', classes: 'bg-red-500/15 text-red-300' },
    medium: { label: 'Medium', tone: 'warning', classes: 'bg-amber-500/15 text-amber-300' },
    low: { label: 'Low', tone: 'info', classes: 'bg-sky-500/15 text-sky-300' },
};

const UNRATED = { label: 'Unrated', tone: 'muted', classes: 'bg-(--surface-strong) text-muted' };

export const severityBadge = (severity) => SEVERITY_BADGES[severity] ?? UNRATED;
