<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ClientFeedback from '@/Components/OpsBoard/ClientFeedback.vue';
import IncidentQueue from '@/Components/OpsBoard/IncidentQueue.vue';
import OpsTimeline from '@/Components/OpsBoard/OpsTimeline.vue';
import { deployVerb } from '@/composables/useDeployWording.js';
import TvBoard from '@/Components/OpsBoard/TvBoard.vue';
import FormTabs from '@/Components/Form/FormTabs.vue';
import SignalBadges from '@/Components/SignalBadges.vue';
import SidePanel from '@/Components/SidePanel.vue';
import AppTabs from '@/Components/AppTabs.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { useDownDuration } from '@/composables/useDownDuration.js';
import { useSystemHealth } from '@/composables/useSystemHealth.js';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { DEFAULT_ENV, useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';
import GroupByServerToggle from '@/Components/GroupByServerToggle.vue';
import { useGroupByServer } from '@/composables/useGroupByServer.js';
import { shortAge } from '@/utils/shortAge.js';

const props = defineProps({
    board: { type: Object, required: true },
    // Deploy context; null unless the viewer may see repositories.
    github: { type: Object, default: null },
    // Latest client feedback; deferred, so undefined until it arrives.
    feedback: { type: Object, default: null },
    // 30-day uptime and recovery; deferred, so null until it arrives.
    stats: { type: Object, default: null },
    // Last day's outages, beacon silences, ticket events and (with repository
    // access) deploys; deferred, so null until it arrives.
    timeline: { type: Object, default: null },
    // Full-screen wallboard (?tv=1) instead of the app page.
    tv: { type: Boolean, default: false },
    // How each event sounds on the TV, as Settings > Alert sounds has it; null outside TV mode.
    sounds: { type: Object, default: null },
    // Environments whose events the TV does not sound, as env_type values; empty outside TV mode.
    quietEnvironments: { type: Array, default: () => [] },
});

// Matches the 30-second cache on the server: a quicker refresh would only re-read it.
const REFRESH_MS = 30_000;

const can = computed(() => usePage().props.auth.user.can ?? {});
const { formatRelative, formatDateTime } = useDateTime();
const { downFor } = useDownDuration();
const { healthLine, cronLine, outageTicketLabel, tileTone, worstFirst, slaState } = useSystemHealth();

// The board lists every linked system; the page shows those of the chosen
// environment, here and on the TV. Timeline events without one (deploys) always show.
// The 30-day figures are measured on the server, so they are fetched again.
const { env, matches: inEnvironment } = useEnvironmentFilter({
    onChange: (value) => router.reload({ data: { env: value }, only: ['stats'], preserveScroll: true }),
});
const systems = computed(() => props.board.systems.filter((system) => inEnvironment(system.environment)));
const envBoard = computed(() => ({ ...props.board, systems: systems.value }));
const envTimeline = computed(() => props.timeline && {
    ...props.timeline,
    events: props.timeline.events.filter((event) => !event.environment || inEnvironment(event.environment)),
});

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

// Incidents: what needs someone now. Wall: every system at a glance.
// Tickets: the Resolv queue behind them, counted across every page of
// results that match the filters.
const incidentCount = computed(() => systems.value.filter((system) => tileTone(system) !== 'ok').length);
const tabs = computed(() => [
    { key: 'incidents', label: `Incidents · ${incidentCount.value}` },
    { key: 'wall', label: 'Wall' },
    { key: 'tickets', label: `Tickets · ${props.board.total}` },
]);
const activeTab = ref('incidents');

const applications = computed(() => [...new Set(systems.value.map((system) => system.application))].sort());

const githubFor = (system) => props.github?.systems?.[system.id] ?? null;

// New filters start again at the first page of tickets.
const applyFilters = (toPage = 1) => {
    const query = Object.fromEntries(Object.entries(filters).filter(([, value]) => value));
    if (env.value !== DEFAULT_ENV) query.env = env.value;
    if (toPage > 1) query.page = toPage;
    router.get(route('ops-board.index'), query, { preserveState: true, preserveScroll: true, replace: true });
};

// ── Ticket pages ─────────────────────────────────────────────────────────────

const page = computed(() => props.board.page ?? 1);
const lastPage = computed(() => props.board.last_page ?? 1);
// "101–200 of 437": the tickets on this page, counted across all of them.
const pageRange = computed(() => {
    const first = (page.value - 1) * (props.board.per_page ?? props.board.tickets.length) + 1;
    return `${first}–${first + props.board.tickets.length - 1} of ${props.board.total}`;
});
const goToPage = (target) => applyFilters(Math.min(Math.max(target, 1), lastPage.value));

// A tile leads to its tickets; clicking the selected tile again clears the
// filter and stays on the wall.
const showApplication = (application) => {
    filters.application = filters.application === application ? '' : application;
    if (filters.application) activeTab.value = 'tickets';
    applyFilters();
};

// From the incident queue: always that application's tickets.
const showTicketsFor = (application) => {
    filters.application = application;
    activeTab.value = 'tickets';
    applyFilters();
};

// When the board's data last arrived: the TV board shows it and counts down to the next.
const refreshedAt = ref(new Date());

let timer = null;
onMounted(() => {
    timer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            router.reload({
                // appConfig and sounds too: the TV stays open for days, and Settings' sound changes must reach it.
                only: ['board', 'github', 'feedback', 'stats', 'timeline', 'appConfig', 'sounds', 'quietEnvironments'],
                preserveScroll: true,
                onSuccess: () => { refreshedAt.value = new Date(); },
            });
        }
    }, REFRESH_MS);
});
onUnmounted(() => clearInterval(timer));

// ── Ticket queue ─────────────────────────────────────────────────────────────

// Presets of the filters for the usual questions. Counts come from Resolv's
// totals, which cover every application, so they only show without one picked.
const QUEUE_PRESETS = [
    { key: 'open', label: 'Open and pending', filters: { status: 'open,pending', priority: '', sla: '' } },
    { key: 'breached', label: 'SLA breached', filters: { status: 'open,pending', priority: '', sla: 'breached' } },
    { key: 'at-risk', label: 'SLA at risk', filters: { status: 'open,pending', priority: '', sla: 'at-risk' } },
    { key: 'urgent', label: 'Urgent', filters: { status: 'open,pending', priority: 'urgent', sla: '' } },
];
const presetCount = (key) => {
    const totals = props.board.totals;
    if (!totals || filters.application) return null;
    return { open: totals.open + totals.pending, breached: totals.sla_breached, 'at-risk': totals.sla_at_risk }[key] ?? null;
};
const isPreset = (preset) => Object.entries(preset.filters).every(([key, value]) => filters[key] === value);
const applyPreset = (preset) => {
    Object.assign(filters, preset.filters);
    applyFilters();
};

// The tiles lead to what they count: down systems to Incidents, tickets to
// the queue with the matching chip on. Breached comes before at risk.
const showPreset = (key) => {
    activeTab.value = 'tickets';
    filters.application = '';
    applyPreset(QUEUE_PRESETS.find((preset) => preset.key === key));
};
const KPI_ACTIONS = {
    down: { label: 'Show incidents', run: () => { activeTab.value = 'incidents'; } },
    sla: { label: 'Show tickets', run: () => showPreset(props.board.totals?.sla_breached ? 'breached' : 'at-risk') },
    open: { label: 'Show tickets', run: () => showPreset('open') },
};

// Breached or overdue first, then due soon, then the rest; oldest first in each.
const SLA_RANK = { critical: 0, warn: 1 };
const slaRank = (ticket) => SLA_RANK[slaState(ticket)?.tone] ?? 2;
const queue = computed(() => [...props.board.tickets].sort((a, b) => slaRank(a) - slaRank(b)
    || new Date(a.created_at) - new Date(b.created_at)));

// ── Ticket detail panel ──────────────────────────────────────────────────────

const selected = ref(null);
const detail = ref(null);
const detailError = ref(null);
const loadingDetail = ref(false);
let detailRequest = 0;

const openTicket = async (ticket) => {
    const request = ++detailRequest;
    selected.value = ticket;
    detail.value = null;
    detailError.value = null;
    loadingDetail.value = true;
    try {
        const { data } = await axios.get(route('ops-board.ticket', ticket.reference_id));
        if (request === detailRequest) detail.value = data.data;
    } catch (error) {
        if (request === detailRequest) detailError.value = error.response?.data?.message ?? 'Resolv could not be reached.';
    } finally {
        if (request === detailRequest) loadingDetail.value = false;
    }
};

// Description and Thread as tabs, the reply count on Thread. A ticket opens
// on its description, or on its thread when it has none.
const ticketTab = ref('description');
const ticketTabs = computed(() => [
    { key: 'description', label: 'Description' },
    { key: 'thread', label: 'Thread', count: detail.value?.thread?.length ?? 0, countLabel: 'replies' },
]);
watch(detail, (loaded) => { ticketTab.value = loaded && !loaded.description ? 'thread' : 'description'; });

const closeTicket = () => {
    detailRequest++;
    selected.value = null;
};

// ── Ticket actions ───────────────────────────────────────────────────────────
// Resolv acts as the signed-in user's email. Closing stays in Resolv: it
// emails the requester.

const ACTION_STATUSES = ['open', 'pending', 'resolved'];
const savingAction = ref(false);
const actionError = ref(null);
// Re-renders the selects after a refusal, so they show the ticket as it is again.
const actionControlsKey = ref(0);
watch(selected, (ticket, previous) => {
    if (ticket?.reference_id !== previous?.reference_id) actionError.value = null;
});

const changeTicket = async (changes) => {
    const ticket = selected.value;
    if (!ticket || savingAction.value) return;
    savingAction.value = true;
    actionError.value = null;
    try {
        const { data } = await axios.patch(route('ops-board.ticket.update', ticket.reference_id), changes);
        if (selected.value?.reference_id === ticket.reference_id) selected.value = { ...selected.value, ...data.data };
        router.reload({ only: ['board'], preserveScroll: true });
    } catch (error) {
        actionError.value = error.response?.data?.message ?? 'Resolv could not be reached.';
        actionControlsKey.value++;
    } finally {
        savingAction.value = false;
    }
};

const AUTHOR_LABELS = { agent: 'Agent', customer: 'Customer', guest: 'Guest', integration: 'WatchTowerX' };

const formatSize = (bytes) => {
    if (bytes === null || bytes === undefined) return '';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

// ── KPI row ──────────────────────────────────────────────────────────────────

const SECONDS_PER_MINUTE = 60;
const SECONDS_PER_HOUR = 3600;

const formatDuration = (seconds) => {
    if (seconds < SECONDS_PER_MINUTE) return `${seconds}s`;
    if (seconds < SECONDS_PER_HOUR) return `${Math.round(seconds / SECONDS_PER_MINUTE)}m`;
    const minutes = Math.round((seconds % SECONDS_PER_HOUR) / SECONDS_PER_MINUTE);
    return `${Math.floor(seconds / SECONDS_PER_HOUR)}h${minutes ? ` ${minutes}m` : ''}`;
};

// "…" while a figure is still loading, "—" when there is nothing to quote.
const kpis = computed(() => {
    const down = systems.value.filter((system) => system.is_online === false).length;
    const totals = props.board.totals;
    const stats = props.stats;
    const days = stats?.window_days ?? 30;

    return [
        { key: 'down', label: 'Systems down', value: String(down), tone: down ? 'critical' : 'ok' },
        {
            key: 'sla',
            label: 'SLA at risk',
            value: totals ? String(totals.sla_at_risk) : '—',
            detail: totals?.sla_breached ? `${totals.sla_breached} breached` : null,
            tone: totals?.sla_breached ? 'critical' : totals?.sla_at_risk ? 'warn' : 'neutral',
        },
        {
            key: 'open',
            label: 'Open tickets',
            value: totals ? String(totals.open + totals.pending) : '—',
            detail: totals?.pending ? `${totals.pending} pending` : null,
            tone: 'neutral',
        },
        {
            key: 'uptime',
            label: `Uptime · ${days} days`,
            value: stats === null ? '…' : stats.uptime_percent === null ? '—' : `${stats.uptime_percent.toFixed(2)}%`,
            tone: stats?.uptime_percent === null || stats === null ? 'neutral' : 'ok',
        },
        {
            key: 'recovery',
            label: `Time to recover · ${days} days`,
            value: stats === null ? '…' : stats.mean_recovery_seconds === null ? '—' : formatDuration(stats.mean_recovery_seconds),
            detail: stats?.outages ? `mean of ${stats.outages} ${stats.outages === 1 ? 'outage' : 'outages'}` : null,
            tone: 'neutral',
        },
    ];
});

const wallSystems = computed(() => worstFirst(systems.value));

// "Group by server": one block per server, each still worst first.
const { grouped: groupedByServer, groupByServer } = useGroupByServer();
const wallGroups = computed(() => (groupedByServer.value
    ? groupByServer(wallSystems.value, (system) => system.server)
    : (wallSystems.value.length ? [{ key: 'all', server: null, items: wallSystems.value }] : [])));
</script>

<template>
    <template v-if="tv">
        <Head title="Ops Board · TV" />
        <TvBoard :board="envBoard" :kpis="kpis" :timeline="envTimeline" :refreshed-at="refreshedAt" :refresh-ms="REFRESH_MS" :sounds="sounds" :quiet-environments="quietEnvironments" />
    </template>

    <template v-else>
    <Head title="Ops Board" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Ops Board</h1>
                    <p class="text-sm text-muted mt-1">Resolv tickets beside the systems they concern</p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <EnvironmentFilter v-model="env" id="ops-board-environment" />
                    <Link :href="route('ops-board.index', env === DEFAULT_ENV ? { tv: 1 } : { tv: 1, env })" class="ops-tv-link">TV mode</Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-4">
                <div v-if="!board.enabled" class="ops-notice">
                    <p class="font-medium text-light">The Resolv integration is off.</p>
                    <p class="text-sm text-muted mt-1">
                        Turn it on and save Resolv's URL and integration key in
                        <Link v-if="can.viewSystemSettings" :href="route('settings.index', { tab: 'connections' })" class="text-primary hover:underline">Settings → Connections</Link>
                        <template v-else>Settings → Connections</template>.
                    </p>
                </div>

                <template v-else>
                    <div v-if="board.unreachable_since" class="ops-banner" role="status">
                        Resolv unreachable since {{ formatDateTime(board.unreachable_since) }}.
                        <template v-if="board.fetched_at">Showing what it returned {{ formatRelative(board.fetched_at) }}.</template>
                        <template v-else>Nothing to show yet.</template>
                        <span v-if="board.error" class="ops-banner__detail">{{ board.error }}</span>
                    </div>

                    <dl class="ops-kpis">
                        <div v-for="kpi in kpis" :key="kpi.key" class="ops-kpi" :class="`ops-kpi--${kpi.tone}`">
                            <dt class="ops-kpi__label">{{ kpi.label }}</dt>
                            <dd class="ops-kpi__value">{{ kpi.value }}</dd>
                            <dd v-if="kpi.detail" class="ops-kpi__detail">{{ kpi.detail }}</dd>
                            <dd v-if="KPI_ACTIONS[kpi.key]" class="ops-kpi__action">
                                <button type="button" class="ops-kpi__button" @click="KPI_ACTIONS[kpi.key].run()">{{ KPI_ACTIONS[kpi.key].label }}</button>
                            </dd>
                        </div>
                    </dl>

                    <FormTabs v-model="activeTab" :tabs="tabs" label="Ops Board views" sync-hash>
                    <template #incidents>
                    <IncidentQueue :systems="systems" @show-tickets="showTicketsFor" />
                    </template>

                    <template #wall>
                    <div class="space-y-4">
                    <p v-if="!board.systems.length" class="ops-notice text-sm text-muted">
                        No active monitored system is linked to a Resolv application yet.
                    </p>
                    <p v-else-if="!systems.length" class="ops-notice text-sm text-muted">
                        No linked system in this environment.
                    </p>

                    <div v-if="systems.length" class="ops-wall-bar">
                        <GroupByServerToggle />
                    </div>

                    <template v-for="group in wallGroups" :key="group.key">
                    <h3 v-if="groupedByServer" class="ops-wall-group">
                        <Link v-if="group.server" :href="route('servers.show', group.server.id)">{{ group.server.name }}</Link>
                        <span v-else>No server</span>
                        <span class="ops-wall-group__meta">{{ group.items.length }} {{ group.items.length === 1 ? 'system' : 'systems' }}</span>
                    </h3>
                    <ul class="ops-systems" :aria-label="groupedByServer ? `Linked systems on ${group.server?.name ?? 'no server'}` : 'Linked systems'">
                        <li v-for="system in group.items" :key="system.id" class="ops-system-item">
                            <button
                                type="button"
                                class="ops-system"
                                :class="[`ops-system--${tileTone(system)}`, { 'ops-system--down': system.is_online === false, 'ops-system--selected': filters.application === system.application, 'ops-system--joined': github }]"
                                :aria-pressed="filters.application === system.application"
                                @click="showApplication(system.application)"
                            >
                                <span class="ops-system__name">
                                    <span class="ops-dot" :class="system.is_online === false ? 'ops-dot--down' : 'ops-dot--up'" />
                                    {{ system.name }}
                                    <span class="sr-only">{{ system.is_online === false ? '(down)' : '(up)' }}</span>
                                </span>
                                <span class="ops-system__app">{{ system.application }}</span>
                                <span v-if="system.is_online === false" class="ops-system__state ops-system__state--down">
                                    <span :title="system.down_since ? `Down since ${formatDateTime(system.down_since)}` : null">
                                        Down{{ system.down_since ? ` ${downFor(system.down_since)}` : '' }}
                                    </span>
                                    <SignalBadges :down-sources="system.down_sources ?? []" />
                                    <span v-if="outageTicketLabel(system)" class="ops-system__ticket" :class="`ops-system__ticket--${system.outage_ticket.status}`">
                                        {{ outageTicketLabel(system) }}
                                    </span>
                                </span>
                                <span v-else-if="healthLine(system)" class="ops-system__state" :class="`text-${healthLine(system).tone}`">
                                    {{ healthLine(system).text }}
                                </span>
                                <span v-if="system.acknowledged_by" class="ops-system__acked">Acknowledged by {{ system.acknowledged_by }}</span>
                                <span v-if="cronLine(system)" class="ops-system__cron text-warn" title="Cron jobs reported by beaconx-cron">
                                    <span aria-hidden="true">⏰</span> {{ cronLine(system).text }}
                                </span>
                                <span v-if="system.counts" class="ops-system__counts">
                                    <span>{{ system.counts.open }} open</span>
                                    <span>{{ system.counts.pending }} pending</span>
                                    <span v-if="system.counts.urgent" class="text-critical">{{ system.counts.urgent }} urgent</span>
                                    <span v-if="system.counts.sla_breached" class="text-critical">{{ system.counts.sla_breached }} breached</span>
                                    <span v-if="system.counts.sla_at_risk" class="text-warn">{{ system.counts.sla_at_risk }} at risk</span>
                                    <span
                                        v-if="system.counts.oldest_open_at"
                                        :title="`The oldest open ticket was opened ${formatDateTime(system.counts.oldest_open_at)}`"
                                    >oldest {{ shortAge(system.counts.oldest_open_at) }}</span>
                                </span>
                                <span v-else class="ops-system__counts text-muted" title="Not found in Resolv">N/A<span class="sr-only"> (not found in Resolv)</span></span>
                            </button>
                            <div v-if="githubFor(system)" class="ops-github" :class="[`ops-github--${tileTone(system)}`, { 'ops-github--down': system.is_online === false }]">
                                <p v-if="githubFor(system).deploy_before_outage" class="ops-github__flag" role="status">
                                    {{ deployVerb(githubFor(system).deploy_before_outage.deploy.source) }} {{ githubFor(system).deploy_before_outage.minutes_before }} min before it went down
                                </p>
                                <p class="ops-github__line">
                                    <span class="text-muted">Deploy</span>
                                    <span
                                        v-if="githubFor(system).last_deploy"
                                        :title="formatDateTime(githubFor(system).last_deploy.deployed_at)"
                                    >{{ formatRelative(githubFor(system).last_deploy.deployed_at) }}</span>
                                    <span v-else class="text-muted">none yet</span>
                                </p>
                                <p class="ops-github__line">
                                    <span class="text-muted">CI</span>
                                    <span v-if="!githubFor(system).ci" class="text-muted">no runs</span>
                                    <span v-else-if="githubFor(system).ci.failing" class="ops-github__ci--failing">failing</span>
                                    <span v-else-if="githubFor(system).ci.conclusion === 'success'" class="ops-github__ci--passing">passing</span>
                                    <span v-else>{{ githubFor(system).ci.conclusion ?? githubFor(system).ci.status }}</span>
                                </p>
                                <Link
                                    :href="route('repos.index', { site: system.id })"
                                    class="ops-github__link"
                                >View repo<span class="sr-only"> {{ githubFor(system).repository.full_name }}</span></Link>
                            </div>
                            <div v-else-if="github" class="ops-github" :class="[`ops-github--${tileTone(system)}`, { 'ops-github--down': system.is_online === false }]">
                                <p class="ops-github__line"><span class="text-muted">Deploy</span><span class="text-muted">N/A</span></p>
                                <p class="ops-github__line"><span class="text-muted">CI</span><span class="text-muted">N/A</span></p>
                                <span class="ops-github__none">No repo linked</span>
                            </div>
                        </li>
                    </ul>
                    </template>

                    <OpsTimeline :timeline="envTimeline" />
                    </div>
                    </template>

                    <template #tickets>
                    <div class="space-y-4">
                    <div role="group" aria-label="Show tickets" class="ops-presets">
                        <button
                            v-for="preset in QUEUE_PRESETS"
                            :key="preset.key"
                            type="button"
                            class="ops-preset"
                            :class="{ 'ops-preset--current': isPreset(preset) }"
                            :aria-pressed="isPreset(preset)"
                            @click="applyPreset(preset)"
                        >
                            {{ preset.label }}
                            <span v-if="presetCount(preset.key) !== null" class="ops-preset__count">{{ presetCount(preset.key) }}</span>
                        </button>
                    </div>

                    <form class="ops-filters" @submit.prevent="applyFilters()">
                        <label>
                            <span>Status</span>
                            <select v-model="filters.status" @change="applyFilters()">
                                <option v-for="option in STATUS_OPTIONS" :key="option.value" :value="option.value">{{ option.label }}</option>
                            </select>
                        </label>
                        <label>
                            <span>Priority</span>
                            <select v-model="filters.priority" @change="applyFilters()">
                                <option value="">Any</option>
                                <option v-for="priority in PRIORITY_OPTIONS" :key="priority" :value="priority">{{ priority }}</option>
                            </select>
                        </label>
                        <label>
                            <span>Application</span>
                            <select v-model="filters.application" @change="applyFilters()">
                                <option value="">All</option>
                                <option v-for="application in applications" :key="application" :value="application">{{ application }}</option>
                            </select>
                        </label>
                        <label>
                            <span>SLA</span>
                            <select v-model="filters.sla" @change="applyFilters()">
                                <option value="">Any</option>
                                <option value="at-risk">At risk</option>
                                <option value="breached">Breached</option>
                            </select>
                        </label>
                    </form>

                    <ClientFeedback :feedback="feedback" :application="filters.application" />

                    <div class="ops-table-wrap">
                        <table class="ops-table">
                            <caption class="ops-queue-caption"><span class="sr-only">Resolv tickets: </span>SLA problems first, then the oldest.</caption>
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
                                <tr
                                    v-for="ticket in queue"
                                    :key="ticket.reference_id"
                                    class="ops-row"
                                    :class="{ 'ops-row--selected': selected?.reference_id === ticket.reference_id }"
                                    @click="openTicket(ticket)"
                                >
                                    <td>
                                        <span class="ops-ref">{{ ticket.reference_id }}</span>
                                        <button type="button" class="ops-subject" @click.stop="openTicket(ticket)">{{ ticket.subject }}</button>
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
                        <nav v-if="lastPage > 1" class="ops-pager" aria-label="Ticket pages">
                            <button type="button" class="ops-pager__button" :disabled="page <= 1" @click="goToPage(page - 1)">Previous</button>
                            <span class="ops-pager__status" aria-live="polite">
                                Page {{ page }} of {{ lastPage }}<template v-if="board.tickets.length"> · tickets {{ pageRange }}</template>
                            </span>
                            <button type="button" class="ops-pager__button" :disabled="page >= lastPage" @click="goToPage(page + 1)">Next</button>
                        </nav>
                    </div>
                    </div>
                    </template>
                    </FormTabs>
                </template>
            </div>
        </div>

        <SidePanel
            :open="selected !== null"
            :title="selected?.subject ?? ''"
            :eyebrow="selected ? `${selected.reference_id} · ${selected.application?.name ?? '—'}` : ''"
            close-label="Close ticket"
            wide
            @close="closeTicket"
        >
            <template v-if="selected" #badges>
                <span class="ops-panel__meta">
                    <span class="ops-pill" :class="`ops-pill--${selected.priority}`">{{ selected.priority }}</span>
                    <span class="capitalize">{{ selected.status }}</span>
                    <span>· {{ selected.assignee?.name ?? 'Unassigned' }}</span>
                </span>
            </template>

            <template v-if="selected">
                <a v-if="selected.url" :href="selected.url" target="_blank" rel="noopener noreferrer" class="ops-open-link">Open in Resolv ↗</a>

                <section v-if="can.manageResolvTickets" class="ops-actions" aria-label="Ticket actions">
                    <div class="ops-actions__row">
                        <button type="button" class="ops-pager__button" :disabled="savingAction" @click="changeTicket({ assignee: 'me' })">Assign to me</button>
                        <button v-if="selected.assignee" type="button" class="ops-pager__button" :disabled="savingAction" @click="changeTicket({ assignee: null })">Unassign</button>
                    </div>
                    <div :key="actionControlsKey" class="ops-filters">
                        <label>
                            <span>Status</span>
                            <select :value="selected.status" :disabled="savingAction" @change="changeTicket({ status: $event.target.value })">
                                <option v-if="!ACTION_STATUSES.includes(selected.status)" :value="selected.status" disabled>{{ selected.status }}</option>
                                <option v-for="status in ACTION_STATUSES" :key="status" :value="status">{{ status }}</option>
                            </select>
                        </label>
                        <label>
                            <span>Priority</span>
                            <select :value="selected.priority" :disabled="savingAction" @change="changeTicket({ priority: $event.target.value })">
                                <option v-for="priority in PRIORITY_OPTIONS" :key="priority" :value="priority">{{ priority }}</option>
                            </select>
                        </label>
                    </div>
                    <p v-if="savingAction" class="text-muted text-sm" role="status">Saving in Resolv…</p>
                    <p v-else-if="actionError" class="ops-banner" role="alert">{{ actionError }}</p>
                </section>

                <p v-if="loadingDetail" class="text-muted text-sm" role="status">Loading the ticket…</p>
                <p v-else-if="detailError" class="ops-banner" role="alert">{{ detailError }}</p>

                <AppTabs v-else-if="detail" v-model="ticketTab" :tabs="ticketTabs" label="Ticket">
                    <template #description>
                        <p v-if="detail.description" class="ops-body">{{ detail.description }}</p>
                        <p v-else class="text-muted text-sm">No description.</p>
                        <p v-if="detail.requester?.name" class="ops-panel__meta">From {{ detail.requester.name }}</p>
                    </template>

                    <template #thread>
                        <ol v-if="detail.thread?.length" class="ops-thread">
                            <li v-for="(reply, index) in detail.thread" :key="index" class="ops-reply" :class="{ 'ops-reply--internal': reply.is_internal }">
                                <p class="ops-reply__head">
                                    <span class="font-medium text-light">{{ reply.author }}</span>
                                    <span class="text-muted">{{ AUTHOR_LABELS[reply.author_type] ?? reply.author_type }}</span>
                                    <span v-if="reply.is_internal" class="ops-internal">Internal note</span>
                                    <span class="text-muted ms-auto" :title="formatDateTime(reply.created_at)">{{ formatRelative(reply.created_at) }}</span>
                                </p>
                                <p class="ops-body">{{ reply.body }}</p>
                                <ul v-if="reply.attachments?.length" class="ops-attachments">
                                    <li v-for="attachment in reply.attachments" :key="attachment.name">{{ attachment.name }} <span class="text-muted">{{ formatSize(attachment.size) }}</span></li>
                                </ul>
                            </li>
                        </ol>
                        <p v-else class="text-muted text-sm">No replies yet.</p>
                    </template>
                </AppTabs>
            </template>
        </SidePanel>
    </AuthenticatedLayout>
    </template>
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

.ops-presets {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.ops-preset {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border: 1px solid var(--border-primary);
    border-radius: 999px;
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
    cursor: pointer;
}

.ops-preset:hover {
    color: var(--text-primary);
    border-color: var(--text-muted);
}

.ops-preset:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.ops-preset--current {
    border-color: var(--text-accent);
    color: var(--text-primary);
    font-weight: 600;
}

.ops-preset__count {
    color: var(--text-muted);
    font-variant-numeric: tabular-nums;
}

.ops-queue-caption {
    caption-side: top;
    padding: 0.75rem 1rem 0;
    color: var(--text-muted);
    font-size: 0.8125rem;
    text-align: left;
}

.ops-tv-link {
    padding: 0.375rem 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    color: var(--text-accent);
    font-size: 0.875rem;
    font-weight: 600;
    white-space: nowrap;
}
.ops-tv-link:hover { border-color: var(--text-accent); }

.ops-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr));
    gap: 0.75rem;
    margin: 0;
}

/* Value first, as on a wallboard; the label stays first for screen readers. */
.ops-kpi {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    padding: 0.75rem 1rem;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.ops-kpi__value {
    order: -1;
    margin: 0;
    color: var(--text-primary);
    font-size: 1.75rem;
    font-weight: 700;
    line-height: 1.15;
    font-variant-numeric: tabular-nums;
}

.ops-kpi__label {
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.ops-kpi__detail {
    margin: 0;
    color: var(--text-secondary);
    font-size: 0.75rem;
}

/* The button's click area covers the whole tile. */
.ops-kpi:has(.ops-kpi__button) {
    position: relative;
}

.ops-kpi:has(.ops-kpi__button):hover {
    border-color: var(--text-muted);
}

.ops-kpi__action {
    margin: 0.25rem 0 0;
}

.ops-kpi__button {
    padding: 0;
    background: none;
    border: 0;
    color: var(--text-accent);
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
}

.ops-kpi__button::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: 10px;
}

.ops-kpi__button:focus-visible {
    outline: none;
}

.ops-kpi__button:focus-visible::after {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.ops-kpi--critical .ops-kpi__value { color: var(--status-error); }
.ops-kpi--warn .ops-kpi__value { color: var(--status-warning); }
.ops-kpi--ok .ops-kpi__value { color: var(--status-success); }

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

.ops-wall-bar {
    display: flex;
    justify-content: flex-end;
}

.ops-wall-group {
    display: flex;
    align-items: baseline;
    gap: 0.75rem;
    margin: 0;
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 600;
}

.ops-wall-group a:hover {
    text-decoration: underline;
}

.ops-wall-group__meta {
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 400;
}

.ops-systems {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr));
    gap: 0.75rem;
    padding: 0;
    list-style: none;
}

.ops-system {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    flex: 1 1 auto;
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
.ops-system--joined { border-bottom-left-radius: 0; border-bottom-right-radius: 0; }

.ops-system-item { display: flex; flex-direction: column; }

.ops-github {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.75rem 1rem 0.875rem;
    border: 1px solid var(--border-primary);
    border-top: none;
    border-radius: 0 0 10px 10px;
    background: var(--bg-card);
    font-size: 0.8125rem;
}
.ops-github--warn { border-color: color-mix(in srgb, var(--status-warning) 55%, transparent); }
.ops-github--critical { border-color: color-mix(in srgb, var(--status-error) 55%, transparent); }

/* Status edge down the left of the tile and its footer: green, amber or red. */
.ops-system,
.ops-github { border-left: 4px solid var(--status-success); }
.ops-system--warn,
.ops-github--warn { border-left-color: var(--status-warning); }
.ops-system--critical,
.ops-github--critical { border-left-color: var(--status-error); }
.ops-system--down,
.ops-github--down { background: color-mix(in srgb, var(--status-error) 10%, var(--bg-card)); }

.ops-github__flag {
    margin: 0 0 0.25rem;
    padding: 0.25rem 0.5rem;
    border-radius: 6px;
    background: color-mix(in srgb, var(--status-warning) 15%, transparent);
    color: var(--status-warning);
    font-weight: 600;
}
.ops-github__line { display: flex; gap: 0.5rem; margin: 0; color: var(--text-secondary); }
.ops-github__ci--failing { color: var(--status-error); font-weight: 600; }
.ops-github__ci--passing { color: var(--status-success); }
.ops-github__link { align-self: flex-start; margin-top: 0.25rem; color: var(--text-accent); font-weight: 600; }
.ops-github__link:hover { text-decoration: underline; }
.ops-github__none { margin-top: 0.25rem; color: var(--text-muted); }

.ops-system__name {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    color: var(--text-primary);
    font-weight: 600;
    font-size: 0.9375rem;
    line-height: 1.375rem;
}

.ops-system__app {
    color: var(--text-muted);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.75rem;
}

.ops-system__state {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.5rem;
    margin-top: 0.25rem;
    font-size: 0.8125rem;
    font-weight: 600;
}

.ops-system__state--down { color: var(--status-error); }

.ops-system__ticket {
    color: var(--text-accent);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.75rem;
}

.ops-system__ticket--pending { color: var(--text-muted); }
.ops-system__ticket--failed { color: var(--status-warning); }

.ops-system__acked {
    color: var(--text-secondary);
    font-size: 0.75rem;
}

.ops-system__cron {
    font-size: 0.75rem;
    font-weight: 600;
    overflow-wrap: anywhere;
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
    margin-top: 0.4375rem;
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
.ops-pager {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: center;
    gap: 0.75rem 1rem;
    padding: 1rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.ops-pager__status {
    font-variant-numeric: tabular-nums;
}

.ops-pager__button {
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    background: var(--bg-card);
    color: var(--text-primary);
    font: inherit;
    cursor: pointer;
}

.ops-pager__button:hover:not(:disabled) {
    border-color: var(--text-accent);
}

.ops-pager__button:disabled {
    color: var(--text-muted);
    cursor: default;
}

.ops-pager__button:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.ops-subject {
    padding: 0;
    background: none;
    border: 0;
    color: inherit;
    text-align: left;
    cursor: pointer;
}

.ops-subject:hover { text-decoration: underline; }
.ops-row { cursor: pointer; }
.ops-row:hover td,
.ops-row--selected td { background: var(--surface-subtle); }





.ops-panel__meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    color: var(--text-secondary);
    font-size: 0.8125rem;
}




.ops-open-link {
    align-self: flex-start;
    color: var(--text-accent);
    font-size: 0.875rem;
    font-weight: 500;
}

.ops-open-link:hover { text-decoration: underline; }

.ops-actions {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    padding: 0.875rem;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
}

.ops-actions__row {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.ops-body {
    margin: 0;
    color: var(--text-primary);
    font-size: 0.875rem;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.ops-thread {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.ops-reply {
    padding: 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--border-secondary);
}

.ops-reply--internal {
    border-color: color-mix(in srgb, var(--status-warning) 45%, transparent);
    background: color-mix(in srgb, var(--status-warning) 6%, transparent);
}

.ops-reply__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    margin: 0 0 0.375rem;
    font-size: 0.8125rem;
}

.ops-internal {
    padding: 0 6px;
    border-radius: 4px;
    color: var(--status-warning);
    border: 1px solid currentColor;
    font-size: 0.6875rem;
    font-weight: 600;
}

.ops-attachments {
    margin: 0.5rem 0 0;
    padding: 0;
    list-style: none;
    font-size: 0.8125rem;
    color: var(--text-secondary);
}

.text-critical { color: var(--status-error); }
.text-warn { color: var(--status-warning); }
.text-muted { color: var(--text-muted); }
</style>
