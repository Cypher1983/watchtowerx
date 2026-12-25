<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import CardSaveBar from '@/Components/Settings/CardSaveBar.vue';
import InputError from '@/Components/InputError.vue';

// The Telegram channel each type of alert goes to, as TelegramAlertRouter::all()
// gives them. A choice is a channel's id, OFF, or DEFAULT.
const props = defineProps({
    routes: { type: Array, required: true },
    // Every channel, active or not: a chosen one may have been turned off since.
    channels: { type: Array, default: () => [] },
    monitoringChannelId: { type: Number, default: null },
});

const DEFAULT = '';
const OFF = 'off';

const saved = () => Object.fromEntries(props.routes.map((row) => [row.type, row.is_off ? OFF : row.telegram_config_id ?? DEFAULT]));

const form = useForm({ choices: saved() });

const nameOf = (id) => props.channels.find((channel) => channel.id === id && channel.is_active)?.name;
const defaultLabel = computed(() => `Default (${nameOf(props.monitoringChannelId) ?? 'no channel'})`);

// Active channels, plus the row's own when it is no longer active.
const options = (choice) => props.channels.filter((channel) => channel.is_active || channel.id === choice);

const save = () => {
    const before = saved();

    form
        .transform(({ choices }) => ({
            routes: Object.entries(choices)
                .filter(([type, choice]) => choice !== before[type])
                .map(([type, choice]) => ({
                    alert_type: type,
                    telegram_config_id: typeof choice === 'number' ? choice : null,
                    is_off: choice === OFF,
                })),
        }))
        .patch(route('settings.update-telegram-alert-routes'), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => form.defaults(),
        });
};

const error = computed(() => Object.values(form.errors)[0]);
</script>

<template>
    <form class="settings-card" @submit.prevent="save">
        <h4 class="settings-card-title">Channels by alert type</h4>
        <p class="settings-card-desc">
            Pick where each message goes. Default uses the monitoring alerts channel (General).
            Off stops the Telegram message only.
        </p>

        <div v-for="row in routes" :key="row.type" class="route-row">
            <div class="route-row__about">
                <p class="text-sm font-medium text-light">{{ row.label }}</p>
                <p class="text-xs text-muted">{{ row.description }}</p>
            </div>
            <div class="route-row__choice">
                <select
                    :id="`route-${row.type}`"
                    v-model="form.choices[row.type]"
                    class="route-pick"
                    :aria-label="`${row.label} channel`"
                    :disabled="form.processing"
                >
                    <option :value="DEFAULT">{{ defaultLabel }}</option>
                    <option v-for="channel in options(form.choices[row.type])" :key="channel.id" :value="channel.id">
                        {{ channel.name }}{{ channel.is_active ? '' : ' (turned off, using the default)' }}
                    </option>
                    <option :value="OFF">Off</option>
                </select>
            </div>
        </div>

        <InputError :message="error" class="mt-3" />
        <CardSaveBar :dirty="form.isDirty" :processing="form.processing" @discard="form.reset()" />
    </form>
</template>

<style scoped>
.settings-card {
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    padding: 1.25rem;
}

.settings-card-title {
    margin-bottom: 0.375rem;
    color: var(--text-primary);
    font-size: 1rem;
    font-weight: 600;
}

.settings-card-desc {
    margin-bottom: 0.5rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.route-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 1rem;
    padding: 0.875rem 0;
    border-bottom: 1px solid var(--border-secondary);
}

.route-row__about {
    flex: 2 1 14rem;
    min-width: 0;
}

.route-row__choice {
    flex: 1 1 9rem;
    min-width: 0;
    max-width: 20rem;
}

.route-pick {
    width: 100%;
    padding: 0.5rem 0.625rem;
    border: 1px solid var(--btn-default-border);
    border-radius: 8px;
    background-color: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.875rem;
}

.route-pick:disabled {
    opacity: 0.5;
}
</style>
