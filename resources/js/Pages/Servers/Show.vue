<script setup>
import PageHeader from '@/Components/PageHeader.vue';
import AppTabs from '@/Components/AppTabs.vue';
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { useResourceLevels } from '@/composables/useResourceLevels.js';
import { severityBadge } from '@/composables/usePackageAdvisories.js';
import SecurityFindingsPanel from '@/Components/Security/SecurityFindingsPanel.vue';

const { formatDate: formatDay, formatDateTime, formatRelative } = useDateTime();
const { meters } = useResourceLevels();

const props = defineProps({
    server: { type: Object, required: true },
    reportedStacks: { type: Array, default: () => [] },
    // What the BeaconX agents report per server field: { reported, values, differs }.
    reportedSpecs: { type: Object, default: () => ({}) },
    // The newest BeaconX report from any of the server's apps: { cpu, ram, disk, reported_at, stale }.
    latestMetrics: { type: Object, default: null },
    // The host's pending OS updates and reboot, from its newest BeaconX 9.3+ report: { reboot_required, pending, security, checked_at, reported_at, system }.
    osUpdates: { type: Object, default: null },
    // Every active app's cron jobs, those that need attention first.
    cronJobs: { type: Array, default: () => [] },
    // The active apps' packages that security advisories affect, worst first, and how many apps report packages.
    packageAdvisories: { type: Object, default: () => ({ reporting_sites: 0, vulnerable: [] }) },
    // Open security findings of the server and its sites, worst first, with a grade (SecurityPanelService).
    securityFindings: { type: Object, default: null },
    // The latest alerts of the server's apps, newest first.
    recentAlerts: { type: Array, default: () => [] },
    // Active apps on no server whose agent reports this server's hostname.
    suggestedSystems: { type: Array, default: () => [] },
});

const assigning = ref(null);
const assign = (system) => {
    assigning.value = system.id;
    router.patch(route('servers.assign-system', [props.server.id, system.id]), {}, {
        preserveScroll: true,
        onFinish: () => { assigning.value = null; },
    });
};

const PROBLEM_TEXT = { failed: 'Failed', interrupted: 'Interrupted', overdue: 'Overdue' };
const cronState = (job) => {
    if (job.problem === 'failed' && job.exit_code !== null) return `Failed (exit ${job.exit_code})`;
    return PROBLEM_TEXT[job.problem] ?? (job.status === 'running' ? 'Running' : 'OK');
};
const cronProblems = computed(() => props.cronJobs.filter((job) => job.problem).length);
// Counts not refreshed by apt or dnf for this long are likely out of date.
const OS_UPDATES_STALE_DAYS = 7;
const osUpdatesStale = computed(() => Boolean(props.osUpdates?.checked_at)
    && Date.now() - new Date(props.osUpdates.checked_at).getTime() > OS_UPDATES_STALE_DAYS * 86400000);
const ALERT_TONE = { Critical: 'text-red-400', Warning: 'text-amber-400', Info: 'text-muted' };

const can = computed(() => usePage().props.auth.user.can ?? {});

const formatDate = (value) => formatDay(value);

// The reported stack, each version with its rating from the synced release lines.
const stackParts = (stack) => [
    { label: 'PHP', value: stack.php, rating: stack.ratings?.php },
    { label: 'Laravel', value: stack.laravel, rating: stack.ratings?.laravel },
    { label: 'DB', value: [stack.database, stack.database_version].filter(Boolean).join(' '), rating: stack.ratings?.database },
    { label: 'cache', value: [stack.cache, stack.cache_version].filter(Boolean).join(' '), rating: stack.ratings?.cache },
    { label: 'BeaconX', value: stack.beaconx, rating: stack.ratings?.beaconx },
].filter((part) => part.value);

const AMBER = 'bg-amber-500/15 text-amber-300';
// Current and unknown versions stay quiet; only something to act on gets a badge.
const versionBadge = (rating) => {
    if (!rating) return null;
    if (rating.status === 'eol') return { text: 'end of life', tone: 'bg-red-500/15 text-red-300' };
    if (rating.eol_soon) return { text: `EOL ${formatDate(rating.eol_on)}`, tone: AMBER };
    if (rating.status === 'security_only') return { text: 'security fixes only', tone: AMBER };
    if (rating.status === 'outdated') return { text: `${rating.latest} available`, tone: AMBER };
    return null;
};
const versionTitle = (rating) => [
    rating.latest && `Newest: ${rating.latest}`,
    rating.support_ends_on && `Bug fixes until ${formatDate(rating.support_ends_on)}`,
    rating.eol_on && `Security fixes until ${formatDate(rating.eol_on)}`,
].filter(Boolean).join(' · ');
const show = (value, suffix = '') => (value === null || value === undefined || value === '' ? '—' : `${value}${suffix}`);

const sections = computed(() => [
    {
        title: 'Identity & Access',
        rows: [
            ['Hostname', show(props.server.hostname)],
            ['IP addresses', (props.server.ip_addresses ?? []).join(', ') || '—'],
            ['Environment', show(props.server.env_type)],
            ['Status', props.server.is_active ? 'Active' : 'Inactive'],
        ],
    },
    {
        title: 'Hosting',
        rows: [
            ['Provider', show(props.server.isp?.name)],
            ['Location', show(props.server.location)],
            ['Plan / contract', show(props.server.plan_reference)],
            ['Monthly cost', show(props.server.monthly_cost)],
        ],
    },
    {
        title: 'Specs',
        rows: [
            ['CPU', show(props.server.cpu_cores, ' cores'), ['cpu_cores']],
            ['RAM', show(props.server.ram_gb, ' GB'), ['ram_gb']],
            ['Disk', show(props.server.disk_gb, ' GB'), ['disk_gb']],
            ['OS', [props.server.os, props.server.os_version].filter(Boolean).join(' ') || '—', ['os', 'os_version']],
        ],
    },
    {
        title: 'Tech Stack',
        rows: [
            ['Web server', show(props.server.web_server)],
            ['PHP', show(props.server.php_version), ['php_version']],
            ['Database', show(props.server.database), ['database']],
            ['Other', show(props.server.tech_notes)],
        ],
    },
    {
        title: 'Ownership & Lifecycle',
        rows: [
            ['Owner', show(props.server.owner)],
            ['Contact', show(props.server.owner_contact)],
            ['Purchased', formatDate(props.server.purchased_at)],
            ['Renewal', formatDate(props.server.renewal_at)],
            ['End of life', formatDate(props.server.end_of_life_at)],
        ],
    },
]);

const UNITS = { cpu_cores: ' cores', ram_gb: ' GB', disk_gb: ' GB' };
// What BeaconX reports for a row's fields, or null when no agent reports them.
const reportedFor = (fields = []) => {
    const specs = fields.map((field) => [field, props.reportedSpecs[field]]).filter(([, spec]) => spec);
    if (!specs.length) return null;

    const disputed = specs.filter(([, spec]) => spec.reported === null);
    const text = disputed.length
        ? `sites differ: ${disputed.flatMap(([, spec]) => spec.values).join(', ')}`
        : specs.map(([field, spec]) => `${spec.reported}${UNITS[field] ?? ''}`).join(' ');

    return {
        text,
        differing: specs.filter(([, spec]) => spec.differs).map(([field]) => field),
        // The OS version and database carry a rating against their release line.
        rating: specs.map(([, spec]) => spec.rating).find(Boolean) ?? null,
    };
};
const differingFields = computed(() => Object.keys(props.reportedSpecs).filter((field) => props.reportedSpecs[field].differs));

const applying = ref(false);
const applyReported = (fields) => {
    applying.value = true;
    router.patch(route('servers.apply-reported-specs', props.server.id), { fields }, {
        preserveScroll: true,
        onFinish: () => { applying.value = false; },
    });
};

// The page's sections as tabs; counts flag what needs a look.
const tab = ref('overview');
const tabs = computed(() => [
    { key: 'overview', label: 'Overview' },
    { key: 'sites', label: 'Sites', count: props.server.monitored_systems.length },
    { key: 'alerts', label: 'Alerts', count: props.recentAlerts.length },
    {
        key: 'security',
        label: 'Security',
        count: (props.securityFindings?.counts?.critical ?? 0) + (props.securityFindings?.counts?.high ?? 0),
        countTone: 'error',
        countLabel: 'critical or high findings',
    },
    {
        key: 'updates',
        label: 'Updates',
        count: props.packageAdvisories.vulnerable.length,
        countTone: 'error',
        countLabel: 'vulnerable packages',
    },
    { key: 'cron', label: 'Cron jobs', count: cronProblems.value, countTone: 'warning', countLabel: 'need attention' },
    { key: 'agent', label: 'BeaconX' },
]);

const statusClass = (site) => {
    if (!site.is_active) return 'text-muted';
    return site.is_online ? 'text-green-400' : 'text-red-400';
};
</script>

<template>
    <Head :title="server.name" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader>
                <template #title>{{ server.name }}</template>
                <template #subtitle>{{ server.hostname || 'Server' }}</template>
                <template #actions>
                    <SecondaryButton :href="route('servers.index')">All servers</SecondaryButton>
                    <PrimaryButton v-if="can.manageServers" :href="route('servers.edit', server.id)">Edit</PrimaryButton>
                </template>
            </PageHeader>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <AppTabs v-model="tab" :tabs="tabs" label="Server" sync-hash>
                    <template #overview>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                            <div v-for="section in sections" :key="section.title" class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <div class="flex items-center justify-between gap-2 mb-3">
                                    <h3 class="text-xs font-medium text-muted uppercase tracking-wider">{{ section.title }}</h3>
                                    <button
                                        v-if="section.title === 'Specs' && can.manageServers && differingFields.length"
                                        type="button"
                                        class="text-xs text-amber-300 hover:text-amber-200 disabled:opacity-50"
                                        :disabled="applying"
                                        @click="applyReported(differingFields)"
                                    >Apply all from BeaconX</button>
                                </div>
                                <dl class="space-y-2 text-sm">
                                    <div v-for="[label, value, fields] in section.rows" :key="label" class="flex justify-between gap-4">
                                        <dt class="text-muted">{{ label }}</dt>
                                        <dd class="text-light text-right whitespace-pre-wrap break-words">
                                            {{ value }}
                                            <span v-if="reportedFor(fields)" class="block text-xs" :class="reportedFor(fields).differing.length ? 'text-amber-300' : 'text-muted'">
                                                BeaconX: {{ reportedFor(fields).text }}
                                                <span
                                                    v-if="versionBadge(reportedFor(fields).rating)"
                                                    class="ml-1 inline-block rounded px-1.5 py-px text-(length:--text-2xs) font-medium align-middle"
                                                    :class="versionBadge(reportedFor(fields).rating).tone"
                                                    :title="versionTitle(reportedFor(fields).rating)"
                                                >{{ versionBadge(reportedFor(fields).rating).text }}</span>
                                                <button
                                                    v-if="can.manageServers && reportedFor(fields).differing.length"
                                                    type="button"
                                                    class="ml-1 underline hover:text-amber-200 disabled:opacity-50"
                                                    :disabled="applying"
                                                    @click="applyReported(reportedFor(fields).differing)"
                                                >Apply</button>
                                            </span>
                                        </dd>
                                    </div>
                                </dl>
                            </div>
                            <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-1">Resources</h3>
                                <template v-if="latestMetrics">
                                    <p class="text-xs mb-3" :class="latestMetrics.stale ? 'text-amber-400' : 'text-muted'">Last report {{ formatRelative(latestMetrics.reported_at) }}</p>
                                    <dl class="space-y-2 text-sm">
                                        <div v-for="m in meters(latestMetrics)" :key="m.key" class="flex justify-between gap-4">
                                            <dt class="text-muted">{{ m.label }}</dt>
                                            <dd :class="{ 'text-amber-400': m.level === 'warn', 'text-red-400': m.level === 'critical', 'text-light': m.level === 'ok' }">{{ m.value === null ? '—' : `${m.value}%` }}</dd>
                                        </div>
                                    </dl>
                                </template>
                                <p v-else class="text-sm text-muted mt-2">No BeaconX reports from this server's sites yet.</p>
                            </div>
                            <div v-if="server.notes" class="md:col-span-2 bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-3">Notes</h3>
                                <p class="text-sm text-light whitespace-pre-wrap">{{ server.notes }}</p>
                            </div>
                        </div>
                    </template>
                    <template #sites>
                        <div class="grid grid-cols-1 gap-6 max-w-4xl">
                            <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-3">Hosted Sites ({{ server.monitored_systems.length }})</h3>
                                <ul v-if="server.monitored_systems.length" class="space-y-2">
                                    <li v-for="site in server.monitored_systems" :key="site.id" class="flex items-center justify-between text-sm">
                                        <Link :href="route('monitored-sites.show', site.id)" class="text-light hover:underline">{{ site.name }}</Link>
                                        <span :class="statusClass(site)">
                                            {{ site.is_active ? (site.is_online ? 'Up' : 'Down') : 'Inactive' }}<template v-if="site.is_active && site.enable_beaconx_monitoring && site.beacon_online === false"> · beacon silent</template>
                                        </span>
                                    </li>
                                </ul>
                                <p v-else class="text-sm text-muted">No sites are assigned to this server yet. Assign one from its edit page.</p>

                                <div v-if="suggestedSystems.length" class="mt-4 pt-4 border-t border-(--border-primary)">
                                    <h4 class="text-xs font-medium text-muted uppercase tracking-wider mb-1">Reporting this hostname</h4>
                                    <p class="text-xs text-muted mb-3">Their BeaconX agents run on {{ server.hostname }}, but they are on no server.</p>
                                    <ul class="space-y-2">
                                        <li v-for="system in suggestedSystems" :key="system.id" class="flex items-center justify-between gap-3 text-sm">
                                            <Link :href="route('monitored-sites.show', system.id)" class="text-light hover:underline">{{ system.name }}</Link>
                                            <button
                                                v-if="can.manageServers"
                                                type="button"
                                                class="text-primary hover:underline disabled:opacity-50"
                                                :disabled="assigning === system.id"
                                                @click="assign(system)"
                                            >Assign<span class="sr-only">{{ ` ${system.name} to ${server.name}` }}</span></button>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </template>
                    <template #alerts>
                        <div class="grid grid-cols-1 gap-6 max-w-4xl">
                            <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-3">Recent alerts</h3>
                                <ul v-if="recentAlerts.length" class="space-y-3">
                                    <li v-for="alert in recentAlerts" :key="alert.id" class="text-sm">
                                        <p class="text-light break-words"><span :class="ALERT_TONE[alert.alert_type] ?? 'text-muted'">{{ alert.alert_type }}</span> · {{ alert.message }}</p>
                                        <p class="text-xs text-muted">{{ alert.system?.name }} · {{ formatDateTime(alert.created_at) }}</p>
                                    </li>
                                </ul>
                                <p v-else class="text-sm text-muted">No alerts for this server's sites.</p>
                            </div>
                        </div>
                    </template>
                    <template #security>
                        <div class="max-w-4xl">
                            <SecurityFindingsPanel v-if="securityFindings" :security="securityFindings" context="server" />
                        </div>
                    </template>
                    <template #updates>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                            <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-1">OS updates</h3>
                                <template v-if="osUpdates">
                                    <p class="text-xs mb-3" :class="osUpdatesStale ? 'text-amber-400' : 'text-muted'">
                                        <template v-if="osUpdates.checked_at">Counted {{ formatRelative(osUpdates.checked_at) }}</template>
                                        <template v-else>Reported {{ formatRelative(osUpdates.reported_at) }}</template>
                                        by {{ osUpdates.system }}'s agent<template v-if="osUpdatesStale"> · may be out of date</template>
                                    </p>
                                    <dl class="space-y-2 text-sm">
                                        <div class="flex justify-between gap-4">
                                            <dt class="text-muted">Pending</dt>
                                            <dd :class="osUpdates.pending ? 'text-amber-400' : 'text-light'">{{ osUpdates.pending ?? '—' }}</dd>
                                        </div>
                                        <div class="flex justify-between gap-4">
                                            <dt class="text-muted">Security</dt>
                                            <dd :class="osUpdates.security ? 'text-red-400' : 'text-light'">{{ osUpdates.security ?? '—' }}</dd>
                                        </div>
                                        <div class="flex justify-between gap-4">
                                            <dt class="text-muted">Reboot</dt>
                                            <dd :class="osUpdates.reboot_required ? 'text-amber-400' : 'text-light'">
                                                {{ osUpdates.reboot_required === null ? '—' : (osUpdates.reboot_required ? 'Required' : 'Not needed') }}
                                            </dd>
                                        </div>
                                    </dl>
                                    <p v-if="osUpdates.pending === null" class="text-xs text-muted mt-3">
                                        Counts come from Ubuntu's update-notifier; on dnf systems set WATCHTOWER_CHECK_OS_UPDATES=true in the app's .env.
                                    </p>
                                </template>
                                <p v-else class="text-sm text-muted mt-2">Not reported yet. BeaconX 9.3+ reports pending updates and reboots.</p>
                            </div>
                            <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-1">Package advisories</h3>
                                <p class="text-xs mb-3" :class="packageAdvisories.vulnerable.length ? 'text-amber-400' : 'text-muted'">
                                    <template v-if="packageAdvisories.vulnerable.length">
                                        {{ packageAdvisories.vulnerable.length }} vulnerable {{ packageAdvisories.vulnerable.length === 1 ? 'package' : 'packages' }}
                                    </template>
                                    <template v-else-if="packageAdvisories.reporting_sites">No known advisories affect the installed Composer packages.</template>
                                    <template v-else>No packages reported. BeaconX 9.3+ reports each app's Composer packages.</template>
                                </p>
                                <ul v-if="packageAdvisories.vulnerable.length" class="space-y-3">
                                    <li v-for="pkg in packageAdvisories.vulnerable" :key="`${pkg.system.id}-${pkg.name}`" class="text-sm">
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="text-light font-mono truncate">{{ pkg.name }} <span class="text-muted">{{ pkg.version }}</span></span>
                                            <span class="inline-block rounded px-1.5 py-px text-(length:--text-2xs) font-medium" :class="severityBadge(pkg.severity).classes">{{ severityBadge(pkg.severity).label }}</span>
                                        </div>
                                        <p class="text-xs text-muted">
                                            <Link :href="route('monitored-sites.show', pkg.system.id)" class="hover:underline">{{ pkg.system.name }}</Link>
                                        </p>
                                        <ul class="mt-1 space-y-0.5 text-xs">
                                            <li v-for="advisory in pkg.advisories" :key="advisory.advisory_id">
                                                <a v-if="advisory.link" :href="advisory.link" target="_blank" rel="noopener noreferrer" class="text-light hover:underline">{{ advisory.title }}</a>
                                                <span v-else class="text-light">{{ advisory.title }}</span>
                                                <span v-if="advisory.cve" class="text-muted"> · {{ advisory.cve }}</span>
                                            </li>
                                        </ul>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    </template>
                    <template #cron>
                        <div class="grid grid-cols-1 gap-6 max-w-4xl">
                            <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-1">Cron jobs ({{ cronJobs.length }})</h3>
                                <p class="text-xs mb-3" :class="cronProblems ? 'text-amber-400' : 'text-muted'">
                                    {{ cronProblems ? `${cronProblems} ${cronProblems === 1 ? 'needs' : 'need'} attention` : 'As each app’s agent last reported them.' }}
                                </p>
                                <ul v-if="cronJobs.length" class="space-y-2">
                                    <li v-for="job in cronJobs" :key="job.id" class="text-sm">
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="text-light font-mono truncate">{{ job.name }}</span>
                                            <span :class="job.problem ? 'text-red-400' : 'text-green-400'">{{ cronState(job) }}</span>
                                        </div>
                                        <p class="text-xs text-muted">
                                            <Link :href="route('monitored-sites.show', job.system.id)" class="hover:underline">{{ job.system.name }}</Link>
                                            <template v-if="job.schedule"> · {{ job.schedule }}</template>
                                            <template v-if="job.last_success_at"> · last success {{ formatRelative(job.last_success_at) }}</template>
                                        </p>
                                    </li>
                                </ul>
                                <p v-else class="text-sm text-muted">No cron jobs reported. Wrap them with beaconx-cron to see them here.</p>
                            </div>
                        </div>
                    </template>
                    <template #agent>
                        <div class="grid grid-cols-1 gap-6 max-w-4xl">
                            <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
                                <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-1">Reported by BeaconX</h3>
                                <p class="text-xs text-muted mb-3">What the agents on this server's sites report (read-only).</p>
                                <div v-if="reportedStacks.length" class="space-y-3">
                                    <div v-for="stack in reportedStacks" :key="stack.system_id" class="text-sm">
                                        <p class="text-light font-medium">{{ stack.system }}</p>
                                        <p class="text-muted">
                                            <template v-for="(part, index) in stackParts(stack)" :key="part.label">
                                                <span v-if="index"> · </span>
                                                <span>{{ part.label }} {{ part.value }}</span>
                                                <span
                                                    v-if="versionBadge(part.rating)"
                                                    class="ml-1 inline-block rounded px-1.5 py-px text-(length:--text-2xs) font-medium align-middle"
                                                    :class="versionBadge(part.rating).tone"
                                                    :title="versionTitle(part.rating)"
                                                >{{ versionBadge(part.rating).text }}</span>
                                            </template>
                                        </p>
                                        <p v-if="stack.seen_at" class="text-xs text-muted">as of {{ formatDateTime(stack.seen_at) }}</p>
                                    </div>
                                </div>
                                <p v-else class="text-sm text-muted">No BeaconX agent on this server's sites has reported versions.</p>
                            </div>
                        </div>
                    </template>
                </AppTabs>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
