<script setup>
import { reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';

// Telegram, email and TV sound per environment, as AlertPolicy::all() gives
// them, and the Telegram channel each environment's alerts go to.
const props = defineProps({
    policies: { type: Array, required: true },
    channels: { type: Array, default: () => [] },
    // Names of the users escalations page now.
    onCall: { type: Array, default: () => [] },
});

const CHANNELS = [
    { key: 'telegram', label: 'Telegram' },
    { key: 'email', label: 'Email' },
    { key: 'sound', label: 'TV sound' },
    { key: 'isp_email', label: 'ISP email' },
];

// The switches every save sends, so none is reset by another.
const switches = (policy) => ({
    telegram: policy.telegram,
    email: policy.email,
    sound: policy.sound,
    isp_email: Boolean(policy.isp_email),
});

// Switched at once, put back if the save fails.
const local = reactive({});
const saving = reactive({});
watch(() => props.policies, (policies) => {
    policies.forEach((policy) => { local[policy.environment] = { ...policy }; });
}, { immediate: true });

const toggle = (environment, channel) => {
    if (saving[environment]) return;
    const previous = { ...local[environment] };
    local[environment][channel] = !previous[channel];
    saving[environment] = true;

    const policySwitches = switches(local[environment]);
    router.patch(route('settings.update-environment-alert-policy', environment), { ...policySwitches }, {
        preserveState: true,
        preserveScroll: true,
        onError: () => { local[environment] = previous; },
        onFinish: () => { saving[environment] = false; },
    });
};

// Quiet hours: Telegram alerts arrive without a sound, except a first down
// alert. Saved once both times are set, or both cleared.
const quietErrors = reactive({});
const saveQuiet = (environment) => {
    const policy = local[environment];
    const from = policy.quiet_from || null;
    const until = policy.quiet_until || null;
    if (saving[environment] || (from === null) !== (until === null)) return;

    saving[environment] = true;
    quietErrors[environment] = '';
    const policySwitches = switches(policy);
    router.patch(route('settings.update-environment-alert-policy', environment), { ...policySwitches, quiet_from: from, quiet_until: until }, {
        preserveState: true,
        preserveScroll: true,
        onError: (errors) => { quietErrors[environment] = errors.quiet_until || errors.quiet_from || 'Could not save the quiet hours.'; },
        onFinish: () => { saving[environment] = false; },
    });
};

// Escalation: minutes an outage may go unacknowledged before the people on
// call are paged. Blank: never.
const escalationErrors = reactive({});
const saveEscalation = (environment) => {
    if (saving[environment]) return;
    const policy = local[environment];
    const raw = policy.escalate_after_minutes;
    const minutes = raw === '' || raw === null || raw === undefined ? null : Number(raw);

    saving[environment] = true;
    escalationErrors[environment] = '';
    const policySwitches = switches(policy);
    router.patch(route('settings.update-environment-alert-policy', environment), { ...policySwitches, escalate_after_minutes: minutes }, {
        preserveState: true,
        preserveScroll: true,
        onError: (errors) => { escalationErrors[environment] = errors.escalate_after_minutes || 'Could not save the escalation.'; },
        onFinish: () => { saving[environment] = false; },
    });
};

// Null keeps the monitoring alerts channel; a site's own channel still wins.
const pickChannel = (environment, value) => {
    if (saving[environment]) return;
    const previous = { ...local[environment] };
    local[environment].telegram_config_id = value;
    saving[environment] = true;

    const policySwitches = switches(local[environment]);
    router.patch(route('settings.update-environment-alert-policy', environment), { ...policySwitches, telegram_config_id: value }, {
        preserveState: true,
        preserveScroll: true,
        onError: () => { local[environment] = previous; },
        onFinish: () => { saving[environment] = false; },
    });
};
</script>

<template>
    <div class="settings-card">
        <h4 class="settings-card-title">Alerts by environment</h4>
        <p class="settings-card-desc">
            Where each environment's alerts go, while Telegram and email notifications are on overall.
            The Telegram channel applies to sites without a channel of their own.
            During quiet hours Telegram alerts arrive without a sound, except a site's or server's first down alert.
            Every alert is still listed on the Alerts page.
            An outage nobody acknowledges within an environment's escalation time pages the people on call,
            by Telegram (when linked) and email.
            ISP email lets WatchTowerX email the ISPs set to automatic about this environment's outages.
        </p>
        <p class="settings-card-desc">
            On call now: <strong v-if="onCall.length">{{ onCall.join(', ') }}</strong><span v-else>nobody</span>.
            People turn it on or off on their Profile page.
        </p>
        <table class="policy-table">
            <thead>
                <tr>
                    <th scope="col">Environment</th>
                    <th v-for="channel in CHANNELS" :key="channel.key" scope="col">{{ channel.label }}</th>
                    <th scope="col">Telegram channel</th>
                    <th scope="col">Quiet hours</th>
                    <th scope="col">Escalate after</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="policy in policies" :key="policy.environment">
                    <th scope="row">{{ policy.environment }}</th>
                    <td v-for="channel in CHANNELS" :key="channel.key">
                        <ToggleSwitch
                            :label="`${policy.environment} ${channel.label}`"
                            :is-active="Boolean(local[policy.environment]?.[channel.key])"
                            :disabled="Boolean(saving[policy.environment])"
                            @toggle="toggle(policy.environment, channel.key)"
                        />
                    </td>
                    <td>
                        <select
                            class="channel-pick"
                            :aria-label="`${policy.environment} Telegram channel`"
                            :value="local[policy.environment]?.telegram_config_id ?? ''"
                            :disabled="Boolean(saving[policy.environment]) || !local[policy.environment]?.telegram"
                            @change="pickChannel(policy.environment, $event.target.value === '' ? null : Number($event.target.value))"
                        >
                            <option value="">Monitoring alerts channel</option>
                            <option v-for="channel in props.channels" :key="channel.id" :value="channel.id">{{ channel.name }}</option>
                        </select>
                    </td>
                    <td>
                        <div class="quiet-hours">
                            <input
                                v-model="local[policy.environment].quiet_from"
                                type="time"
                                class="channel-pick"
                                :aria-label="`${policy.environment} quiet from`"
                                :disabled="Boolean(saving[policy.environment])"
                                @change="saveQuiet(policy.environment)"
                            >
                            <span class="text-muted">to</span>
                            <input
                                v-model="local[policy.environment].quiet_until"
                                type="time"
                                class="channel-pick"
                                :aria-label="`${policy.environment} quiet until`"
                                :disabled="Boolean(saving[policy.environment])"
                                @change="saveQuiet(policy.environment)"
                            >
                        </div>
                        <p v-if="quietErrors[policy.environment]" class="text-xs text-red-400 mt-1" role="alert">{{ quietErrors[policy.environment] }}</p>
                    </td>
                    <td>
                        <div class="quiet-hours">
                            <input
                                v-model="local[policy.environment].escalate_after_minutes"
                                type="number"
                                min="1"
                                max="1440"
                                placeholder="Never"
                                class="channel-pick escalation-minutes"
                                :aria-label="`${policy.environment} escalate after minutes`"
                                :disabled="Boolean(saving[policy.environment])"
                                @change="saveEscalation(policy.environment)"
                            >
                            <span class="text-muted">min</span>
                        </div>
                        <p v-if="escalationErrors[policy.environment]" class="text-xs text-red-400 mt-1" role="alert">{{ escalationErrors[policy.environment] }}</p>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style scoped>
.policy-table {
    width: 100%;
    border-collapse: collapse;
}

.policy-table th,
.policy-table td {
    padding: 0.75rem 0.5rem;
    border-bottom: 1px solid var(--border-secondary);
    text-align: left;
    font-size: 0.875rem;
}

.policy-table thead th {
    color: var(--text-secondary);
    font-weight: 500;
    font-size: 0.75rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.policy-table tbody th {
    color: var(--text-primary);
    font-weight: 500;
}

.channel-pick {
    max-width: 14rem;
    padding: 0.35rem 0.5rem;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.8125rem;
}

.quiet-hours {
    display: flex;
    align-items: center;
    gap: 0.375rem;
}

.escalation-minutes {
    width: 5.5rem;
}

.channel-pick:disabled {
    opacity: 0.5;
}

.policy-table tbody tr:last-child th,
.policy-table tbody tr:last-child td {
    border-bottom: none;
}
</style>
