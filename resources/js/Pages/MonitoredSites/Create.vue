<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import SelectInput from '@/Components/SelectInput.vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormTabs from '@/Components/Form/FormTabs.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';

const props = defineProps({
    isps: Array,
    servers: { type: Array, default: () => [] },
    githubRepositories: { type: Array, default: () => [] },
});

const form = useForm({
    name: '',
    url: '',
    type: '',
    notes: '',
    resolv_application_slug: '',
    github_repository_id: '',
    is_active: true,
    verify_ssl: true,
    enable_beaconx_monitoring: false,
    http_checks_enabled: true,
    beacon_alerts_enabled: true,
    isp_id: '',
    server_id: '',
    resource_alert_thresholds: null,
    db_type: '',
});

useUnsavedChangesGuard(form);

const newThreshold = ref(null);
const thresholdsEnabled = ref(false);

const addThreshold = () => {
    const val = Number(newThreshold.value);
    if (!Number.isInteger(val) || val < 1 || val > 99) return;
    const current = form.resource_alert_thresholds ?? [];
    if (!current.includes(val)) {
        form.resource_alert_thresholds = [...current, val].sort((a, b) => a - b);
    }
    newThreshold.value = null;
};

const removeThreshold = (val) => {
    form.resource_alert_thresholds = (form.resource_alert_thresholds ?? []).filter(t => t !== val);
};

const toggleThresholdsEnabled = () => {
    thresholdsEnabled.value = !thresholdsEnabled.value;
    form.resource_alert_thresholds = thresholdsEnabled.value ? [50, 75, 90] : null;
};

// Each tab lists its fields, so a tab can flag errors on fields it hides.
const tabs = [
    {
        key: 'site',
        label: 'The site',
        fields: ['name', 'url', 'isp_id', 'server_id', 'type', 'notes', 'resolv_application_slug', 'github_repository_id', 'is_active', 'verify_ssl'],
    },
    {
        key: 'checks',
        label: 'How we check it',
        fields: ['http_checks_enabled', 'enable_beaconx_monitoring', 'beacon_alerts_enabled', 'resource_alert_thresholds'],
    },
    { key: 'beacon', label: 'BeaconX agent', fields: ['db_type'] },
];

const activeTab = ref('site');

const submit = () => {
    form.post(route('monitored-sites.store'));
};

const types = [
    { value: 'Production', label: 'Production' },
    { value: 'Staging', label: 'Staging' },
    { value: 'Development', label: 'Development' },
];

const dbTypes = [
    { value: 'mysql',   label: 'MySQL' },
    { value: 'mariadb', label: 'MariaDB' },
    { value: 'pgsql',   label: 'PostgreSQL' },
    { value: 'sqlsrv',  label: 'SQL Server (MSSQL)' },
];

</script>

<template>
    <Head title="Add Monitored Site" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Add Monitored Site</h1>
                    <p class="text-sm text-muted mt-1">Add a new website or service to monitor</p>
                </div>
                <Link :href="route('monitored-sites.index')">
                    <SecondaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        Back to Sites
                    </SecondaryButton>
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    <!-- Form (2/3 width): tabs flag their own errors, so none hides unseen -->
                    <div class="lg:col-span-2 min-w-0">
                        <form @submit.prevent="submit">
                            <FormTabs v-model="activeTab" :tabs="tabs" :errors="form.errors" label="Site settings" sync-hash>
                                <template #site>

                                <FormSection title="The site">
                                <div class="space-y-6">
                                    <div>
                                        <InputLabel for="name" value="Site Name" />
                                        <TextInput
                                            id="name"
                                            v-model="form.name"
                                            type="text"
                                            class="mt-1 block w-full"
                                            required
                                            autofocus
                                            placeholder="e.g., My Company Website"
                                        />
                                        <InputError class="mt-2" :message="form.errors.name" />
                                        <p class="mt-1 text-xs text-muted">A descriptive name for this monitored site</p>
                                    </div>

                                    <div>
                                        <InputLabel for="url" value="URL" />
                                        <TextInput
                                            id="url"
                                            v-model="form.url"
                                            type="url"
                                            class="mt-1 block w-full"
                                            required
                                            placeholder="https://example.com"
                                        />
                                        <InputError class="mt-2" :message="form.errors.url" />
                                        <p class="mt-1 text-xs text-muted">The full URL to monitor (must start with http:// or https://)</p>
                                    </div>

                                    <div>
                                        <InputLabel for="isp_id" value="ISP" />
                                        <SelectInput
                                            id="isp_id"
                                            v-model="form.isp_id"
                                            :options="isps.map(isp => ({ value: isp.id, label: isp.name }))"
                                            placeholder="Select an ISP..."
                                            class="mt-1 block w-full"
                                            required
                                        />
                                        <InputError class="mt-2" :message="form.errors.isp_id" />
                                        <p class="mt-1 text-xs text-muted">The ISP that hosts this monitored site</p>
                                    </div>
                                    <div>
                                        <InputLabel for="server_id" value="Server" />
                                        <SelectInput
                                            id="server_id"
                                            v-model="form.server_id"
                                            :options="[{ value: '', label: 'Not assigned' }, ...servers.map(server => ({ value: server.id, label: server.name }))]"
                                            placeholder="Not assigned"
                                            class="mt-1 block w-full"
                                        />
                                        <InputError class="mt-2" :message="form.errors.server_id" />
                                        <p class="mt-1 text-xs text-muted">The server this site is hosted on; down alerts for sites on one server are combined</p>
                                    </div>

                                    <div>
                                        <InputLabel for="type" value="Environment Type" />
                                        <SelectInput
                                            id="type"
                                            v-model="form.type"
                                            :options="types"
                                            placeholder="Select a type..."
                                            class="mt-1 block w-full"
                                        />
                                        <InputError class="mt-2" :message="form.errors.type" />
                                        <p class="mt-1 text-xs text-muted">Select the type of service being monitored</p>
                                    </div>

                                    <div>
                                        <InputLabel for="notes" value="Notes (Optional)" />
                                        <Textarea
                                            id="notes"
                                            v-model="form.notes"
                                            class="mt-1 block w-full"
                                            rows="3"
                                            placeholder="Additional notes about this site..."
                                        />
                                        <InputError class="mt-2" :message="form.errors.notes" />
                                        <p class="mt-1 text-xs text-muted">Optional notes or description for this monitored site</p>
                                    </div>

                                    <div>
                                        <InputLabel for="resolv_application_slug" value="Resolv Application Slug (Optional)" />
                                        <TextInput
                                            id="resolv_application_slug"
                                            v-model="form.resolv_application_slug"
                                            type="text"
                                            maxlength="100"
                                            class="mt-1 block w-full font-mono"
                                            placeholder="e.g. payments-api"
                                        />
                                        <InputError class="mt-2" :message="form.errors.resolv_application_slug" />
                                        <p class="mt-1 text-xs text-muted">Links this site to its Resolv application, for the Ops Board and outage tickets. Leave blank if it has none.</p>
                                    </div>

                                    <div v-if="githubRepositories.length">
                                        <InputLabel for="github_repository_id" value="GitHub Repository (Optional)" />
                                        <SelectInput
                                            id="github_repository_id"
                                            v-model="form.github_repository_id"
                                            :options="[{ value: '', label: 'Not linked' }, ...githubRepositories.map(repository => ({ value: repository.id, label: repository.archived ? `${repository.full_name} (archived)` : repository.full_name }))]"
                                            placeholder="Not linked"
                                            class="mt-1 block w-full"
                                        />
                                        <InputError class="mt-2" :message="form.errors.github_repository_id" />
                                        <p class="mt-1 text-xs text-muted">The repository this site is built from, so its deploys and build status show beside its outages.</p>
                                    </div>

                                    <div class="pt-2 border-t border-(--border-primary) space-y-3">
                                        <p class="text-xs font-medium text-muted uppercase tracking-wider">Status</p>

                                        <div class="flex items-center">
                                            <Checkbox id="is_active" v-model:checked="form.is_active" class="mr-3" />
                                            <div>
                                                <InputLabel for="is_active" value="Active" class="mb-0!" />
                                                <p class="text-xs text-muted">Enable monitoring for this site immediately</p>
                                            </div>
                                        </div>

                                        <div class="flex items-center">
                                            <Checkbox id="verify_ssl" v-model:checked="form.verify_ssl" class="mr-3" />
                                            <div>
                                                <InputLabel for="verify_ssl" value="Verify SSL Certificate" class="mb-0!" />
                                                <p class="text-xs text-muted">Uncheck for internal sites with self-signed certificates</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                </FormSection>
                                </template>

                                <template #checks>
                                <FormSection title="How we check it">
                                <div class="space-y-6">
                                    <div class="space-y-4">

                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40 hover:bg-(--bg-hover) transition-colors">
                                            <Checkbox
                                                id="http_checks_enabled"
                                                v-model:checked="form.http_checks_enabled"
                                                class="mt-0.5 shrink-0"
                                            />
                                            <div>
                                                <InputLabel for="http_checks_enabled" value="HTTP Checks" class="mb-0!" />
                                                <p class="text-xs text-muted mt-0.5">Probe the URL on a schedule for uptime, response time and down alerts. Disable for on-prem / VPN-only servers where the URL is not reachable externally</p>
                                            </div>
                                        </div>

                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40 hover:bg-(--bg-hover) transition-colors">
                                            <Checkbox
                                                id="enable_beaconx_monitoring"
                                                v-model:checked="form.enable_beaconx_monitoring"
                                                class="mt-0.5 shrink-0"
                                            />
                                            <div>
                                                <InputLabel for="enable_beaconx_monitoring" value="BeaconX Monitoring" class="mb-0!" />
                                                <p class="text-xs text-muted mt-0.5">Accept and process BeaconX agent reports (CPU, RAM, disk, jobs) for this site</p>
                                            </div>
                                        </div>

                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40 hover:bg-(--bg-hover) transition-colors">
                                            <Checkbox
                                                id="beacon_alerts_enabled"
                                                v-model:checked="form.beacon_alerts_enabled"
                                                class="mt-0.5 shrink-0"
                                            />
                                            <div>
                                                <InputLabel for="beacon_alerts_enabled" value="Alert on Missing Beacon" class="mb-0!" />
                                                <p class="text-xs text-muted mt-0.5">Send an alert (and reminders every 30 min) when no BeaconX signal is received for 5 minutes</p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Resource Alert Thresholds -->
                                    <div class="pt-2 border-t border-(--border-primary)">
                                        <div class="flex items-center justify-between mb-2">
                                            <div>
                                                <InputLabel value="Resource Alert Thresholds (%)" />
                                                <p class="text-xs text-muted mt-0.5">
                                                    Override global thresholds for CPU/RAM/Disk alerts on this server. Leave disabled to use the global default.
                                                </p>
                                            </div>
                                            <button
                                                type="button"
                                                @click="toggleThresholdsEnabled"
                                                :class="thresholdsEnabled
                                                    ? 'bg-emerald-500/20 border-emerald-500/30 text-emerald-400'
                                                    : 'bg-(--surface-subtle) border-(--border-primary) text-muted'"
                                                class="ml-4 shrink-0 px-3 py-1 text-xs rounded-full border transition-colors"
                                            >
                                                {{ thresholdsEnabled ? 'Override on' : 'Use global' }}
                                            </button>
                                        </div>

                                        <div v-if="thresholdsEnabled" class="mt-3 space-y-3">
                                            <div class="flex flex-wrap gap-2">
                                                <span
                                                    v-for="t in (form.resource_alert_thresholds ?? [])"
                                                    :key="t"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full border border-emerald-500/30 bg-emerald-500/10 text-emerald-300 text-xs font-medium"
                                                >
                                                    {{ t }}%
                                                    <button
                                                        type="button"
                                                        @click="removeThreshold(t)"
                                                        class="opacity-60 hover:opacity-100 transition-opacity leading-none"
                                                        aria-label="Remove threshold"
                                                    >×</button>
                                                </span>
                                                <span v-if="!form.resource_alert_thresholds?.length" class="text-xs text-muted italic">
                                                    No thresholds set — add at least one.
                                                </span>
                                            </div>

                                            <div class="flex items-center gap-2">
                                                <input
                                                    v-model.number="newThreshold"
                                                    type="number"
                                                    min="1"
                                                    max="99"
                                                    step="1"
                                                    placeholder="e.g. 85"
                                                    class="w-24 bg-(--surface-subtle) border border-(--border-primary) rounded-lg px-3 py-1.5 text-sm text-light placeholder-muted focus:outline-hidden focus:border-emerald-500/50"
                                                    @keydown.enter.prevent="addThreshold"
                                                >
                                                <button
                                                    type="button"
                                                    @click="addThreshold"
                                                    :disabled="!newThreshold"
                                                    class="px-3 py-1.5 text-xs border border-(--border-primary) text-muted hover:text-light rounded-lg transition-colors disabled:opacity-40"
                                                >Add</button>
                                            </div>
                                            <InputError class="mt-1" :message="form.errors.resource_alert_thresholds" />
                                        </div>
                                    </div>
                                </div>
                                </FormSection>
                                </template>

                                <template #beacon>
                                <FormSection title="BeaconX agent">
                                <div class="space-y-6">
                                    <div>
                                        <InputLabel for="db_type" value="Database Type" />
                                        <SelectInput
                                            id="db_type"
                                            v-model="form.db_type"
                                            :options="dbTypes"
                                            placeholder="Auto-detect from beacon..."
                                            class="mt-1 block w-full"
                                        />
                                        <InputError class="mt-2" :message="form.errors.db_type" />
                                        <p class="mt-1 text-xs text-muted">
                                            Sets which driver-specific metrics are shown on the dashboard. Leave blank to auto-detect from the beacon payload.
                                        </p>
                                    </div>

                                    <div class="pt-4 border-t border-(--border-primary)">
                                        <h4 class="text-sm font-medium text-light mb-1">API Token</h4>
                                        <p class="text-xs text-muted mb-3">
                                            An API token will be generated automatically when the site is created. Regenerate it from the Edit page to see the full token (it is shown once).
                                        </p>
                                        <div class="p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle)/40 text-xs text-muted">
                                            Token will appear here after creation.
                                        </div>
                                    </div>
                                </div>
                                </FormSection>
                                </template>
                            </FormTabs>

                            <FormActionsBar
                                save-label="Create site"
                                saving-label="Creating…"
                                :cancel-href="route('monitored-sites.index')"
                                :dirty="form.isDirty"
                                :processing="form.processing"
                            />
                        </form>
                    </div>

                    <!-- Right: Help panel (persistent) -->
                    <div class="space-y-6">
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                            <h3 class="text-sm font-medium text-muted uppercase tracking-wider mb-4">Getting Started</h3>
                            <div class="space-y-4 text-sm text-muted">
                                <p>Website monitoring checks if your site is accessible and responding correctly. Regular HTTP/HTTPS probes track uptime and response time.</p>
                                <div>
                                    <p class="text-xs font-medium text-light mb-2">URL Requirements</p>
                                    <ul class="space-y-1.5 text-xs">
                                        <li class="flex items-start gap-2">
                                            <span class="text-emerald-400 mt-0.5 shrink-0">✓</span>
                                            Must include the protocol (http:// or https://)
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-emerald-400 mt-0.5 shrink-0">✓</span>
                                            Should be publicly accessible for monitoring
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-emerald-400 mt-0.5 shrink-0">✓</span>
                                            Specific paths are supported (e.g., /api/health)
                                        </li>
                                        <li class="flex items-start gap-2">
                                            <span class="text-emerald-400 mt-0.5 shrink-0">✓</span>
                                            Port numbers are supported (e.g., :8080)
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-4">
                            <p class="text-xs font-medium text-muted uppercase tracking-wider mb-3">Tabs</p>
                            <ul class="space-y-2 text-xs text-muted">
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">The site</span>
                                    <span>Name, URL, ISP, type, notes, and status flags</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">How we check it</span>
                                    <span>Cron, HTTP, BeaconX toggles and resource thresholds</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">BeaconX agent</span>
                                    <span>Database type for the agent (token generated on save)</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

