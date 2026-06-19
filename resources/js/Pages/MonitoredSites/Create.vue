<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import SelectInput from '@/Components/SelectInput.vue';

const props = defineProps({
    isps: Array,
});

const activeTab = ref('general');

const tabs = [
    {
        id: 'general',
        label: 'General',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>`,
    },
    {
        id: 'monitoring',
        label: 'Monitoring',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>`,
    },
    {
        id: 'beaconx',
        label: 'BeaconX',
        icon: `<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/>`,
    },
];

const form = useForm({
    name: '',
    url: '',
    type: '',
    notes: '',
    is_active: true,
    verify_ssl: true,
    enable_cron_monitoring: true,
    enable_beaconx_monitoring: false,
    http_checks_enabled: true,
    beacon_alerts_enabled: true,
    isp_id: '',
    resource_alert_thresholds: null,
    db_type: '',
});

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

const onCronMonitoringChange = (checked) => {
    if (checked) form.enable_beaconx_monitoring = false;
};

const onBeaconxMonitoringChange = (checked) => {
    if (checked) form.enable_cron_monitoring = false;
};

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

const hasTabErrors = (tabId) => {
    const errorKeys = Object.keys(form.errors);
    if (!errorKeys.length) return false;
    const tabFields = {
        general: ['name', 'url', 'isp_id', 'type', 'notes'],
        monitoring: ['resource_alert_thresholds'],
        beaconx: ['db_type'],
    };
    return (tabFields[tabId] ?? []).some(f => form.errors[f]);
};
</script>

<template>
    <Head title="Add Monitored Site" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Add Monitored Site</h2>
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

                    <!-- Tabbed Form (2/3 width) -->
                    <div class="lg:col-span-2 bg-dark-card rounded-lg border border-white/10 overflow-hidden">

                        <!-- Tab Bar -->
                        <div class="flex border-b border-white/10">
                            <button
                                v-for="tab in tabs"
                                :key="tab.id"
                                type="button"
                                @click="activeTab = tab.id"
                                :class="[
                                    'relative flex items-center gap-2 px-5 py-4 text-sm font-medium transition-colors focus:outline-none',
                                    activeTab === tab.id ? 'text-light' : 'text-muted hover:text-light',
                                ]"
                            >
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" v-html="tab.icon" />
                                {{ tab.label }}
                                <span v-if="hasTabErrors(tab.id)" class="absolute top-3 right-3 w-1.5 h-1.5 rounded-full bg-red-400" />
                                <span v-if="activeTab === tab.id" class="absolute bottom-0 left-0 right-0 h-0.5 bg-blue-500" />
                            </button>
                        </div>

                        <form @submit.prevent="submit">
                            <div class="p-6 space-y-6">

                                <!-- ── General Tab ── -->
                                <template v-if="activeTab === 'general'">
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

                                    <div class="pt-2 border-t border-white/10 space-y-3">
                                        <p class="text-xs font-medium text-muted uppercase tracking-wider">Status</p>

                                        <div class="flex items-center">
                                            <Checkbox id="is_active" v-model:checked="form.is_active" class="mr-3" />
                                            <div>
                                                <InputLabel for="is_active" value="Active" class="!mb-0" />
                                                <p class="text-xs text-muted">Enable monitoring for this site immediately</p>
                                            </div>
                                        </div>

                                        <div class="flex items-center">
                                            <Checkbox id="verify_ssl" v-model:checked="form.verify_ssl" class="mr-3" />
                                            <div>
                                                <InputLabel for="verify_ssl" value="Verify SSL Certificate" class="!mb-0" />
                                                <p class="text-xs text-muted">Uncheck for internal sites with self-signed certificates</p>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                <!-- ── Monitoring Tab ── -->
                                <template v-if="activeTab === 'monitoring'">
                                    <div class="space-y-4">
                                        <p class="text-xs font-medium text-muted uppercase tracking-wider">Monitoring Behaviour</p>

                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/[0.02] hover:bg-white/[0.04] transition-colors">
                                            <Checkbox
                                                id="enable_cron_monitoring"
                                                v-model:checked="form.enable_cron_monitoring"
                                                class="mt-0.5 shrink-0"
                                                @change="onCronMonitoringChange(form.enable_cron_monitoring)"
                                            />
                                            <div>
                                                <InputLabel for="enable_cron_monitoring" value="Cron Monitoring" class="!mb-0" />
                                                <p class="text-xs text-muted mt-0.5">Run scheduled HTTP checks and uptime tracking for this site</p>
                                            </div>
                                        </div>

                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/[0.02] hover:bg-white/[0.04] transition-colors">
                                            <Checkbox
                                                id="http_checks_enabled"
                                                v-model:checked="form.http_checks_enabled"
                                                class="mt-0.5 shrink-0"
                                            />
                                            <div>
                                                <InputLabel for="http_checks_enabled" value="HTTP Checks" class="!mb-0" />
                                                <p class="text-xs text-muted mt-0.5">Disable for on-prem / VPN-only servers where the URL is not reachable externally</p>
                                            </div>
                                        </div>

                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/[0.02] hover:bg-white/[0.04] transition-colors">
                                            <Checkbox
                                                id="enable_beaconx_monitoring"
                                                v-model:checked="form.enable_beaconx_monitoring"
                                                class="mt-0.5 shrink-0"
                                                @change="onBeaconxMonitoringChange(form.enable_beaconx_monitoring)"
                                            />
                                            <div>
                                                <InputLabel for="enable_beaconx_monitoring" value="BeaconX Monitoring" class="!mb-0" />
                                                <p class="text-xs text-muted mt-0.5">Accept and process BeaconX agent reports (CPU, RAM, disk, jobs) for this site</p>
                                            </div>
                                        </div>

                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-white/5 bg-white/[0.02] hover:bg-white/[0.04] transition-colors">
                                            <Checkbox
                                                id="beacon_alerts_enabled"
                                                v-model:checked="form.beacon_alerts_enabled"
                                                class="mt-0.5 shrink-0"
                                            />
                                            <div>
                                                <InputLabel for="beacon_alerts_enabled" value="Alert on Missing Beacon" class="!mb-0" />
                                                <p class="text-xs text-muted mt-0.5">Send an alert (and reminders every 30 min) when no BeaconX signal is received for 5 minutes</p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Resource Alert Thresholds -->
                                    <div class="pt-2 border-t border-white/10">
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
                                                    : 'bg-white/5 border-white/10 text-muted'"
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
                                                    class="w-24 bg-white/5 border border-white/10 rounded-lg px-3 py-1.5 text-sm text-light placeholder-muted focus:outline-none focus:border-emerald-500/50"
                                                    @keydown.enter.prevent="addThreshold"
                                                >
                                                <button
                                                    type="button"
                                                    @click="addThreshold"
                                                    :disabled="!newThreshold"
                                                    class="px-3 py-1.5 text-xs border border-white/10 text-muted hover:text-light rounded-lg transition-colors disabled:opacity-40"
                                                >Add</button>
                                            </div>
                                            <InputError class="mt-1" :message="form.errors.resource_alert_thresholds" />
                                        </div>
                                    </div>
                                </template>

                                <!-- ── BeaconX Tab ── -->
                                <template v-if="activeTab === 'beaconx'">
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

                                    <div class="pt-4 border-t border-white/10">
                                        <h4 class="text-sm font-medium text-light mb-1">API Token</h4>
                                        <p class="text-xs text-muted mb-3">
                                            An API token will be generated automatically when the site is created. You can view and regenerate it from the Edit page.
                                        </p>
                                        <div class="p-3 rounded-lg border border-white/5 bg-white/[0.02] text-xs text-muted">
                                            Token will appear here after creation.
                                        </div>
                                    </div>
                                </template>

                            </div>

                            <!-- Submit Footer -->
                            <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-white/10 bg-white/[0.02]">
                                <Link :href="route('monitored-sites.index')">
                                    <SecondaryButton type="button">Cancel</SecondaryButton>
                                </Link>
                                <PrimaryButton :disabled="form.processing">
                                    <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                                    </svg>
                                    {{ form.processing ? 'Creating...' : 'Create Site' }}
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>

                    <!-- Right: Help panel (persistent) -->
                    <div class="space-y-6">
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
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

                        <div class="bg-dark-card rounded-lg border border-white/10 p-4">
                            <p class="text-xs font-medium text-muted uppercase tracking-wider mb-3">Tab Guide</p>
                            <ul class="space-y-2 text-xs text-muted">
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">General</span>
                                    <span>Name, URL, ISP, type, notes, and status flags</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">Monitoring</span>
                                    <span>Cron, HTTP, BeaconX toggles and resource thresholds</span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span class="text-light font-medium shrink-0">BeaconX</span>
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

<style scoped>
.text-light { color: var(--text-primary); }
.text-muted { color: var(--text-secondary); }
.bg-dark-card { background: var(--bg-card); }
</style>
