<script setup>
import { computed, onMounted, onUnmounted, reactive } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const props = defineProps({
    board: { type: Object, required: true },
});

// Matches the 30-second cache on the server: a quicker refresh would only re-read it.
const REFRESH_MS = 30_000;

const can = computed(() => usePage().props.auth.user.can ?? {});
const { formatRelative, formatDateTime } = useDateTime();

const filters = reactive({
    status: props.board.filters?.status ?? 'open,pending',
    priority: props.board.filters?.priority ?? '',
    application: props.board.filters?.application ?? '',
    sla: props.board.filters?.sla ?? '',
});

const STATUS_OPTIONS = [
    { value: 'open,pending', label: 'Open and pending' },
    { value: 'open', label: 'Open' },
    { value: 'pending', label: 'Pending' },
    { value: 'resolved', label: 'Resolved' },
    { value: 'closed', label: 'Closed' },
];
const PRIORITY_OPTIONS = ['urgent', 'high', 'medium', 'low'];

const applications = computed(() => [...new Set(props.board.systems.map((system) => system.application))].sort());

const applyFilters = () => {
    const query = Object.fromEntries(Object.entries(filters).filter(([, value]) => value));
    router.get(route('ops-board.index'), query, { preserveState: true, preserveScroll: true, replace: true });
};

const showApplication = (application) => {
    filters.application = filters.application === application ? '' : application;
    applyFilters();
};

let timer = null;
onMounted(() => {
    timer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            router.reload({ only: ['board'], preserveScroll: true });
        }
    }, REFRESH_MS);
});
onUnmounted(() => clearInterval(timer));

const slaState = (ticket) => {
    if (ticket.sla_breached_at) return { text: 'Breached', tone: 'critical' };
    if (!ticket.sla_due_at) return null;
    const minutesLeft = (new Date(ticket.sla_due_at) - Date.now()) / 60_000;
    if (minutesLeft <= 0) return { text: 'Overdue', tone: 'critical' };
    if (minutesLeft <= 120) return { text: `Due ${formatRelative(ticket.sla_due_at)}`, tone: 'warn' };
    return { text: `Due ${formatRelative(ticket.sla_due_at)}`, tone: 'muted' };
};

const tileTone = (system) => {
    if (system.is_online === false) return 'critical';
    if (system.counts?.sla_breached || system.counts?.urgent) return 'critical';
    if (system.counts?.sla_at_risk) return 'warn';
    return 'ok';
};
</script>

<template>
    <Head title="Ops Board" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h1 class="text-xl font-semibold text-light">Ops Board</h1>
                <p class="text-sm text-muted mt-1">Resolv tickets beside the systems they concern</p>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-4">
                <div v-if="!board.enabled" class="ops-notice">
                    <p class="font-medium text-light">The Resolv integration is off.</p>
                    <p class="text-sm text-muted mt-1">
                        Turn it on and save Resolv's URL and integration key in
                        <Link v-if="can.viewSystemSettings" :href="route('settings.index', { tab: 'general' })" class="text-primary hover:underline">Settings → General</Link>
                        <template v-else>Settings → General</template>.
                    </p>
                </div>

                <template v-else>
                    <div v-if="board.unreachable_since" class="ops-banner" role="status">
                        Resolv unreachable since {{ formatDateTime(board.unreachable_since) }}.
                        <template v-if="board.fetched_at">Showing what it returned {{ formatRelative(board.fetched_at) }}.</template>
                        <template v-else>Nothing to show yet.</template>
                        <span v-if="board.error" class="ops-banner__detail">{{ board.error }}</span>
                    </div>

                    <form class="ops-filters" @submit.prevent="applyFilters">
                        <label>
                            <span>Status</span>
                            <select v-model="filters.status" @change="applyFilters">
                                <option v-for="option in STATUS_OPTIONS" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </label>
                        <label>
                            <span>Priority</span>
                            <select v-model="filters.priority" @change="applyFilters">
                                <option value="">Any</option>
                                <option v-for="priority in PRIORITY_OPTIONS" :key="priority" :value="priority">{{ priority }}</option>
                            </select>
                        </label>
                        <label>
                            <span>Application</span>
                            <select v-model="filters.application" @change="applyFilters">
                                <option value="">All</option>
                                <option v-for="application in applications" :key="application" :value="application">{{ application }}</option>
                            </select>
                        </label>
                        <label>
                            <span>SLA</span>
                            <select v-model="filters.sla" @change="applyFilters">
                                <option value="">Any</option>
                                <option value="at-risk">At risk</option>
                                <option value="breached">Breached</option>
                            </select>
                        </label>
                    </form>

                    <ul v-if="board.systems.length" class="ops-systems" aria-label="Linked systems">
                        <li v-for="system in board.systems" :key="system.id">
                            <button
                                type="button"
                                class="ops-system"
                                :class="[`ops-system--${tileTone(system)}`, { 'ops-system--selected': filters.application === system.application }]"
                                :aria-pressed="filters.application === system.application"
                                @click="showApplication(system.application)"
                            >
                                <span class="ops-system__name">
                                    <span class="ops-dot" :class="system.is_online === false ? 'ops-dot--down' : 'ops-dot--up'" />
                                    {{ system.name }}
                                    <span class="sr-only">{{ system.is_online === false ? '(down)' : '(up)' }}</span>
                                </span>
                                <span class="ops-system__app">{{ system.application }}</span>
                                <span v-if="system.counts" class="ops-system__counts">
                                    <span>{{ system.counts.open }} open</span>
                                    <span>{{ system.counts.pending }} pending</span>
                                    <span v-if="system.counts.urgent" class="text-critical">{{ system.counts.urgent }} urgent</span>
                                    <span v-if="system.counts.sla_breached" class="text-critical">{{ system.counts.sla_breached }} breached</span>
                                    <span v-if="system.counts.sla_at_risk" class="text-warn">{{ system.counts.sla_at_risk }} at risk</span>
                                </span>
                                <span v-else class="ops-system__counts text-muted">Not found in Resolv</span>
                            </button>
                        </li>
                    </ul>

                    <div class="ops-table-wrap">
                        <table class="ops-table">
                            <caption class="sr-only">Resolv tickets</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Ticket</th>
                                    <th scope="col">Application</th>
                                    <th scope="col">Priority</th>
                                    <th scope="col">Status</th>
                                    <th scope="col">Assignee</th>
                                    <th scope="col">SLA</th>
                                    <th scope="col">Opened</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="ticket in board.tickets" :key="ticket.reference_id">
                                    <td>
                                        <span class="ops-ref">{{ ticket.reference_id }}</span>
                                        <span class="ops-subject">{{ ticket.subject }}</span>
                                    </td>
                                    <td>{{ ticket.application?.name ?? '—' }}</td>
                                    <td><span class="ops-pill" :class="`ops-pill--${ticket.priority}`">{{ ticket.priority }}</span></td>
                                    <td class="capitalize">{{ ticket.status }}</td>
                                    <td>{{ ticket.assignee?.name ?? 'Unassigned' }}</td>
                                    <td>
                                        <span v-if="slaState(ticket)" :class="`text-${slaState(ticket).tone}`">{{ slaState(ticket).text }}</span>
                                        <span v-else class="text-muted">—</span>
                                    </td>
                                    <td :title="formatDateTime(ticket.created_at)">{{ formatRelative(ticket.created_at) }}</td>
                                </tr>
                                <tr v-if="!board.tickets.length">
                                    <td colspan="7" class="ops-empty">No tickets match these filters.</td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-if="board.total > board.tickets.length" class="ops-more">
                            Showing {{ board.tickets.length }} of {{ board.total }} tickets. Narrow the filters to see the rest.
                        </p>
                    </div>
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.ops-notice,
.ops-table-wrap {
    padding: 1.25rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.ops-banner {
    padding: 0.75rem 1rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--status-warning) 55%, transparent);
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--text-primary);
    font-size: 0.875rem;
}

.ops-banner__detail {
    display: block;
    margin-top: 0.25rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.ops-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
}

.ops-filters label {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.ops-filters select {
    min-width: 10rem;
    padding: 0.375rem 2rem 0.375rem 0.625rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background-color: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.875rem;
    text-transform: capitalize;
}

.ops-systems {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr));
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.ops-system {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    width: 100%;
    padding: 0.875rem 1rem;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    text-align: left;
}

.ops-system:hover { border-color: var(--text-accent); }
.ops-system--warn { border-color: color-mix(in srgb, var(--status-warning) 55%, transparent); }
.ops-system--critical { border-color: color-mix(in srgb, var(--status-error) 55%, transparent); }
.ops-system--selected { box-shadow: 0 0 0 2px var(--text-accent); }

.ops-system__name {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--text-primary);
    font-weight: 600;
    font-size: 0.9375rem;
}

.ops-system__app {
    color: var(--text-muted);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.75rem;
}

.ops-system__counts {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 0.75rem;
    margin-top: 0.25rem;
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.ops-dot {
    width: 0.5rem;
    height: 0.5rem;
    border-radius: 999px;
    flex: none;
}

.ops-dot--up { background: var(--status-success); }
.ops-dot--down { background: var(--status-error); }

.ops-table-wrap { padding: 0; overflow-x: auto; }

.ops-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.ops-table th {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--border-primary);
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 500;
    text-align: left;
    white-space: nowrap;
}

.ops-table td {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--border-secondary);
    color: var(--text-primary);
    vertical-align: top;
}

.ops-ref {
    display: block;
    color: var(--text-muted);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.75rem;
}

.ops-subject { font-weight: 500; }

.ops-pill {
    display: inline-block;
    padding: 1px 8px;
    border-radius: 999px;
    border: 1px solid currentColor;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: capitalize;
}

.ops-pill--urgent { color: var(--status-error); }
.ops-pill--high { color: var(--status-warning); }
.ops-pill--medium { color: var(--text-accent); }
.ops-pill--low { color: var(--text-secondary); }

.ops-empty,
.ops-more {
    padding: 1.5rem 1rem;
    color: var(--text-muted);
    text-align: center;
    font-size: 0.875rem;
}

.text-critical { color: var(--status-error); }
.text-warn { color: var(--status-warning); }
.text-muted { color: var(--text-muted); }
</style>
