<template>
    <Head title="Email Test" />
    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold text-light">Email &amp; Notification Test</h2>
            <p class="text-sm text-muted mt-1">Send test emails and Telegram notifications to verify delivery</p>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-6">

                <!-- Flash: email success -->
                <div v-if="$page.props.flash?.success"
                    class="bg-green-400/10 border border-green-400/20 text-green-400 px-4 py-3 rounded-lg">
                    {{ $page.props.flash.success }}
                </div>

                <!-- Flash: telegram success -->
                <div v-if="$page.props.flash?.telegram_success"
                    class="bg-green-400/10 border border-green-400/20 text-green-400 px-4 py-3 rounded-lg">
                    ✓ {{ $page.props.flash.telegram_success }}
                </div>

                <!-- Flash: telegram error -->
                <div v-if="$page.props.flash?.telegram_error"
                    class="bg-red-400/10 border border-red-400/20 text-red-400 px-4 py-3 rounded-lg">
                    ✗ {{ $page.props.flash.telegram_error }}
                </div>

                <!-- Mailer info banner (email tabs only) -->
                <div v-if="activeTab !== 'telegram'"
                    class="bg-yellow-400/10 border border-yellow-400/20 text-yellow-300 px-4 py-3 rounded-lg text-sm">
                    Emails are delivered via <strong>{{ mailer }}</strong>
                    → <strong>{{ mailerHost }}</strong>
                </div>

                <!-- Tab nav -->
                <div class="flex flex-wrap gap-1 border-b border-white/10">
                    <button v-for="tab in tabs" :key="tab.key"
                        @click="activeTab = tab.key"
                        class="px-4 py-2 text-sm font-medium rounded-t transition-colors"
                        :class="activeTab === tab.key
                            ? 'bg-dark-card border border-b-dark-card border-white/10 text-light -mb-px'
                            : 'text-muted hover:text-light'">
                        {{ tab.label }}
                    </button>
                </div>

                <!-- ── Simple email tabs ── -->
                <div v-if="isSimpleEmailTab"
                    class="bg-dark-card border border-white/10 rounded-lg p-6">

                    <p class="text-muted text-sm mb-6">
                        Sends a <strong class="text-light">{{ currentTab?.label }}</strong> using
                        stub data. Enter the recipient address below.
                    </p>

                    <form @submit.prevent="submitSimple" class="flex flex-col sm:flex-row gap-3 items-start sm:items-end">
                        <div class="flex-1">
                            <InputLabel for="simple-to" value="Recipient email" />
                            <TextInput
                                id="simple-to"
                                v-model="simpleForm.to"
                                type="email"
                                class="mt-1 block w-full"
                                placeholder="you@example.com"
                                required
                            />
                            <InputError :message="simpleForm.errors.to" class="mt-1" />
                        </div>
                        <PrimaryButton :disabled="simpleForm.processing" class="shrink-0">
                            {{ simpleForm.processing ? 'Sending…' : 'Send Email' }}
                        </PrimaryButton>
                    </form>
                </div>

                <!-- ── Resource threshold tab ── -->
                <div v-if="activeTab === 'resource-threshold'"
                    class="bg-dark-card border border-white/10 rounded-lg p-6 space-y-6">

                    <!-- How-to note -->
                    <div class="flex gap-3 bg-blue-500/10 border border-blue-500/20 rounded-lg px-4 py-3 text-sm text-blue-300">
                        <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 16h-1v-4h-1m1-4h.01M12 2a10 10 0 110 20A10 10 0 0112 2z" />
                        </svg>
                        <div class="space-y-1">
                            <p class="font-medium text-blue-200">How to configure an alert</p>
                            <ol class="list-decimal list-inside space-y-0.5 text-blue-300/80">
                                <li>Tick a server to include it in the email.</li>
                                <li>Enable one or more metrics (CPU / RAM / Disk).</li>
                                <li>Set <strong class="text-blue-200">Value</strong> to the simulated current reading — it must exceed the threshold to appear as a crossing.</li>
                                <li>Choose the <strong class="text-blue-200">Threshold</strong> level that was breached (50 / 75 / 90 %).</li>
                                <li>Enter a recipient address and click <strong class="text-blue-200">Send</strong>.</li>
                            </ol>
                        </div>
                    </div>

                    <!-- Recipient + Send -->
                    <div class="flex flex-col sm:flex-row gap-3 items-start sm:items-end">
                        <div class="flex-1">
                            <InputLabel for="rt-to" value="Recipient email" />
                            <TextInput
                                id="rt-to"
                                v-model="resourceTo"
                                type="email"
                                class="mt-1 block w-full"
                                placeholder="you@example.com"
                            />
                            <p v-if="resourceErrors.to" class="text-red-400 text-xs mt-1">{{ resourceErrors.to }}</p>
                        </div>
                        <PrimaryButton
                            :disabled="resourceSending || selectedCount === 0"
                            class="shrink-0"
                            @click="submitResource">
                            {{ resourceSending
                                ? 'Sending…'
                                : selectedCount === 0
                                    ? 'Select servers below'
                                    : `Send to ${selectedCount} server${selectedCount > 1 ? 's' : ''}` }}
                        </PrimaryButton>
                    </div>

                    <p v-if="resourceErrors.servers" class="text-red-400 text-sm">{{ resourceErrors.servers }}</p>

                    <!-- Systems list -->
                    <div v-if="systems.length === 0" class="text-muted text-sm">No monitored systems found.</div>

                    <div v-else class="space-y-3">
                        <p class="text-muted text-xs uppercase tracking-wide">Select servers and configure metrics to include</p>

                        <div v-for="system in systems" :key="system.id"
                            class="border border-white/10 rounded-lg overflow-hidden">

                            <div class="flex items-center gap-3 px-4 py-3 cursor-pointer hover:bg-white/5 transition-colors"
                                @click="toggleSystem(system.id)">
                                <input type="checkbox"
                                    :checked="serverState[system.id]?.enabled"
                                    @click.stop="toggleSystem(system.id)"
                                    class="rounded border-white/20 bg-dark-card text-primary focus:ring-primary" />
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-light truncate">{{ system.name }}</p>
                                    <p v-if="system.url" class="text-xs text-muted truncate">{{ system.url }}</p>
                                </div>
                                <span v-if="serverState[system.id]?.enabled" class="text-xs text-theme-accent">
                                    {{ activeMetricCount(system.id) }} metric{{ activeMetricCount(system.id) !== 1 ? 's' : '' }} selected
                                </span>
                                <svg class="w-4 h-4 text-muted transition-transform"
                                    :class="serverState[system.id]?.enabled ? 'rotate-90' : ''"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                </svg>
                            </div>

                            <div v-if="serverState[system.id]?.enabled"
                                class="border-t border-white/10 divide-y divide-white/5">

                                <div v-for="metric in metrics" :key="metric.key"
                                    class="flex flex-wrap items-center gap-3 px-4 py-3">

                                    <label class="flex items-center gap-2 min-w-[110px] cursor-pointer">
                                        <input type="checkbox"
                                            :checked="serverState[system.id].metrics[metric.key].enabled"
                                            @change="serverState[system.id].metrics[metric.key].enabled = !serverState[system.id].metrics[metric.key].enabled"
                                            class="rounded border-white/20 bg-dark-card text-primary focus:ring-primary" />
                                        <span class="text-sm text-light">{{ metric.label }}</span>
                                    </label>

                                    <template v-if="serverState[system.id].metrics[metric.key].enabled">
                                        <div class="flex items-center gap-1">
                                            <span class="text-xs text-muted">Value</span>
                                            <input type="number"
                                                v-model.number="serverState[system.id].metrics[metric.key].value"
                                                min="0" max="100" step="0.1"
                                                class="w-20 rounded border text-sm px-2 py-1 focus:outline-none"
                                                style="background: var(--bg-card); color: var(--text-primary); border-color: rgba(255,255,255,0.15);" />
                                            <span class="text-xs text-muted">%</span>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <span class="text-xs text-muted">Threshold</span>
                                            <select v-model.number="serverState[system.id].metrics[metric.key].threshold"
                                                class="rounded border text-sm px-2 py-1 focus:outline-none"
                                                style="background: var(--bg-card); color: var(--text-primary); border-color: rgba(255,255,255,0.15);">
                                                <option :value="50">50%</option>
                                                <option :value="75">75%</option>
                                                <option :value="90">90%</option>
                                            </select>
                                        </div>
                                        <span class="text-xs px-2 py-0.5 rounded font-medium"
                                            :class="serverState[system.id].metrics[metric.key].threshold >= 90
                                                ? 'bg-red-500/20 text-red-400'
                                                : serverState[system.id].metrics[metric.key].threshold >= 75
                                                    ? 'bg-yellow-500/20 text-yellow-400'
                                                    : 'bg-blue-500/20 text-blue-400'">
                                            {{ serverState[system.id].metrics[metric.key].threshold >= 90 ? 'Critical' : serverState[system.id].metrics[metric.key].threshold >= 75 ? 'Warning' : 'Low' }}
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ── Telegram tab ── -->
                <div v-if="activeTab === 'telegram'"
                    class="bg-dark-card border border-white/10 rounded-lg p-6 space-y-6">

                    <!-- How-to note -->
                    <div class="flex gap-3 bg-blue-500/10 border border-blue-500/20 rounded-lg px-4 py-3 text-sm text-blue-300">
                        <svg class="w-4 h-4 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M13 16h-1v-4h-1m1-4h.01M12 2a10 10 0 110 20A10 10 0 0112 2z" />
                        </svg>
                        <div class="space-y-1">
                            <p class="font-medium text-blue-200">How to send a test notification</p>
                            <ol class="list-decimal list-inside space-y-0.5 text-blue-300/80">
                                <li>Select a Telegram config (bot + chat) from the list below.</li>
                                <li>Choose a pre-built message type or write a <strong class="text-blue-200">Custom</strong> message.</li>
                                <li>Click <strong class="text-blue-200">Send Notification</strong> — the result is shown at the top of the page.</li>
                                <li>Inactive configs are shown but cannot be used — enable them in <a :href="route('settings.telegram')" class="underline hover:text-blue-100">Telegram Settings</a> first.</li>
                            </ol>
                        </div>
                    </div>

                    <!-- No configs -->
                    <div v-if="telegramConfigs.length === 0"
                        class="text-muted text-sm text-center py-8">
                        No Telegram configs found.
                        <a :href="route('settings.telegram')" class="text-theme-accent underline ml-1">Add one in Telegram Settings.</a>
                    </div>

                    <template v-else>
                        <!-- Config cards -->
                        <div class="space-y-2">
                            <p class="text-muted text-xs uppercase tracking-wide">Select a config</p>
                            <div v-for="cfg in telegramConfigs" :key="cfg.id"
                                class="flex items-center gap-3 px-4 py-3 rounded-lg border transition-colors cursor-pointer"
                                :class="tgForm.config_name === cfg.name && cfg.is_active
                                    ? 'border-theme-accent bg-white/5'
                                    : 'border-white/10 hover:bg-white/5'"
                                @click="cfg.is_active ? tgForm.config_name = cfg.name : null">

                                <input type="radio"
                                    :value="cfg.name"
                                    v-model="tgForm.config_name"
                                    :disabled="!cfg.is_active"
                                    class="text-primary focus:ring-primary border-white/20 bg-dark-card" />

                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-medium text-light">{{ cfg.name }}</span>
                                        <span class="text-xs px-1.5 py-0.5 rounded font-medium"
                                            :class="cfg.is_active
                                                ? 'bg-green-500/20 text-green-400'
                                                : 'bg-white/10 text-muted'">
                                            {{ cfg.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </div>
                                    <p v-if="cfg.description" class="text-xs text-muted mt-0.5">{{ cfg.description }}</p>
                                    <p class="text-xs text-muted mt-0.5">Chat ID: {{ cfg.chat_id }}</p>
                                </div>

                                <a :href="route('settings.telegram-configs.show', cfg.name)"
                                    @click.stop
                                    class="text-xs text-muted hover:text-light underline shrink-0">
                                    Settings
                                </a>
                            </div>
                        </div>

                        <!-- Message type -->
                        <div class="space-y-2">
                            <p class="text-muted text-xs uppercase tracking-wide">Message type</p>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <button v-for="mt in messageTypes" :key="mt.key"
                                    type="button"
                                    @click="tgForm.message_type = mt.key"
                                    class="px-3 py-2 rounded-lg border text-sm transition-colors text-left"
                                    :class="tgForm.message_type === mt.key
                                        ? 'border-theme-accent bg-white/5 text-light'
                                        : 'border-white/10 text-muted hover:text-light hover:bg-white/5'">
                                    <span class="block text-base leading-none mb-1">{{ mt.icon }}</span>
                                    {{ mt.label }}
                                </button>
                            </div>
                        </div>

                        <!-- Custom message textarea -->
                        <div v-if="tgForm.message_type === 'custom'" class="space-y-1">
                            <InputLabel for="tg-custom" value="Custom message (plain text)" />
                            <textarea
                                id="tg-custom"
                                v-model="tgForm.custom_message"
                                rows="4"
                                placeholder="Enter your message here…"
                                class="w-full rounded-lg border text-sm px-3 py-2 focus:outline-none resize-none"
                                style="background: var(--bg-card); color: var(--text-primary); border-color: rgba(255,255,255,0.15);">
                            </textarea>
                            <p class="text-xs text-muted">Plain text only — special characters are sent as-is.</p>
                            <InputError :message="tgForm.errors.custom_message" />
                        </div>

                        <!-- Errors -->
                        <InputError :message="tgForm.errors.config_name" />
                        <InputError :message="tgForm.errors.message_type" />

                        <!-- Send button -->
                        <div class="flex justify-end">
                            <PrimaryButton
                                :disabled="tgForm.processing || !tgForm.config_name"
                                @click="submitTelegram">
                                {{ tgForm.processing ? 'Sending…' : 'Send Notification' }}
                            </PrimaryButton>
                        </div>
                    </template>
                </div>

            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps({
    systems:         Array,
    telegramConfigs: Array,
    mailer:          String,
    mailerHost:      String,
});

// ── Tabs ──────────────────────────────────────────────────────────────────────
const tabs = [
    { key: 'telegram',           label: '✈ Telegram' },
    { key: 'resource-threshold', label: 'Resource Threshold' },
    { key: 'site-down',          label: 'Site Down Alert' },
    { key: 'site-up',            label: 'Site Up Alert' },
    { key: 'welcome',            label: 'Welcome Email' },
];

const activeTab = ref('telegram');
const currentTab    = computed(() => tabs.find(t => t.key === activeTab.value));
const isSimpleEmailTab = computed(() =>
    ['site-down', 'site-up', 'welcome'].includes(activeTab.value)
);

// ── Simple emails ─────────────────────────────────────────────────────────────
const simpleForm = useForm({ to: '', type: '' });

const submitSimple = () => {
    simpleForm.type = activeTab.value;
    simpleForm.post(route('settings.email-test.send'), { preserveScroll: true });
};

// ── Resource threshold ────────────────────────────────────────────────────────
const metrics = [
    { key: 'cpu',  label: 'CPU'  },
    { key: 'ram',  label: 'RAM'  },
    { key: 'disk', label: 'Disk' },
];
const metricLabels = { cpu: 'CPU Usage', ram: 'RAM Usage', disk: 'Disk Usage' };

const serverState = reactive({});
props.systems.forEach(s => {
    serverState[s.id] = {
        enabled: false,
        metrics: {
            cpu:  { enabled: false, value: 85, threshold: 75 },
            ram:  { enabled: false, value: 80, threshold: 75 },
            disk: { enabled: false, value: 55, threshold: 50 },
        },
    };
});

const toggleSystem       = (id) => { serverState[id].enabled = !serverState[id].enabled; };
const activeMetricCount  = (id) => Object.values(serverState[id]?.metrics ?? {}).filter(m => m.enabled).length;
const selectedCount      = computed(() => props.systems.filter(s => serverState[s.id]?.enabled).length);

const resourceTo      = ref('');
const resourceSending = ref(false);
const resourceErrors  = ref({});

const submitResource = () => {
    resourceErrors.value = {};
    if (!resourceTo.value) { resourceErrors.value.to = 'Recipient email is required.'; return; }

    const servers = props.systems
        .filter(s => serverState[s.id]?.enabled)
        .map(s => ({
            system_id: s.id,
            metrics: Object.entries(serverState[s.id].metrics)
                .filter(([, m]) => m.enabled)
                .map(([key, m]) => ({ label: metricLabels[key], value: m.value, threshold: m.threshold })),
        }))
        .filter(s => s.metrics.length > 0);

    if (!servers.length) {
        resourceErrors.value.servers = 'Select at least one server with at least one metric enabled.';
        return;
    }

    resourceSending.value = true;
    router.post(route('settings.email-test.send'), {
        type: 'resource-threshold', to: resourceTo.value, servers,
    }, {
        onFinish: () => { resourceSending.value = false; },
        onError:  (e) => { resourceErrors.value = e; },
        preserveScroll: true,
    });
};

// ── Telegram ──────────────────────────────────────────────────────────────────
const messageTypes = [
    { key: 'site-down',          icon: '🚨', label: 'Site Down' },
    { key: 'site-up',            icon: '✅', label: 'Site Up' },
    { key: 'resource-threshold', icon: '⚠️', label: 'Resource Alert' },
    { key: 'custom',             icon: '✏️', label: 'Custom' },
];

const tgForm = useForm({
    config_name:    '',
    message_type:   'site-down',
    custom_message: '',
});

const submitTelegram = () => {
    tgForm.post(route('settings.email-test.telegram'), { preserveScroll: true });
};
</script>
