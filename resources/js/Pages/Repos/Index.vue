<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import SidePanel from '@/Components/SidePanel.vue';
import AppTabs from '@/Components/AppTabs.vue';
import { deployVerb } from '@/composables/useDeployWording.js';

const props = defineProps({
    overview: { type: Object, required: true },
});

const can = computed(() => usePage().props.auth.user.can ?? {});
const { formatRelative, formatTime, formatDateTime } = useDateTime();

const sync = computed(() => props.overview.sync ?? {});
const summary = computed(() => props.overview.summary ?? {});
const repositories = computed(() => props.overview.repositories ?? []);
const firstSyncRunning = computed(() => props.overview.enabled && !sync.value.last_success_at);
const unreachable = computed(() => !sync.value.rate_limited_until && sync.value.consecutive_failures > 0);

const ciState = (ci) => {
    if (!ci) return { text: 'No runs', tone: 'muted' };
    if (ci.status !== 'completed') return { text: 'Running', tone: 'info' };
    if (ci.failing) return { text: 'Failing', tone: 'critical' };
    if (ci.conclusion === 'success') return { text: 'Passing', tone: 'ok' };
    return { text: ci.conclusion ? ci.conclusion.replace('_', ' ') : 'Unknown', tone: 'muted' };
};

// ── Filters (kept in the query string) ───────────────────────────────────────

const filters = reactive({
    filter: props.overview.filters?.filter ?? '',
    site: props.overview.filters?.site ?? '',
    q: props.overview.filters?.q ?? '',
    archived: props.overview.filters?.archived ?? false,
});

const FILTERS = computed(() => [
    { value: '', label: 'All' },
    { value: 'failing', label: 'Failing builds' },
    ...(props.overview.security ? [{ value: 'critical', label: 'Critical alerts' }] : []),
    { value: 'stale', label: 'Stale PRs' },
    { value: 'unlinked', label: 'Not linked' },
]);

const EMPTY_STATES = {
    failing: { title: 'No failing builds', text: 'Every default branch passed its last run.', good: true },
    critical: { title: 'No critical alerts', text: 'No repository has an open critical security alert.', good: true },
    stale: { title: 'No stale pull requests', text: 'Every open pull request has had activity in the last 7 days.', good: true },
    unlinked: { title: 'Every repository is linked', text: 'Each one is linked to a monitored site.', good: true },
};

const applyFilters = () => {
    const query = Object.fromEntries(Object.entries({ ...filters, archived: filters.archived ? 1 : '' }).filter(([, value]) => value !== '' && value !== null));
    router.get(route('repos.index'), query, { preserveState: true, preserveScroll: true, replace: true });
};

const setFilter = (value) => {
    filters.filter = value;
    applyFilters();
};

const clearFilters = () => {
    Object.assign(filters, { filter: '', site: '', q: '', archived: false });
    applyFilters();
};

const filtered = computed(() => Boolean(filters.filter || filters.site || filters.q));
const emptyState = computed(() => EMPTY_STATES[props.overview.filters?.filter] ?? { title: 'No repositories match', text: 'Try another search or filter.', good: false });

let searchTimer = null;
const searchChanged = () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
};

const DEPLOY_SOURCES = { deployment: 'Deployment', release: 'Release', merge: 'Merge' };

const shortSha = (sha) => (sha ? sha.slice(0, 7) : '');

// The stored title ("#246 Warehouse filter", "v2.4.1"); the short sha when there is none.
const deployLabel = (deploy) => deploy.name || shortSha(deploy.sha);

const daysSince = (value) => Math.max(0, Math.floor((Date.now() - new Date(value)) / 86_400_000));

// ── Repository slide-over ────────────────────────────────────────────────────

const selected = ref(null);
const detail = ref(null);
const detailError = ref(null);
const loadingDetail = ref(false);
const copied = ref(false);
let detailRequest = 0;

const openRepository = async (repository) => {
    const request = ++detailRequest;
    selected.value = repository;
    detail.value = null;
    detailError.value = null;
    loadingDetail.value = true;
    copied.value = false;
    try {
        const { data } = await axios.get(route('repos.show', repository.id));
        if (request === detailRequest) detail.value = data.data;
    } catch (error) {
        if (request === detailRequest) {
            detailError.value = error.response?.status === 404
                ? 'This repository is no longer in GitHub.'
                : 'The repository could not be loaded.';
        }
    } finally {
        if (request === detailRequest) loadingDetail.value = false;
    }
};

// Builds, Deploys, Pull requests and Security as tabs (Security only when the
// App may read alerts). A repository opens on what is wrong with it, if anything.
const repoTab = ref('builds');
const repoTabs = computed(() => {
    const repo = detail.value;
    if (!repo) return [];
    const failingRuns = repo.runs.filter((run) => run.failing).length;
    const critical = Object.values(repo.security ?? {}).reduce((sum, counts) => sum + (counts.critical ?? 0), 0);
    return [
        { key: 'builds', label: 'Builds', count: failingRuns, countTone: 'error', countLabel: 'failing' },
        { key: 'deploys', label: 'Deploys' },
        { key: 'pulls', label: 'Pull requests', count: repo.pull_requests.length, countLabel: 'open' },
        ...(repo.security ? [{ key: 'security', label: 'Security', count: critical, countTone: 'error', countLabel: 'critical' }] : []),
    ];
});
watch(detail, (repo) => {
    if (!repo) return;
    const critical = Object.values(repo.security ?? {}).some((counts) => counts.critical);
    repoTab.value = critical && !repo.failing_since ? 'security' : 'builds';
});

const closeRepository = () => {
    detailRequest++;
    selected.value = null;
};

const copyName = async () => {
    await navigator.clipboard.writeText(selected.value.full_name);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
};

const DEPLOY_SIGNALS = {
    auto: 'GitHub deployments, else merges to the default branch',
    deployments: 'GitHub deployments',
    releases: 'Releases',
    merges: 'Merges to the default branch',
};

const REVIEW_STATES = {
    approved: { text: 'Approved', tone: 'ok' },
    changes_requested: { text: 'Changes requested', tone: 'critical' },
    review_required: { text: 'Review required', tone: 'warn' },
};

const ALERT_TOOLS = { dependabot: 'Dependabot', code_scanning: 'Code scanning' };

const pullRequestText = (pullRequests) => {
    if (!pullRequests.open) return 'None open';
    const oldest = pullRequests.oldest_opened_at ? ` · oldest ${daysSince(pullRequests.oldest_opened_at)} days` : '';
    return `${pullRequests.open} open${oldest}`;
};
</script>

<template>
    <Head title="Repos" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Repositories</h1>
                    <p class="text-sm text-muted mt-1">
                        <template v-if="overview.organisation">GitHub organisation {{ overview.organisation }}</template>
                        <template v-else>Builds, deploys, pull requests and security alerts from GitHub</template>
                    </p>
                </div>
                <div v-if="overview.connected" class="repos-status">
                    <span v-if="sync.last_success_at" :class="{ 'text-warn': unreachable || sync.rate_limited_until }">
                        Last synced {{ formatTime(sync.last_success_at) }}
                        <template v-if="unreachable || sync.rate_limited_until">· {{ formatRelative(sync.last_success_at) }}</template>
                    </span>
                    <span class="repos-status__state">
                        <span class="repos-dot" :class="overview.enabled ? 'repos-dot--ok' : 'repos-dot--off'" />
                        {{ overview.enabled ? 'GitHub connected' : 'Sync off' }}
                    </span>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-4">
                <div v-if="!overview.connected" class="repos-card repos-empty">
                    <p class="repos-empty__title">Connect GitHub to see your repositories</p>
                    <p>An organisation owner installs a read-only GitHub App, then you add its details in Settings.</p>
                    <Link v-if="can.updateSystemSettings" :href="route('settings.index', { tab: 'connections' })" class="repos-button repos-button--primary">Open GitHub settings</Link>
                </div>

                <template v-else>
                    <div v-if="!overview.enabled" class="repos-banner" role="status">
                        GitHub sync is off, so nothing new is read.
                        <template v-if="can.updateSystemSettings">Turn on "Sync GitHub data" in <Link :href="route('settings.index', { tab: 'connections' })" class="underline">Settings → Connections</Link>.</template>
                    </div>

                    <div v-if="sync.rate_limited_until" class="repos-banner" role="status">
                        GitHub's hourly request limit was reached. Sync resumes at {{ formatTime(sync.rate_limited_until) }}.
                        <template v-if="sync.last_success_at">Data shown is from {{ formatTime(sync.last_success_at) }}.</template>
                    </div>
                    <div v-else-if="unreachable" class="repos-banner" role="status">
                        GitHub didn't respond to the last {{ sync.consecutive_failures === 1 ? 'sync' : `${sync.consecutive_failures} syncs` }}.
                        <template v-if="sync.last_success_at">Showing data from {{ formatTime(sync.last_success_at) }}.</template>
                        Outages and the Ops Board are not affected. WatchTowerX keeps retrying.
                        <span v-if="sync.error" class="repos-banner__detail">{{ sync.error }}</span>
                    </div>

                    <div v-if="firstSyncRunning" class="repos-card space-y-3">
                        <p class="repos-empty__title">Reading {{ overview.organisation || 'the organisation' }} for the first time</p>
                        <template v-if="sync.progress">
                            <div
                                class="repos-progress"
                                role="progressbar"
                                :aria-valuenow="sync.progress.done"
                                aria-valuemin="0"
                                :aria-valuemax="sync.progress.total"
                                aria-label="Repositories synced"
                            >
                                <div class="repos-progress__bar" :style="{ width: `${(sync.progress.done / Math.max(sync.progress.total, 1)) * 100}%` }" />
                            </div>
                            <p class="text-sm text-muted">{{ sync.progress.done }} of {{ sync.progress.total }} repositories synced. Pull requests and alerts follow the repo list.</p>
                        </template>
                        <p v-else class="text-sm text-muted">The first sync starts with the next scheduled run of github:sync.</p>
                    </div>

                    <ul v-if="sync.last_success_at || repositories.length" class="repos-tiles" aria-label="Summary">
                        <li class="repos-tile">
                            <span class="repos-tile__label">Repositories</span>
                            <span class="repos-tile__value">{{ summary.repositories }}</span>
                            <button type="button" class="repos-tile__button" :aria-pressed="filters.filter === ''" @click="setFilter('')">Show all</button>
                        </li>
                        <li class="repos-tile" :class="{ 'repos-tile--critical': summary.failing_builds }">
                            <span class="repos-tile__label">Failing builds</span>
                            <span class="repos-tile__value">{{ summary.failing_builds }}</span>
                            <button type="button" class="repos-tile__button" :aria-pressed="filters.filter === 'failing'" @click="setFilter('failing')">Show failing</button>
                        </li>
                        <li v-if="overview.security" class="repos-tile" :class="{ 'repos-tile--critical': summary.critical_alerts }">
                            <span class="repos-tile__label">Critical alerts</span>
                            <span class="repos-tile__value">{{ summary.critical_alerts }}</span>
                            <button type="button" class="repos-tile__button" :aria-pressed="filters.filter === 'critical'" @click="setFilter('critical')">Show critical</button>
                        </li>
                        <li class="repos-tile" :class="{ 'repos-tile--warn': summary.stale_pull_requests }">
                            <span class="repos-tile__label">Open pull requests</span>
                            <span class="repos-tile__value">{{ summary.open_pull_requests }}</span>
                            <span v-if="summary.stale_pull_requests" class="repos-tile__note">{{ summary.stale_pull_requests }} {{ summary.stale_pull_requests === 1 ? 'repo has' : 'repos have' }} stale ones</span>
                            <button type="button" class="repos-tile__button" :aria-pressed="filters.filter === 'stale'" @click="setFilter('stale')">Show stale</button>
                        </li>
                        <li class="repos-tile">
                            <span class="repos-tile__label">Deploys this week</span>
                            <span class="repos-tile__value">{{ summary.deploys_this_week }}</span>
                        </li>
                    </ul>

                    <form v-if="sync.last_success_at || repositories.length || filtered" class="repos-filters" role="search" @submit.prevent="applyFilters">
                        <div class="repos-chips" role="group" aria-label="Show">
                            <button
                                v-for="option in FILTERS"
                                :key="option.value"
                                type="button"
                                class="repos-chip"
                                :class="{ 'repos-chip--active': filters.filter === option.value }"
                                :aria-pressed="filters.filter === option.value"
                                @click="setFilter(option.value)"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <label class="repos-field">
                            <span class="sr-only">Linked site</span>
                            <select v-model="filters.site" @change="applyFilters">
                                <option value="">All sites</option>
                                <option v-for="site in overview.sites" :key="site.id" :value="site.id">{{ site.name }}</option>
                            </select>
                        </label>
                        <label class="repos-field repos-field--search">
                            <span class="sr-only">Search repositories</span>
                            <input v-model="filters.q" type="search" maxlength="100" placeholder="Search repositories" @input="searchChanged">
                        </label>
                        <label class="repos-check">
                            <input v-model="filters.archived" type="checkbox" @change="applyFilters">
                            Show archived
                        </label>
                    </form>

                    <div v-if="filtered && !repositories.length" class="repos-card repos-empty">
                        <span v-if="emptyState.good" class="repos-dot repos-dot--up repos-dot--glow" aria-hidden="true" />
                        <p class="repos-empty__title">{{ emptyState.title }}</p>
                        <p>{{ emptyState.text }}</p>
                        <button type="button" class="repos-button" @click="clearFilters">Clear filter</button>
                    </div>

                    <div v-else-if="sync.last_success_at || repositories.length" class="repos-card repos-table-wrap">
                        <table class="repos-table">
                            <caption class="sr-only">Repositories</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Repository</th>
                                    <th scope="col">Linked site</th>
                                    <th scope="col">CI on default branch</th>
                                    <th scope="col">Last deploy</th>
                                    <th scope="col">Pull requests</th>
                                    <th v-if="overview.security" scope="col">Security</th>
                                    <th scope="col"><span class="sr-only">Links</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="repository in repositories"
                                    :key="repository.id"
                                    class="repos-row"
                                    :class="{ 'repos-row--selected': selected?.id === repository.id }"
                                    @click="openRepository(repository)"
                                >
                                    <td>
                                        <button type="button" class="repos-name" @click.stop="openRepository(repository)">{{ repository.name }}</button><span v-if="repository.archived" class="repos-pill repos-pill--archived">archived</span>
                                        <span class="repos-meta">
                                            <span class="repos-pill">{{ repository.visibility }}</span>
                                            {{ repository.default_branch }}<template v-if="repository.pushed_at"> · pushed {{ formatRelative(repository.pushed_at) }}</template>
                                        </span>
                                    </td>
                                    <td>
                                        <template v-if="repository.sites.length">
                                            <span v-for="site in repository.sites" :key="site.id" class="repos-site">
                                                <span class="repos-dot" :class="`repos-dot--${site.state}`" />
                                                <Link v-if="can.viewMonitoredSites" :href="route('monitored-sites.show', site.id)" class="repos-site__link" @click.stop>{{ site.name }}</Link>
                                                <template v-else>{{ site.name }}</template>
                                                <span class="sr-only">({{ site.state }})</span>
                                            </span>
                                        </template>
                                        <span v-else class="text-muted">Not linked</span>
                                    </td>
                                    <td>
                                        <span :class="`repos-tone--${ciState(repository.ci).tone}`">{{ ciState(repository.ci).text }}</span>
                                        <span v-if="repository.ci" class="repos-meta">{{ repository.ci.workflow }} #{{ repository.ci.number }} · {{ formatRelative(repository.ci.completed_at ?? repository.ci.started_at) }}</span>
                                    </td>
                                    <td>
                                        <template v-if="repository.last_deploy">
                                            <span class="repos-mono repos-deploy-name" :title="deployLabel(repository.last_deploy)">{{ deployLabel(repository.last_deploy) }}</span>
                                            <span class="repos-meta" :title="formatDateTime(repository.last_deploy.deployed_at)">
                                                {{ DEPLOY_SOURCES[repository.last_deploy.source] }}<template v-if="repository.last_deploy.environment"> to {{ repository.last_deploy.environment }}</template> · {{ formatRelative(repository.last_deploy.deployed_at) }}
                                            </span>
                                        </template>
                                        <span v-else class="text-muted">None yet</span>
                                    </td>
                                    <td>
                                        <span :class="{ 'text-muted': !repository.pull_requests.open }">{{ pullRequestText(repository.pull_requests) }}</span>
                                        <span v-if="repository.pull_requests.stale" class="repos-meta repos-tone--warn">{{ repository.pull_requests.stale }} stale</span>
                                    </td>
                                    <td v-if="overview.security">
                                        <template v-if="repository.security">
                                            <span v-if="repository.security.critical" class="repos-count repos-count--critical">{{ repository.security.critical }} critical</span>
                                            <span v-if="repository.security.high" class="repos-count repos-count--warn">{{ repository.security.high }} high</span>
                                            <span v-if="!repository.security.critical && !repository.security.high" class="text-muted">None critical or high</span>
                                        </template>
                                        <span v-else class="text-muted">—</span>
                                    </td>
                                    <td class="text-right">
                                        <a :href="repository.html_url" target="_blank" rel="noopener noreferrer" class="repos-link" @click.stop>Open in GitHub ↗<span class="sr-only"> ({{ repository.full_name }})</span></a>
                                    </td>
                                </tr>
                                <tr v-if="!repositories.length">
                                    <td :colspan="overview.security ? 7 : 6" class="repos-empty-row">No repositories yet. The GitHub App may not be installed on any repository.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </div>
        </div>

        <SidePanel
            :open="selected !== null"
            :title="selected?.name ?? ''"
            :eyebrow="selected ? (overview.organisation || selected.full_name.split('/')[0]) : ''"
            close-label="Close repository"
            wide
            @close="closeRepository"
        >
            <template v-if="selected" #badges>
                <span class="repos-pill">{{ selected.visibility }}</span>
                <span v-if="selected.ci?.failing" class="repos-count repos-count--critical">CI failing</span>
                <template v-if="selected.security">
                    <span v-if="selected.security.critical" class="repos-count repos-count--critical">{{ selected.security.critical }} critical</span>
                    <span v-if="selected.security.high" class="repos-count repos-count--warn">{{ selected.security.high }} high</span>
                </template>
            </template>

            <template v-if="selected">
                <p v-if="loadingDetail" class="text-muted text-sm" role="status">Loading the repository…</p>
                <p v-else-if="detailError" class="repos-banner" role="alert">{{ detailError }}</p>

                <template v-else-if="detail">
                    <div v-for="outage in detail.outages" :key="outage.site" class="repos-outage" role="status">
                        <p class="font-semibold">{{ deployVerb(outage.deploy.source) }} {{ outage.minutes_before }} min before {{ outage.site }} went down</p>
                        <p class="text-sm">
                            <span class="repos-mono">{{ deployLabel(outage.deploy) }}</span> at {{ formatTime(outage.deploy.deployed_at) }};
                            down since {{ formatTime(outage.down_at) }}.
                        </p>
                    </div>

                    <dl class="repos-facts">
                        <dt>Linked site</dt>
                        <dd>
                            <template v-if="detail.sites.length">
                                <span v-for="site in detail.sites" :key="site.id" class="repos-site">
                                    <span class="repos-dot" :class="`repos-dot--${site.state}`" /><Link v-if="can.viewMonitoredSites" :href="route('monitored-sites.show', site.id)" class="repos-site__link">{{ site.name }}</Link><template v-else>{{ site.name }}</template><span class="sr-only"> ({{ site.state }})</span>
                                </span>
                            </template>
                            <span v-else class="text-muted">Not linked</span>
                        </dd>
                        <dt>Default branch</dt>
                        <dd class="repos-mono">{{ detail.default_branch }}</dd>
                        <dt>Deploy signal</dt>
                        <dd>{{ DEPLOY_SIGNALS[detail.deploy_signal] ?? detail.deploy_signal }}</dd>
                        <dt>Last push</dt>
                        <dd>{{ detail.pushed_at ? formatDateTime(detail.pushed_at) : '—' }}</dd>
                        <dt>Synced</dt>
                        <dd>{{ detail.synced_at ? formatRelative(detail.synced_at) : 'Not yet' }}</dd>
                    </dl>

                    <AppTabs v-model="repoTab" :tabs="repoTabs" label="Repository activity">
                    <template #builds>
                        <p class="repos-meta">Workflow runs on {{ detail.default_branch }}</p>
                        <p v-if="detail.failing_since" class="text-sm repos-tone--critical">Failing since {{ formatDateTime(detail.failing_since) }}</p>
                        <ol v-if="detail.runs.length" class="repos-list">
                            <li v-for="run in detail.runs" :key="`${run.workflow}-${run.number}`">
                                <span :class="`repos-tone--${ciState(run).tone}`">{{ ciState(run).text }}</span>
                                <a :href="run.html_url" target="_blank" rel="noopener noreferrer" class="repos-link">{{ run.workflow }} #{{ run.number }}</a>
                                <span class="repos-list__title">{{ run.title }}</span>
                                <span class="repos-meta">{{ formatRelative(run.completed_at ?? run.started_at) }}</span>
                            </li>
                        </ol>
                        <p v-else class="text-muted text-sm">No runs on the default branch yet.</p>
                    </template>

                    <template #deploys>
                        <ol v-if="detail.deploys.length" class="repos-list">
                            <li v-for="deploy in detail.deploys" :key="`${deploy.source}-${deploy.deployed_at}-${deploy.name}`">
                                <component :is="deploy.html_url ? 'a' : 'span'" :href="deploy.html_url" target="_blank" rel="noopener noreferrer" class="repos-mono" :class="{ 'repos-link': deploy.html_url }">{{ deployLabel(deploy) }}</component>
                                <span class="repos-list__title">{{ DEPLOY_SOURCES[deploy.source] }}<template v-if="deploy.environment"> to {{ deploy.environment }}</template><template v-if="deploy.actor"> · by {{ deploy.actor }}</template></span>
                                <span class="repos-meta" :title="formatDateTime(deploy.deployed_at)">{{ formatRelative(deploy.deployed_at) }}</span>
                            </li>
                        </ol>
                        <p v-else class="text-muted text-sm">No deploys recorded yet.</p>
                    </template>

                    <template #pulls>
                        <ol v-if="detail.pull_requests.length" class="repos-list">
                            <li v-for="pull in detail.pull_requests" :key="pull.number">
                                <a :href="pull.html_url" target="_blank" rel="noopener noreferrer" class="repos-link">#{{ pull.number }}</a>
                                <span class="repos-list__title">{{ pull.title }}<span v-if="pull.draft" class="repos-pill repos-pill--archived">draft</span></span>
                                <span class="repos-meta">
                                    {{ pull.author ?? 'unknown' }} · opened {{ formatRelative(pull.opened_at) }}
                                    <template v-if="REVIEW_STATES[pull.review_state]"> · <span :class="`repos-tone--${REVIEW_STATES[pull.review_state].tone}`">{{ REVIEW_STATES[pull.review_state].text }}</span></template>
                                    <template v-if="pull.stale"> · <span class="repos-tone--warn">stale</span></template>
                                </span>
                            </li>
                        </ol>
                        <p v-else class="text-muted text-sm">No open pull requests.</p>
                    </template>

                    <template v-if="detail.security" #security>
                        <table v-if="Object.keys(detail.security).length" class="repos-alerts">
                            <thead>
                                <tr><th scope="col">Tool</th><th scope="col">Critical</th><th scope="col">High</th><th scope="col">Medium</th><th scope="col">Low</th></tr>
                            </thead>
                            <tbody>
                                <tr v-for="(counts, tool) in detail.security" :key="tool">
                                    <th scope="row">{{ ALERT_TOOLS[tool] ?? tool }}</th>
                                    <td :class="{ 'repos-tone--critical': counts.critical }">{{ counts.critical }}</td>
                                    <td :class="{ 'repos-tone--warn': counts.high }">{{ counts.high }}</td>
                                    <td>{{ counts.medium }}</td>
                                    <td>{{ counts.low }}</td>
                                </tr>
                            </tbody>
                        </table>
                        <p v-else class="text-muted text-sm">No alert counts synced yet.</p>
                        <p class="repos-meta">Counts only; details stay in GitHub.</p>
                    </template>
                    </AppTabs>
                </template>
            </template>

            <template v-if="selected" #footer>
                <button type="button" class="repos-button" @click="copyName">{{ copied ? 'Copied' : 'Copy name' }}</button>
                <a :href="selected.html_url" target="_blank" rel="noopener noreferrer" class="repos-button repos-button--primary">Open in GitHub ↗</a>
            </template>
        </SidePanel>
    </AuthenticatedLayout>
</template>

<style scoped>
.repos-card {
    padding: 1.25rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.repos-empty {
    display: grid;
    justify-items: center;
    gap: 0.5rem;
    padding: 2rem 1rem;
    color: var(--text-muted);
    text-align: center;
}

.repos-empty__title {
    color: var(--text-primary);
    font-size: 0.9375rem;
    font-weight: 600;
}

.repos-status {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
    color: var(--text-muted);
    font-size: 0.8125rem;
}

.repos-status__state {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
}

.repos-dot {
    width: 0.5625rem;
    height: 0.5625rem;
    border-radius: 999px;
    flex: none;
}

.repos-dot--ok,
.repos-dot--up { background: var(--status-success); }
.repos-dot--off,
.repos-dot--paused { background: var(--text-muted); }
.repos-dot--down { background: var(--status-error); }

.repos-dot--glow {
    width: 0.875rem;
    height: 0.875rem;
    box-shadow: 0 0 7px color-mix(in srgb, var(--status-success) 60%, transparent);
}

.repos-filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}

.repos-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 0.375rem;
}

.repos-chip {
    min-height: 2rem;
    padding: 0 0.75rem;
    border-radius: 999px;
    border: 1px solid var(--border-primary);
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.8125rem;
    font-weight: 500;
}

.repos-chip:hover { border-color: var(--text-accent); }

.repos-chip--active {
    border-color: var(--text-accent);
    color: var(--text-primary);
    box-shadow: inset 0 0 0 1px var(--text-accent);
}

.repos-field select,
.repos-field input {
    min-height: 2rem;
    padding: 0.25rem 0.625rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background-color: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.8125rem;
}

.repos-field select { padding-right: 2rem; }
.repos-field--search { flex: 1 1 14rem; }
.repos-field--search input { width: 100%; }

.repos-check {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.repos-pill--archived {
    margin-left: 0.375rem;
    color: var(--text-muted);
    font-weight: 400;
}

.repos-tiles {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr));
    gap: 0.75rem;
    padding: 0;
    list-style: none;
}

.repos-tile {
    display: grid;
    align-content: start;
    gap: 0.125rem;
    padding: 0.875rem 1rem;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.repos-tile--critical { border-color: color-mix(in srgb, var(--status-error) 55%, transparent); }
.repos-tile--warn { border-color: color-mix(in srgb, var(--status-warning) 55%, transparent); }

.repos-tile__label {
    color: var(--text-muted);
    font-size: 0.75rem;
}

.repos-tile__value {
    color: var(--text-primary);
    font-size: 1.5rem;
    font-weight: 600;
}

.repos-tile--critical .repos-tile__value { color: var(--status-error); }

/* Tiles that filter the list: the button's click area covers the tile. */
.repos-tile:has(.repos-tile__button) { position: relative; }
.repos-tile:has(.repos-tile__button):hover { border-color: var(--text-muted); }
.repos-tile:has(.repos-tile__button[aria-pressed="true"]) { border-color: var(--text-accent); }

.repos-tile__button {
    justify-self: start;
    margin-top: 0.25rem;
    padding: 0;
    background: none;
    border: 0;
    color: var(--text-accent);
    font-size: 0.75rem;
    font-weight: 600;
    cursor: pointer;
}

.repos-tile__button::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: 10px;
}

.repos-tile__button:focus-visible { outline: none; }

.repos-tile__button:focus-visible::after {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.repos-tile__note {
    color: var(--status-warning);
    font-size: 0.75rem;
}

.repos-table-wrap {
    padding: 0;
    overflow-x: auto;
}

.repos-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.repos-table th {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--border-primary);
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 500;
    text-align: left;
    white-space: nowrap;
}

.repos-table td {
    padding: 0.75rem 1rem;
    border-bottom: 1px solid var(--border-secondary);
    color: var(--text-primary);
    vertical-align: top;
}

.repos-name {
    padding: 0;
    background: none;
    border: 0;
    color: inherit;
    font-weight: 600;
    text-align: left;
    cursor: pointer;
}

.repos-name:hover { text-decoration: underline; }

.repos-site__link {
    color: inherit;
    text-decoration: underline;
    text-decoration-color: var(--border-primary);
    text-underline-offset: 2px;
}

.repos-site__link:hover { text-decoration-color: currentColor; }
.repos-row { cursor: pointer; }
.repos-row:hover td,
.repos-row--selected td { background: var(--surface-subtle); }











.repos-outage {
    padding: 0.75rem 1rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--status-warning) 55%, transparent);
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--text-primary);
}

.repos-facts {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: 0.375rem 1rem;
    margin: 0;
    font-size: 0.875rem;
}

.repos-facts dt { color: var(--text-muted); }
.repos-facts dd { margin: 0; color: var(--text-primary); }

.repos-list {
    display: grid;
    gap: 0.625rem;
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: 0.875rem;
}

.repos-list li {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.25rem 0.5rem;
}

.repos-list__title {
    flex: 1 1 10rem;
    min-width: 0;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.repos-alerts {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.8125rem;
}

.repos-alerts th,
.repos-alerts td {
    padding: 0.375rem 0.5rem;
    border-bottom: 1px solid var(--border-secondary);
    text-align: left;
}

.repos-alerts thead th {
    color: var(--text-muted);
    font-weight: 500;
}

.repos-meta {
    display: block;
    margin-top: 0.125rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.repos-mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.8125rem;
}
/* Deploy titles can be a whole pull request title: one line, cut, full text on hover. */
.repos-deploy-name {
    display: block;
    max-width: 18rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.repos-pill {
    display: inline-block;
    margin-right: 0.25rem;
    padding: 0 6px;
    border-radius: 999px;
    border: 1px solid var(--border-primary);
    font-size: 0.6875rem;
    text-transform: capitalize;
}

.repos-site {
    display: flex;
    align-items: center;
    gap: 0.375rem;
}

.repos-count {
    display: inline-block;
    margin: 0 0.25rem 0.25rem 0;
    padding: 1px 8px;
    border-radius: 999px;
    font-size: 0.75rem;
    font-weight: 600;
}

.repos-count--critical {
    color: var(--status-error);
    background: color-mix(in srgb, var(--status-error) 15%, transparent);
}

.repos-count--warn {
    color: var(--status-warning);
    background: color-mix(in srgb, var(--status-warning) 15%, transparent);
}

.repos-tone--ok { color: var(--status-success); }
.repos-tone--critical { color: var(--status-error); }
.repos-tone--warn { color: var(--status-warning); }
.repos-tone--info { color: var(--text-accent); }
.repos-tone--muted { color: var(--text-muted); }

.repos-link {
    color: var(--text-accent);
    font-size: 0.8125rem;
    font-weight: 500;
    white-space: nowrap;
}

.repos-link:hover { text-decoration: underline; }

.repos-empty-row {
    padding: 1.5rem 1rem;
    color: var(--text-muted);
    text-align: center;
}

.repos-banner {
    padding: 0.75rem 1rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--status-warning) 55%, transparent);
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--text-primary);
    font-size: 0.875rem;
}

.repos-banner__detail {
    display: block;
    margin-top: 0.25rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.repos-button {
    display: inline-flex;
    align-items: center;
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background: var(--surface-subtle);
    color: var(--text-primary);
    font-size: 0.8125rem;
    font-weight: 600;
}

.repos-button--primary {
    border-color: transparent;
    background: var(--btn-primary-bg, #047857);
    color: var(--btn-primary-text, #ecfdf5);
}

.repos-progress {
    height: 0.5rem;
    border-radius: 999px;
    background: var(--surface-subtle);
    overflow: hidden;
}

.repos-progress__bar {
    height: 100%;
    background: var(--status-success);
}

.text-warn { color: var(--status-warning); }
</style>
