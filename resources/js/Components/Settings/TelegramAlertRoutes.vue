<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import CardSaveBar from '@/Components/Settings/CardSaveBar.vue';
import InputError from '@/Components/InputError.vue';
import { useConfirm } from '@/composables/useConfirm';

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
const OUTAGES = 'outages';

const saved = () => Object.fromEntries(props.routes.map((row) => [row.type, row.is_off ? OFF : row.telegram_config_id ?? DEFAULT]));

const form = useForm({ choices: saved() });

const nameOf = (id) => props.channels.find((channel) => channel.id === id && channel.is_active)?.name;
const groups = computed(() => [
    { name: 'Sites and servers', rows: props.routes.filter((row) => row.about_system) },
    { name: 'Whole fleet', rows: props.routes.filter((row) => !row.about_system) },
]);

// A system's default may be its environment's channel, so only the fleet's has a name.
const defaultLabel = (row) => row.about_system ? 'Default' : `Default (${nameOf(props.monitoringChannelId) ?? 'no channel'})`;

// Active channels, plus the row's own when it is no longer active.
const options = (choice) => props.channels.filter((channel) => channel.is_active || channel.id === choice);

// The buttons under a down alert need the channel's webhook.
const withoutButtons = computed(() => {
    const picked = props.channels.find((channel) => channel.id === form.choices[OUTAGES]);

    return picked?.is_active && !picked.webhook_connected_at ? [picked.name] : [];
});

const { confirm } = useConfirm();

const save = async () => {
    const before = saved();

    if (form.choices[OUTAGES] === OFF && before[OUTAGES] !== OFF) {
        const sure = await confirm({
            title: 'Stop outage messages on Telegram?',
            message: 'Nobody will get a Telegram message when a site or server goes down. Emails, the Alerts page and on-call escalation carry on.',
            confirmText: 'Turn off',
            cancelText: 'Keep sending',
        });
        if (!sure) return;
    }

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
            Pick where each type of message goes. Default uses the environment's channel
            (General, Alerts by environment), then the monitoring alerts channel.
            A site with its own channel keeps using it. Off stops the Telegram message for every site,
            those with their own channel included; emails and the Alerts page carry on.
        </p>

        <template v-for="group in groups" :key="group.name">
            <h5 class="route-group">{{ group.name }}</h5>
            <div v-for="row in group.rows" :key="row.type" class="route-row">
                <div class="route-row__about">
                    <p class="text-sm font-medium text-light">{{ row.label }}</p>
                    <p class="text-xs text-muted">{{ row.description }}</p>
                    <p v-if="row.type === OUTAGES && withoutButtons.length" class="route-row__warning">
                        No Acknowledge or Mute buttons in {{ withoutButtons.join(', ') }}: its webhook is not connected.
                    </p>
                </div>
                <div class="route-row__choice">
                    <select
                        :id="`route-${row.type}`"
                        v-model="form.choices[row.type]"
                        class="route-pick"
                        :aria-label="`${row.label} channel`"
                        :disabled="form.processing"
                    >
                        <option :value="DEFAULT">{{ defaultLabel(row) }}</option>
                        <option v-for="channel in options(form.choices[row.type])" :key="channel.id" :value="channel.id">
                            {{ channel.name }}{{ channel.is_active ? '' : ' (turned off, using the default)' }}
                        </option>
                        <option :value="OFF">Off</option>
                    </select>
                </div>
            </div>
        </template>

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

.route-group {
    margin-top: 1.25rem;
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 600;
}

.route-row__warning {
    margin-top: 0.375rem;
    color: var(--status-warning);
    font-size: 0.75rem;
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
