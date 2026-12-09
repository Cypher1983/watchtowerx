<script setup>
import { reactive, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';

// Telegram, email and TV sound per environment, as AlertPolicy::all() gives them.
const props = defineProps({
    policies: { type: Array, required: true },
});

const CHANNELS = [
    { key: 'telegram', label: 'Telegram' },
    { key: 'email', label: 'Email' },
    { key: 'sound', label: 'TV sound' },
];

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

    const { telegram, email, sound } = local[environment];
    router.patch(route('settings.update-environment-alert-policy', environment), { telegram, email, sound }, {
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
            Every alert is still listed on the Alerts page.
        </p>
        <table class="policy-table">
            <thead>
                <tr>
                    <th scope="col">Environment</th>
                    <th v-for="channel in CHANNELS" :key="channel.key" scope="col">{{ channel.label }}</th>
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

.policy-table tbody tr:last-child th,
.policy-table tbody tr:last-child td {
    border-bottom: none;
}
</style>
