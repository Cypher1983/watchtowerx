import { useDateTime } from '@/composables/useDateTime.js';
import { useResourceLevels } from '@/composables/useResourceLevels.js';

// Worst first: down, then red, then amber, then OK.
const TONE_ORDER = { critical: 1, warn: 2, ok: 3 };
const SLA_WARN_MINUTES = 120;
const MS_PER_MINUTE = 60_000;

/**
 * How an Ops Board system is doing, shared by the wall and the incident queue.
 * Takes the systems and tickets as the board sends them.
 */
export function useSystemHealth() {
    const { formatRelative } = useDateTime();
    const { busiest } = useResourceLevels();

    // One line on how an up system is doing: a silent agent or a strained
    // resource first, else the latest response time, else the busiest resource.
    const healthLine = (system) => {
        if (system.metrics?.stale) return { text: `Last report ${formatRelative(system.metrics.reported_at)}`, tone: 'warn' };
        const resource = busiest(system.metrics);
        if (resource && resource.level !== 'ok') return { text: `${resource.label} ${resource.value}%`, tone: resource.level };
        if (system.response_ms !== null && system.response_ms !== undefined) return { text: `${system.response_ms} ms`, tone: 'muted' };
        if (resource) return { text: `${resource.label} ${resource.value}%`, tone: 'muted' };
        return null;
    };

    // The ticket WatchTowerX opened for this outage, as text.
    const outageTicketLabel = (system) => {
        const ticket = system.outage_ticket;
        if (!ticket) return null;
        if (ticket.reference_id) return ticket.reference_id;
        return ticket.status === 'failed' ? 'Ticket not opened' : 'Opening ticket…';
    };

    // The cron jobs that need attention, e.g. "backup failed · reports overdue";
    // null when every reported job is fine or none are reported.
    const cronLine = (system) => {
        const problems = system.cron?.problems ?? [];
        if (!problems.length) return null;
        return { text: problems.map((job) => `${job.name} ${job.problem}`).join(' · '), tone: 'warn' };
    };

    const tileTone = (system) => {
        if (system.is_online === false) return 'critical';
        const health = healthLine(system)?.tone;
        if (system.counts?.sla_breached || system.counts?.urgent || health === 'critical') return 'critical';
        if (system.counts?.sla_at_risk || health === 'warn' || cronLine(system)) return 'warn';
        return 'ok';
    };

    // A copy of the systems, worst first and by name within each tone.
    const worstFirst = (systems) => [...systems]
        .map((system) => ({ system, rank: system.is_online === false ? 0 : TONE_ORDER[tileTone(system)] }))
        .sort((a, b) => a.rank - b.rank || a.system.name.localeCompare(b.system.name))
        .map(({ system }) => system);

    // A ticket's SLA as text and tone; null without an SLA.
    const slaState = (ticket) => {
        if (ticket.sla_breached_at) return { text: 'Breached', tone: 'critical' };
        if (!ticket.sla_due_at) return null;
        const minutesLeft = (new Date(ticket.sla_due_at) - Date.now()) / MS_PER_MINUTE;
        if (minutesLeft <= 0) return { text: 'Overdue', tone: 'critical' };
        if (minutesLeft <= SLA_WARN_MINUTES) return { text: `Due ${formatRelative(ticket.sla_due_at)}`, tone: 'warn' };
        return { text: `Due ${formatRelative(ticket.sla_due_at)}`, tone: 'muted' };
    };

    return { healthLine, cronLine, outageTicketLabel, tileTone, worstFirst, slaState };
}
