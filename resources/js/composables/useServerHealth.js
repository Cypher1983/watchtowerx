import { useResourceLevels } from './useResourceLevels.js';

// Worst first: what to read first on the servers list.
const TONE_RANK = { critical: 0, warn: 1, ok: 2, nodata: 3, inactive: 4, deleted: 5 };

const STATUS_LABEL = {
    critical: 'Critical',
    warn: 'Warning',
    ok: 'Healthy',
    nodata: 'No data',
    inactive: 'Inactive',
    deleted: 'Deleted',
};

const plural = (count, one, many) => `${count} ${count === 1 ? one : many}`;

// How each resource reads once it is high.
const RESOURCE_WORDS = { cpu: (v) => `CPU at ${v}%`, ram: (v) => `RAM at ${v}%`, disk: (v) => `Disk ${v}% full` };

/**
 * A server's health from the servers list props: its tone, a status label,
 * and every problem in words, the most urgent first.
 *
 * The tone is critical (a site down, or a resource at 90%+), warn (silent
 * agent or beacons, a resource at 75%+, cron jobs that need attention), ok,
 * nodata (no BeaconX report yet), inactive or deleted.
 */
export function useServerHealth() {
    const { meters } = useResourceLevels();

    const healthOf = (server) => {
        if (server.deleted_at) return { tone: 'deleted', label: STATUS_LABEL.deleted, problems: [], silent: false };
        if (!server.is_active) return { tone: 'inactive', label: STATUS_LABEL.inactive, problems: [], silent: false };

        const problems = [];
        const metrics = server.latest_metrics;

        if (server.down_count) {
            problems.push({ text: `${plural(server.down_count, 'site', 'sites')} down`, tone: 'critical' });
        }
        if (metrics && !metrics.stale) {
            meters(metrics)
                .filter((m) => m.value !== null && m.level !== 'ok')
                .sort((a, b) => b.value - a.value)
                .forEach((m) => problems.push({ text: RESOURCE_WORDS[m.key](m.value), tone: m.level }));
        }
        if (metrics?.stale) {
            problems.push({ text: 'No recent report from its agent', tone: 'warn' });
        }
        if (server.beacon_silent_count) {
            problems.push({ text: `${plural(server.beacon_silent_count, 'beacon', 'beacons')} silent`, tone: 'warn' });
        }
        if (server.cron_problem_count) {
            problems.push({ text: `${plural(server.cron_problem_count, 'cron job needs', 'cron jobs need')} attention`, tone: 'warn' });
        }

        // Critical before warnings; the order above within each.
        problems.sort((a, b) => TONE_RANK[a.tone] - TONE_RANK[b.tone]);

        const tone = problems[0]?.tone ?? (metrics ? 'ok' : 'nodata');
        const silent = Boolean(metrics?.stale || server.beacon_silent_count);

        return { tone, label: STATUS_LABEL[tone], problems, silent };
    };

    // Worst tone first; then a server with sites down (an outage beats a full
    // disk), then the one with more problems, then by name.
    const compareWorstFirst = (a, b) => {
        const ha = healthOf(a);
        const hb = healthOf(b);
        const hasDown = (server, h) => (h.problems.length && server.down_count ? 1 : 0);

        return TONE_RANK[ha.tone] - TONE_RANK[hb.tone]
            || hasDown(b, hb) - hasDown(a, ha)
            || hb.problems.length - ha.problems.length
            || String(a.name).localeCompare(String(b.name));
    };

    return { healthOf, compareWorstFirst };
}

/** The health filters of the servers list, each a test on a server's health. */
export const HEALTH_FILTERS = [
    { key: 'all', label: 'All', test: () => true },
    { key: 'attention', label: 'Needs attention', test: (h) => h.tone === 'critical' || h.tone === 'warn' },
    { key: 'down', label: 'Sites down', test: (h, server) => Boolean(server.down_count) && !server.deleted_at && server.is_active },
    { key: 'silent', label: 'Silent', test: (h) => h.silent },
    { key: 'healthy', label: 'Healthy', test: (h) => h.tone === 'ok' },
];
