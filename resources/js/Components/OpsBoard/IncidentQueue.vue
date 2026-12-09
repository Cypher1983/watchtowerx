<script setup>
import { computed } from 'vue';
import SignalBadges from '@/Components/SignalBadges.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { useDownDuration } from '@/composables/useDownDuration.js';
import { useOutageAcknowledge } from '@/composables/useOutageAcknowledge.js';
import { useRunSiteCheck } from '@/composables/useRunSiteCheck.js';
import { useSystemHealth } from '@/composables/useSystemHealth.js';

// One row per system that needs someone: down, straining, gone quiet, or with
// urgent or SLA-threatened tickets. Worst first, as on the wall.
const props = defineProps({
    systems: { type: Array, required: true },
});

// The system's Resolv application, to list its tickets on the Tickets tab.
const emit = defineEmits(['show-tickets']);

const { formatDateTime } = useDateTime();
const { downFor } = useDownDuration();
const { healthLine, cronLine, outageTicketLabel, tileTone, worstFirst, slaState } = useSystemHealth();

const { canAcknowledge, acknowledging, acknowledge } = useOutageAcknowledge();
const { canRunChecks, checking, runCheck } = useRunSiteCheck();

// Worst first, with each outage that joined another's ticket (same server)
// right under that system's row.
const incidents = computed(() => {
    const rows = worstFirst(props.systems).filter((system) => tileTone(system) !== 'ok');
    const shown = new Set(rows.map((system) => system.id));
    const joined = (system) => system.grouped_with && shown.has(system.grouped_with.id);
    return rows
        .filter((system) => !joined(system))
        .flatMap((system) => [system, ...rows.filter((other) => joined(other) && other.grouped_with.id === system.id)]);
});
const groupSize = (system) => props.systems.filter((other) => other.grouped_with?.id === system.id && other.is_online === false).length;

const isDown = (system) => system.is_online === false;

// Why an up system is in the queue: its health first, then its cron jobs, else its tickets.
const upState = (system) => {
    const health = healthLine(system);
    if (health && health.tone !== 'muted') return health;
    const cron = cronLine(system);
    if (cron) return { text: `Cron: ${cron.text}`, tone: cron.tone };
    const counts = system.counts ?? {};
    const parts = [
        counts.urgent ? `${counts.urgent} urgent` : null,
        counts.sla_breached ? `${counts.sla_breached} breached` : null,
        counts.sla_at_risk ? `${counts.sla_at_risk} at risk` : null,
    ].filter(Boolean);
    return { text: `Up · ${parts.join(', ')} ${parts.length ? 'tickets' : ''}`.trim(), tone: counts.urgent || counts.sla_breached ? 'critical' : 'warn' };
};

// "for 14 min" reads oddly under a "Down for" heading.
const downDuration = (system) => (system.down_since ? downFor(system.down_since).replace(/^for /, '') : '—');

// Who a down system affects: its customers and their contacts, the first few named.
const CUSTOMERS_SHOWN = 3;
const affected = (system) => {
    const customers = isDown(system) ? (system.customers ?? []) : [];
    return { shown: customers.slice(0, CUSTOMERS_SHOWN), more: Math.max(0, customers.length - CUSTOMERS_SHOWN) };
};
const contactLine = (customer) => customer.contacts.map((contact) => (contact.role ? `${contact.name} (${contact.role})` : contact.name)).join(', ');

// Tickets customers raised on a down system's application since it went down.
const reportsOf = (system) => (isDown(system) ? (system.outage_reports ?? []) : []);

const ticketOf = (system) => (isDown(system) ? system.outage_ticket : null);

// "I'm on it" while down and nobody has said so yet.
const showAcknowledge = (system) => canAcknowledge.value && isDown(system) && !system.acknowledged_by;
const showRunCheck = (system) => canRunChecks.value && system.http_checkable;
</script>

<template>
    <div class="queue-wrap">
        <table v-if="incidents.length" class="queue">
            <caption class="sr-only">Systems that need attention</caption>
            <thead>
                <tr>
                    <th scope="col">System</th>
                    <th scope="col">State</th>
                    <th scope="col">Down for</th>
                    <th scope="col">Ticket</th>
                    <th scope="col">Assignee</th>
                    <th scope="col">SLA</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="system in incidents" :key="system.id" :class="{ 'queue__row--joined': system.grouped_with }">
                    <td>
                        <span class="queue__sev" :class="`queue__sev--${tileTone(system)}`" aria-hidden="true" />
                        <span class="queue__name">{{ system.name }}</span>
                        <span class="queue__app">{{ system.application }}</span>
                        <span v-if="system.grouped_with" class="queue__group">Same server as {{ system.grouped_with.name }}: one ticket</span>
                        <span v-else-if="groupSize(system)" class="queue__group">+{{ groupSize(system) }} on the same server</span>
                        <ul v-if="affected(system).shown.length" class="queue__customers" :aria-label="`Customers affected by ${system.name}`">
                            <li v-for="customer in affected(system).shown" :key="customer.name">
                                <span class="queue__customer">{{ customer.name }}</span>
                                <span v-if="customer.contacts.length" class="queue__contacts"> · {{ contactLine(customer) }}</span>
                            </li>
                            <li v-if="affected(system).more" class="queue__contacts">and {{ affected(system).more }} more</li>
                        </ul>
                    </td>
                    <td>
                        <template v-if="isDown(system)">
                            <span class="queue__state text-critical">
                                Down
                                <SignalBadges :down-sources="system.down_sources ?? []" />
                            </span>
                            <span v-if="system.acknowledged_by" class="queue__note">Acknowledged by {{ system.acknowledged_by }}</span>
                        </template>
                        <span v-else class="queue__state" :class="`text-${upState(system).tone}`">{{ upState(system).text }}</span>
                    </td>
                    <td class="queue__mono" :title="system.down_since ? `Down since ${formatDateTime(system.down_since)}` : null">
                        {{ isDown(system) ? downDuration(system) : '—' }}
                    </td>
                    <td>
                        <a
                            v-if="ticketOf(system)?.url"
                            :href="ticketOf(system).url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="queue__ticket queue__ticket--link"
                        >{{ outageTicketLabel(system) }}<span class="sr-only"> (opens in Resolv)</span></a>
                        <span v-else-if="ticketOf(system)" class="queue__ticket" :class="`queue__ticket--${ticketOf(system).status}`">{{ outageTicketLabel(system) }}</span>
                        <span v-else-if="!isDown(system) && system.counts" class="text-secondary">{{ system.counts.open + system.counts.pending }} open</span>
                        <span v-else-if="!reportsOf(system).length" class="text-muted">—</span>
                        <div v-if="reportsOf(system).length" class="queue__reports">
                            <span class="queue__reports-label">{{ reportsOf(system).length }} raised since it went down</span>
                            <ul :aria-label="`Tickets raised since ${system.name} went down`">
                                <li v-for="report in reportsOf(system)" :key="report.reference_id">
                                    <a
                                        v-if="report.url"
                                        :href="report.url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="queue__ticket queue__ticket--link"
                                        :title="report.subject"
                                    >{{ report.reference_id }}<span class="sr-only"> (opens in Resolv)</span></a>
                                    <span v-else class="queue__ticket" :title="report.subject">{{ report.reference_id }}</span>
                                </li>
                            </ul>
                        </div>
                    </td>
                    <td>
                        <template v-if="ticketOf(system)?.reference_id">
                            <span v-if="ticketOf(system).assignee">{{ ticketOf(system).assignee }}</span>
                            <span v-else class="text-muted">Unassigned</span>
                        </template>
                        <span v-else class="text-muted">—</span>
                    </td>
                    <td>
                        <span v-if="ticketOf(system) && slaState(ticketOf(system))" :class="`text-${slaState(ticketOf(system)).tone}`">{{ slaState(ticketOf(system)).text }}</span>
                        <span v-else class="text-muted">—</span>
                    </td>
                    <td class="queue__actions">
                        <button
                            v-if="showAcknowledge(system)"
                            type="button"
                            class="queue__btn"
                            :disabled="acknowledging.has(system.id)"
                            @click="acknowledge(system)"
                        >{{ acknowledging.has(system.id) ? 'Acknowledging…' : 'Acknowledge' }}<span class="sr-only"> the outage on {{ system.name }}</span></button>
                        <button
                            v-if="showRunCheck(system)"
                            type="button"
                            class="queue__btn"
                            :disabled="checking.has(system.id)"
                            @click="runCheck(system)"
                        >{{ checking.has(system.id) ? 'Checking…' : 'Run check now' }}<span class="sr-only"> on {{ system.name }}</span></button>
                        <button
                            v-if="system.counts"
                            type="button"
                            class="queue__btn"
                            @click="emit('show-tickets', system.application)"
                        >View tickets<span class="sr-only"> for {{ system.name }}</span></button>
                    </td>
                </tr>
            </tbody>
        </table>
        <p v-else class="queue__empty">Nothing is down or at risk.</p>
    </div>
</template>

<style scoped>
.queue-wrap {
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    overflow-x: auto;
}

.queue {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.queue th {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--border-primary);
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 500;
    text-align: left;
    white-space: nowrap;
}

.queue td {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--border-secondary);
    color: var(--text-primary);
    vertical-align: top;
}

.queue tbody tr:last-child td { border-bottom: 0; }

.queue__sev {
    display: inline-block;
    width: 0.625rem;
    height: 0.625rem;
    margin-right: 0.5rem;
    border-radius: 2px;
}

.queue__sev--critical { background: var(--status-error); }
.queue__sev--warn { background: var(--status-warning); }

.queue__name { font-weight: 600; }

.queue__app {
    display: block;
    margin-top: 0.125rem;
    margin-left: 1.125rem;
    color: var(--text-muted);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.75rem;
}

.queue__group {
    display: block;
    margin: 0.25rem 0 0 1.125rem;
    color: var(--status-warning);
    font-size: 0.75rem;
    font-weight: 600;
}
.queue__row--joined td:first-child { padding-left: 2rem; }

.queue__customers {
    display: grid;
    gap: 0.125rem;
    margin: 0.375rem 0 0 1.125rem;
    padding: 0;
    list-style: none;
    font-size: 0.8125rem;
}
.queue__customer { color: var(--text-primary); font-weight: 500; }
.queue__contacts { color: var(--text-muted); }

.queue__state {
    display: inline-flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.375rem;
    font-weight: 600;
}

.queue__note {
    display: block;
    margin-top: 0.25rem;
    color: var(--text-secondary);
    font-size: 0.75rem;
}

.queue__mono { font-variant-numeric: tabular-nums; white-space: nowrap; }

.queue__ticket {
    color: var(--text-accent);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.8125rem;
}

.queue__ticket--link:hover { text-decoration: underline; }
.queue__ticket--pending { color: var(--text-muted); }
.queue__ticket--failed { color: var(--status-warning); }

.queue__reports { display: grid; gap: 0.125rem; margin-top: 0.375rem; font-size: 0.75rem; }
.queue__reports-label { color: var(--text-muted); }
.queue__reports ul { display: flex; flex-wrap: wrap; gap: 0.25rem 0.5rem; margin: 0; padding: 0; list-style: none; }

.queue__actions {
    white-space: nowrap;
    text-align: right;
}

.queue__btn {
    margin-left: 0.375rem;
    padding: 0.3125rem 0.625rem;
    border-radius: 6px;
    border: 1px solid var(--border-primary);
    background: var(--bg-secondary, transparent);
    color: var(--text-primary);
    font-size: 0.75rem;
    font-weight: 600;
}

.queue__btn:hover:not(:disabled) { border-color: var(--text-accent); }
.queue__btn:disabled { opacity: 0.6; cursor: wait; }
.queue__btn:focus-visible { outline: 2px solid var(--text-accent); outline-offset: 2px; }

.queue__empty {
    margin: 0;
    padding: 2rem 1rem;
    color: var(--text-muted);
    text-align: center;
    font-size: 0.875rem;
}

.text-critical { color: var(--status-error); }
.text-warn { color: var(--status-warning); }
.text-muted { color: var(--text-muted); }
.text-secondary { color: var(--text-secondary); }
</style>
