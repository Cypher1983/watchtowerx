<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import SelectInput from '@/Components/SelectInput.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { useConfirm } from '@/composables/useConfirm.js';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime, toInputValue, fromInputValue, timeZone } = useDateTime();
const { confirm } = useConfirm();

const props = defineProps({
    site: Object,
    isps: Array,
    servers: { type: Array, default: () => [] },
    siteContacts: { type: Array, default: () => [] },
    telegramConfigs: { type: Array, default: () => [] },
    canRegenerateApiToken: { type: Boolean, default: false },
    apiToken: { type: String, default: null },
    observedBeaconIntervalSeconds: { type: Number, default: null },
    globalBeaconSilenceThresholdMinutes: { type: Number, default: 5 },
});

// A threshold under ~3 reporting intervals means one late or dropped beacon looks like an outage.
const MIN_THRESHOLD_INTERVALS = 3;

const page = usePage();
const newApiToken = ref(page.props.flash?.newApiToken ?? null);
const tokenCopied = ref(false);

// Regenerating redirects back to this same page, which isn't remounted, so the
// initial read above never sees the new token: open the modal when one arrives.
watch(() => page.props.flash?.newApiToken, (token) => {
    if (token) {
        newApiToken.value = token;
        tokenCopied.value = false;
    }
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

const dismissToken = () => { newApiToken.value = null; };

const copyNewToken = async () => {
    await navigator.clipboard.writeText(newApiToken.value);
    tokenCopied.value = true;
    setTimeout(() => { tokenCopied.value = false; }, 2000);
};

const form = useForm({
    name: props.site.name,
    url: props.site.url,
    type: props.site.env_type,
    notes: props.site.notes || '',
    is_active: props.site.is_active,
    verify_ssl: props.site.verify_ssl ?? true,
    enable_beaconx_monitoring: props.site.enable_beaconx_monitoring ?? false,
    http_checks_enabled: props.site.http_checks_enabled ?? true,
    beacon_alerts_enabled: props.site.beacon_alerts_enabled ?? true,
    isp_id: props.site.isp_id || '',
    server_id: props.site.server_id || '',
    telegram_config_id: props.site.telegram_config_id || '',
    maintenance_starts_at: props.site.maintenance_starts_at
        ? toInputValue(props.site.maintenance_starts_at)
        : '',
    maintenance_ends_at: props.site.maintenance_ends_at
        ? toInputValue(props.site.maintenance_ends_at)
        : '',
    maintenance_suppress_alerts: props.site.maintenance_suppress_alerts ?? true,
    maintenance_suppress_status_flips: props.site.maintenance_suppress_status_flips ?? false,
    resource_alert_thresholds: props.site.resource_alert_thresholds
        ? [...props.site.resource_alert_thresholds].sort((a, b) => a - b)
        : null,
    db_type: props.site.db_type || '',
    beacon_silence_threshold_minutes: props.site.beacon_silence_threshold_minutes ?? '',
});

const formatSeconds = (seconds) => {
    if (seconds < 60) return `${seconds}s`;
    const minutes = Math.floor(seconds / 60);
    const rest = seconds % 60;
    return rest ? `${minutes}m ${rest}s` : `${minutes}m`;
};

const effectiveThresholdMinutes = computed(() =>
    form.beacon_silence_threshold_minutes === '' || form.beacon_silence_threshold_minutes === null
        ? props.globalBeaconSilenceThresholdMinutes
        : Number(form.beacon_silence_threshold_minutes)
);

const thresholdTooTight = computed(() =>
    props.observedBeaconIntervalSeconds !== null
    && effectiveThresholdMinutes.value * 60 < MIN_THRESHOLD_INTERVALS * props.observedBeaconIntervalSeconds
);

const dbTypes = [
    { value: 'mysql',   label: 'MySQL' },
    { value: 'mariadb', label: 'MariaDB' },
    { value: 'pgsql',   label: 'PostgreSQL' },
    { value: 'sqlsrv',  label: 'SQL Server (MSSQL)' },
];

const newThreshold = ref(null);
const thresholdsEnabled = ref(props.site.resource_alert_thresholds !== null && props.site.resource_alert_thresholds !== undefined);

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

const submit = () => {
    form
        .transform((data) => ({
            ...data,
            maintenance_starts_at: fromInputValue(data.maintenance_starts_at),
            maintenance_ends_at: fromInputValue(data.maintenance_ends_at),
        }))
        .patch(route('monitored-sites.update', props.site.id));
};

// Regenerating invalidates the token the live BeaconX agent is using, so ask first.
const showRegenerateTokenModal = ref(false);

const regenerateToken = () => {
    router.post(route('monitored-sites.regenerate-api-token', props.site.id));
};

const tokenDisplayCopied = ref(false);
const copyToken = () => {
    navigator.clipboard.writeText(props.apiToken);
    tokenDisplayCopied.value = true;
    setTimeout(() => { tokenDisplayCopied.value = false; }, 2000);
};

const types = [
    { value: 'Production', label: 'Production' },
    { value: 'Staging', label: 'Staging' },
    { value: 'Development', label: 'Development' },
];

const showContactForm = ref(false);
const contactForm = useForm({ name: '', email: '', is_active: true });

function submitContact() {
    contactForm.post(route('monitored-sites.contacts.store', props.site.id), {
        preserveScroll: true,
        onSuccess: () => { contactForm.reset(); showContactForm.value = false; },
    });
}

function toggleContactActive(contact) {
    router.patch(route('monitored-sites.contacts.toggle-active', { monitoredSite: props.site.id, alertContact: contact.id }), {}, { preserveScroll: true });
}

async function destroyContact(contact) {
    const confirmed = await confirm({
        title: 'Remove Contact',
        message: `Stop sending this site's alerts to ${contact.name} (${contact.email})? The contact itself is kept.`,
        confirmText: 'Remove',
        type: 'warning',
    });
    if (!confirmed) return;
    router.delete(route('monitored-sites.contacts.destroy', { monitoredSite: props.site.id, alertContact: contact.id }), { preserveScroll: true });
}

const hasTabErrors = (tabId) => {
    const errorKeys = Object.keys(form.errors);
    if (!errorKeys.length) return false;
    const tabFields = {
        general: ['name', 'url', 'isp_id', 'server_id', 'type', 'notes'],
        monitoring: ['resource_alert_thresholds', 'telegram_config_id', 'maintenance_starts_at', 'maintenance_ends_at'],
        beaconx: ['db_type', 'beacon_silence_threshold_minutes'],
    };
    return (tabFields[tabId] ?? []).some(f => form.errors[f]);
};
</script>

<template>
    <Head :title="`Edit ${site.name}`" />

    <!-- One-time API token modal -->
    <Teleport to="body">
        <div v-if="newApiToken" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60">
            <!-- Theme tokens and the app's buttons, so it reads correctly in every theme. -->
            <div class="rounded-lg shadow-xl p-6 max-w-md w-full mx-4 border border-(--border-primary) bg-(--bg-solid)">
                <h3 class="text-lg font-semibold text-light mb-2">New API Token</h3>
                <p class="text-sm text-muted mb-4">
                    Copy this token now — it will not be shown again.
                </p>
                <div class="flex items-center gap-2 bg-(--surface-strong) text-light rounded-sm px-3 py-2 mb-4 break-all font-mono text-sm">
                    <span class="flex-1 select-all">{{ newApiToken }}</span>
                </div>
                <div class="flex gap-3">
                    <PrimaryButton type="button" class="flex-1 justify-center" @click="copyNewToken">
                        {{ tokenCopied ? 'Copied!' : 'Copy Token' }}
                    </PrimaryButton>
                    <SecondaryButton class="flex-1 justify-center" @click="dismissToken">
                        I've copied it
                    </SecondaryButton>
                </div>
            </div>
        </div>
    </Teleport>

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Edit Monitored Site</h2>
                    <p class="text-sm text-muted mt-1">Update settings for {{ site.name }}</p>
                </div>
                <div class="flex space-x-3">
                    <Link :href="route('monitored-sites.show', site.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                            </svg>
                            View Details
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('monitored-sites.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Back to Sites
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    <!-- Tabbed Form (2/3 width) -->
                    <div class="lg:col-span-2 bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">

                        <!-- Tab Bar -->
                        <div class="flex border-b border-(--border-primary)">
                            <button
                                v-for="tab in tabs"
                                :key="tab.id"
                                type="button"
                                @click="activeTab = tab.id"
                                :class="[
                                    'relative flex items-center gap-2 px-5 py-4 text-sm font-medium transition-colors focus:outline-hidden',
                                    activeTab === tab.id
                                        ? 'text-light'
                                        : 'text-muted hover:text-light',
                                ]"
                            >
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" v-html="tab.icon" />
                                {{ tab.label }}
                                <!-- Error dot -->
                                <span
                                    v-if="hasTabErrors(tab.id)"
                                    class="absolute top-3 right-3 w-1.5 h-1.5 rounded-full bg-red-400"
                                />
                                <!-- Active indicator -->
                                <span
                                    v-if="activeTab === tab.id"
                                    class="absolute bottom-0 left-0 right-0 h-0.5 bg-blue-500"
                                />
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

                                    <div class="pt-2 border-t border-(--border-primary) space-y-3">
                                        <p class="text-xs font-medium text-muted uppercase tracking-wider">Status</p>

                                        <div class="flex items-center">
                                            <Checkbox id="is_active" v-model:checked="form.is_active" class="mr-3" />
                                            <div>
                                                <InputLabel for="is_active" value="Active" class="mb-0!" />
                                                <p class="text-xs text-muted">Enable or disable monitoring for this site</p>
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
                                </template>

                                <!-- ── Monitoring Tab ── -->
                                <template v-if="activeTab === 'monitoring'">
                                    <div class="space-y-4">
                                        <p class="text-xs font-medium text-muted uppercase tracking-wider">Monitoring Behaviour</p>

                                        <!-- HTTP Checks -->
                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle) hover:bg-(--surface-subtle) transition-colors">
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

                                        <!-- BeaconX Monitoring -->
                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle) hover:bg-(--surface-subtle) transition-colors">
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

                                        <!-- Beacon Alerts -->
                                        <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle) hover:bg-(--surface-subtle) transition-colors">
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

                                    <!-- Telegram Channel -->
                                    <div class="pt-2 border-t border-(--border-primary)">
                                        <InputLabel for="telegram_config_id" value="Telegram Channel" />
                                        <SelectInput
                                            id="telegram_config_id"
                                            v-model="form.telegram_config_id"
                                            :options="telegramConfigs.map(c => ({ value: c.id, label: c.name + (c.description ? ' — ' + c.description : '') }))"
                                            placeholder="Use the monitoring alerts channel..."
                                            class="mt-1 block w-full"
                                        />
                                        <InputError class="mt-2" :message="form.errors.telegram_config_id" />
                                        <p class="mt-1 text-xs text-muted">
                                            Override which Telegram channel receives alerts for this site. Leave blank to use the monitoring alerts channel chosen in Settings.
                                        </p>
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
                                    <!-- Maintenance Window -->
                                    <div class="pt-2 border-t border-(--border-primary)">
                                        <div class="flex items-center gap-2 mb-3">
                                            <svg class="w-4 h-4 text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                                            </svg>
                                            <span class="text-sm font-medium text-light">Maintenance Window</span>
                                        </div>
                                        <p class="text-xs text-muted mb-4">
                                            During the window, monitoring continues but selected behaviors are suppressed to avoid alert fatigue.
                                        </p>

                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                                            <div>
                                                <InputLabel for="maintenance_starts_at" :value="`Starts At (${timeZone()})`" />
                                                <input
                                                    id="maintenance_starts_at"
                                                    v-model="form.maintenance_starts_at"
                                                    type="datetime-local"
                                                    class="mt-1 block w-full bg-(--surface-subtle) border border-(--border-primary) rounded-lg px-3 py-2 text-sm text-light placeholder-muted focus:outline-hidden focus:border-blue-500/50 focus:ring-1 focus:ring-blue-500/30"
                                                />
                                                <InputError class="mt-1" :message="form.errors.maintenance_starts_at" />
                                            </div>
                                            <div>
                                                <InputLabel for="maintenance_ends_at" :value="`Ends At (${timeZone()})`" />
                                                <input
                                                    id="maintenance_ends_at"
                                                    v-model="form.maintenance_ends_at"
                                                    type="datetime-local"
                                                    class="mt-1 block w-full bg-(--surface-subtle) border border-(--border-primary) rounded-lg px-3 py-2 text-sm text-light placeholder-muted focus:outline-hidden focus:border-blue-500/50 focus:ring-1 focus:ring-blue-500/30"
                                                />
                                                <InputError class="mt-1" :message="form.errors.maintenance_ends_at" />
                                            </div>
                                        </div>

                                        <div class="space-y-3">
                                            <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle) hover:bg-(--surface-subtle) transition-colors">
                                                <Checkbox
                                                    id="maintenance_suppress_alerts"
                                                    v-model:checked="form.maintenance_suppress_alerts"
                                                    class="mt-0.5 shrink-0"
                                                />
                                                <div>
                                                    <InputLabel for="maintenance_suppress_alerts" value="Suppress Alerts" class="mb-0!" />
                                                    <p class="text-xs text-muted mt-0.5">Do not send down alerts or reminders while the maintenance window is active</p>
                                                </div>
                                            </div>

                                            <div class="flex items-start gap-3 p-3 rounded-lg border border-(--border-secondary) bg-(--surface-subtle) hover:bg-(--surface-subtle) transition-colors">
                                                <Checkbox
                                                    id="maintenance_suppress_status_flips"
                                                    v-model:checked="form.maintenance_suppress_status_flips"
                                                    class="mt-0.5 shrink-0"
                                                />
                                                <div>
                                                    <InputLabel for="maintenance_suppress_status_flips" value="Suppress Status Flips" class="mb-0!" />
                                                    <p class="text-xs text-muted mt-0.5">Keep the site showing as Online in the dashboard — expected downtime won't flip the status indicator</p>
                                                </div>
                                            </div>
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

                                    <!-- Beacon Silence Threshold -->
                                    <div class="pt-4 border-t border-(--border-primary)">
                                        <InputLabel for="beacon_silence_threshold_minutes" value="Beacon Silence Threshold (minutes)" />
                                        <input
                                            id="beacon_silence_threshold_minutes"
                                            v-model.number="form.beacon_silence_threshold_minutes"
                                            type="number"
                                            min="1"
                                            max="60"
                                            step="1"
                                            placeholder="Use global"
                                            class="mt-1 block w-32 bg-(--surface-subtle) border border-(--border-primary) rounded-lg px-3 py-2 text-sm text-light placeholder-muted focus:outline-hidden focus:border-blue-500/50 focus:ring-1 focus:ring-blue-500/30"
                                        />
                                        <InputError class="mt-2" :message="form.errors.beacon_silence_threshold_minutes" />
                                        <p class="mt-1 text-xs text-muted">
                                            Minutes of silence before a missing-beacon alert fires. Leave blank to use the global default ({{ globalBeaconSilenceThresholdMinutes }} min).
                                        </p>
                                        <p v-if="observedBeaconIntervalSeconds !== null" class="mt-1 text-xs text-muted">
                                            This agent reports about every {{ formatSeconds(observedBeaconIntervalSeconds) }}.
                                        </p>
                                        <p
                                            v-if="thresholdTooTight"
                                            role="alert"
                                            class="mt-2 rounded-sm px-3 py-2 text-xs bg-[rgba(255,193,7,0.15)] text-(--status-warning) border border-[rgba(255,193,7,0.3)]"
                                        >
                                            A {{ effectiveThresholdMinutes }}-minute threshold is less than {{ MIN_THRESHOLD_INTERVALS }}× the agent's reporting interval,
                                            so a single late beacon can look like an outage. Consider at least
                                            {{ Math.ceil((MIN_THRESHOLD_INTERVALS * observedBeaconIntervalSeconds) / 60) }} minutes.
                                        </p>
                                    </div>

                                    <!-- API Token -->
                                    <div class="pt-4 border-t border-(--border-primary)">
                                        <h4 class="text-sm font-medium text-light mb-1">API Token</h4>
                                        <p class="text-xs text-muted mb-3">
                                            Used by the BeaconX agent to authenticate reports. Keep it secure — it grants write access to this site's metrics.
                                            Only a hash is stored, so the full token is shown once, right after it is generated; regenerate to get a new one (and update the agent).
                                        </p>
                                        <div class="flex gap-2">
                                            <TextInput
                                                :model-value="apiToken ?? site.api_token_hint"
                                                readonly
                                                class="flex-1 font-mono text-xs"
                                                placeholder="No token generated"
                                            />
                                            <SecondaryButton @click="copyToken" :disabled="!apiToken" type="button">
                                                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                                                </svg>
                                                {{ tokenDisplayCopied ? 'Copied!' : 'Copy' }}
                                            </SecondaryButton>
                                            <SecondaryButton v-if="canRegenerateApiToken" @click="showRegenerateTokenModal = true" type="button">
                                                <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                                                </svg>
                                                Regenerate
                                            </SecondaryButton>
                                        </div>
                                        <p class="mt-2 text-xs text-muted">
                                            Send as <code class="px-1 py-0.5 rounded-sm bg-(--surface-subtle) text-blue-300 font-mono">X-Beacon-Token</code> header in your agent requests.
                                        </p>
                                    </div>
                                </template>

                            </div>

                            <!-- Submit Footer -->
                            <div class="flex items-center justify-end gap-3 px-6 py-4 border-t border-(--border-primary) bg-(--surface-subtle)">
                                <Link :href="route('monitored-sites.index')">
                                    <SecondaryButton type="button">Cancel</SecondaryButton>
                                </Link>
                                <PrimaryButton :disabled="form.processing">
                                    <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/>
                                    </svg>
                                    {{ form.processing ? 'Updating...' : 'Update Site' }}
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>

                    <!-- Right: Site Information (persistent) -->
                    <div class="space-y-6">
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                            <h3 class="text-sm font-medium text-muted uppercase tracking-wider mb-4">Site Information</h3>
                            <dl class="space-y-3 text-sm">
                                <div>
                                    <dt class="text-xs text-muted">Created</dt>
                                    <dd class="text-light mt-0.5">{{ formatDateTime(site.created_at) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted">Last Updated</dt>
                                    <dd class="text-light mt-0.5">{{ formatDateTime(site.updated_at) }}</dd>
                                </div>
                                <div v-if="site.last_checked_at">
                                    <dt class="text-xs text-muted">Last Checked</dt>
                                    <dd class="text-light mt-0.5">{{ formatDateTime(site.last_checked_at) }}</dd>
                                </div>
                                <div v-if="site.last_downtime_at">
                                    <dt class="text-xs text-muted">Last Downtime</dt>
                                    <dd class="text-light mt-0.5">{{ formatDateTime(site.last_downtime_at) }}</dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted">Consecutive Failures</dt>
                                    <dd class="text-light mt-0.5">{{ site.consecutive_failures }}</dd>
                                </div>
                                <div v-if="site.is_beacon_only">
                                    <dt class="text-xs text-muted">Missed Beacons (30d)</dt>
                                    <dd class="text-light mt-0.5">{{ site.missed_beacons_30d ?? 0 }}</dd>
                                </div>
                                <div v-if="site.uptime_30d">
                                    <dt class="text-xs text-muted">30-Day Uptime</dt>
                                    <dd class="text-light mt-0.5">{{ parseFloat(site.uptime_30d).toFixed(2) }}%</dd>
                                </div>
                            </dl>
                        </div>

                        <!-- Quick nav hint -->
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-4">
                            <p class="text-xs text-muted mb-3 font-medium uppercase tracking-wider">Tab Guide</p>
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
                                    <span>Database type and API token for the agent</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Alert Contacts (full width) -->
                <div class="mt-8 bg-dark-card rounded-lg border border-(--border-primary) p-6">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <h3 class="text-lg font-medium text-light">Alert Contacts</h3>
                            <p class="text-muted text-sm mt-1">
                                These contacts receive alert emails specifically for this site, in addition to any global contacts.
                            </p>
                        </div>
                        <SecondaryButton @click="showContactForm = !showContactForm">
                            <svg class="w-4 h-4 mr-2 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            Add Contact
                        </SecondaryButton>
                    </div>

                    <div v-if="showContactForm" class="mb-6 p-4 border border-(--border-primary) rounded-lg bg-(--surface-subtle)">
                        <h4 class="text-sm font-medium text-light mb-4">New Site Contact</h4>
                        <form @submit.prevent="submitContact" class="flex flex-col sm:flex-row gap-3">
                            <div class="flex-1">
                                <input
                                    v-model="contactForm.name"
                                    type="text"
                                    placeholder="Full name"
                                    required
                                    class="w-full bg-dark-input border border-(--border-primary) rounded-lg px-3 py-2 text-sm text-light placeholder-muted focus:outline-hidden focus:border-blue-500"
                                />
                                <p v-if="contactForm.errors.name" class="text-red-400 text-xs mt-1">{{ contactForm.errors.name }}</p>
                            </div>
                            <div class="flex-1">
                                <input
                                    v-model="contactForm.email"
                                    type="email"
                                    placeholder="email@example.com"
                                    required
                                    class="w-full bg-dark-input border border-(--border-primary) rounded-lg px-3 py-2 text-sm text-light placeholder-muted focus:outline-hidden focus:border-blue-500"
                                />
                                <p v-if="contactForm.errors.email" class="text-red-400 text-xs mt-1">{{ contactForm.errors.email }}</p>
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="flex items-center gap-2 text-sm text-light cursor-pointer select-none">
                                    <Checkbox v-model:checked="contactForm.is_active" />
                                    Active
                                </label>
                                <button
                                    type="submit"
                                    :disabled="contactForm.processing"
                                    class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded-lg transition-colors disabled:opacity-50"
                                >
                                    Save
                                </button>
                                <button
                                    type="button"
                                    @click="showContactForm = false; contactForm.reset()"
                                    class="px-4 py-2 border border-(--border-primary) text-muted hover:text-light text-sm rounded-lg transition-colors"
                                >
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Name</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Email</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Active</th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-(--border-primary)">
                                <tr v-if="siteContacts.length === 0">
                                    <td colspan="4" class="px-6 py-8 text-center text-muted text-sm">
                                        No site-specific contacts yet. Add one above.
                                    </td>
                                </tr>
                                <tr
                                    v-for="contact in siteContacts"
                                    :key="contact.id"
                                    class="hover:bg-(--surface-subtle) transition-colors"
                                >
                                    <td class="px-6 py-4 text-sm text-light font-medium">{{ contact.name }}</td>
                                    <td class="px-6 py-4 text-sm text-muted">{{ contact.email }}</td>
                                    <td class="px-6 py-4">
                                        <button
                                            @click="toggleContactActive(contact)"
                                            :class="contact.is_active
                                                ? 'bg-green-500/20 text-green-400 border-green-500/30'
                                                : 'bg-gray-500/20 text-gray-400 border-gray-500/30'"
                                            class="px-2 py-1 text-xs rounded-sm border transition-colors hover:opacity-80"
                                        >
                                            {{ contact.is_active ? 'Active' : 'Inactive' }}
                                        </button>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <button
                                            @click="destroyContact(contact)"
                                            class="p-1.5 text-red-400 hover:text-red-300 hover:bg-red-400/10 rounded-sm transition-colors"
                                            title="Remove contact"
                                            :aria-label="`Remove ${contact.name} from this site's alerts`"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <ConfirmationModal
            :show="showRegenerateTokenModal"
            title="Regenerate API Token"
            message="The current token stops working immediately. The BeaconX agent will stop reporting until it is given the new token."
            confirm-text="Regenerate Token"
            cancel-text="Cancel"
            type="warning"
            @confirm="regenerateToken"
            @close="showRegenerateTokenModal = false"
        />
    </AuthenticatedLayout>
</template>

<style scoped>

.bg-dark-card {
    background: var(--bg-card);
}
</style>
