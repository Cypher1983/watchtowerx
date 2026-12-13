<script setup>
import { reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { useConfirm } from '@/composables/useConfirm.js';

// A site's recurring maintenance windows: on chosen weekdays, from a time, for
// so many minutes. While one is open, alerts are muted as for a window set by hand.
const props = defineProps({
    siteId: { type: Number, required: true },
    schedules: { type: Array, default: () => [] },
    canEdit: { type: Boolean, default: false },
});

const { formatDateTime } = useDateTime();
const { confirm } = useConfirm();

// Monday first, as people read a week; values are Carbon's (0 = Sunday).
const WEEKDAYS = [
    { value: 1, label: 'Mon' }, { value: 2, label: 'Tue' }, { value: 3, label: 'Wed' },
    { value: 4, label: 'Thu' }, { value: 5, label: 'Fri' }, { value: 6, label: 'Sat' }, { value: 0, label: 'Sun' },
];

const blank = () => ({ days: [], starts_at: '02:00', duration_minutes: 60, suppress_status_flips: false, note: '' });
const form = reactive(blank());
const errors = ref({});
const saving = ref(false);
const adding = ref(false);

const toggleDay = (value) => {
    form.days = form.days.includes(value) ? form.days.filter((d) => d !== value) : [...form.days, value];
};

const save = () => {
    saving.value = true;
    errors.value = {};
    router.post(route('monitored-sites.maintenance-schedules.store', props.siteId), { ...form }, {
        preserveScroll: true,
        onSuccess: () => { Object.assign(form, blank()); adding.value = false; },
        onError: (e) => { errors.value = e; },
        onFinish: () => { saving.value = false; },
    });
};

const toggle = (schedule) => {
    router.patch(route('monitored-sites.maintenance-schedules.toggle', [props.siteId, schedule.id]), {}, { preserveScroll: true });
};

const remove = async (schedule) => {
    const ok = await confirm({
        title: 'Remove this recurring window?',
        message: `${schedule.summary}. A window open now stays until it ends.`,
        confirmText: 'Remove',
    });
    if (ok) {
        router.delete(route('monitored-sites.maintenance-schedules.destroy', [props.siteId, schedule.id]), { preserveScroll: true });
    }
};
</script>

<template>
    <section aria-labelledby="site-maintenance-schedules" class="mt-8">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
            <h2 id="site-maintenance-schedules" class="text-base font-semibold text-light">Recurring maintenance</h2>
            <button v-if="canEdit && !adding" type="button" class="text-sm text-blue-400 hover:text-blue-300" @click="adding = true">Add a window</button>
        </div>
        <p class="text-xs text-muted mb-4">
            Alerts are muted while a window is open, for backups or patching that happen at the same time every week.
            Times are in the app's timezone.
        </p>

        <ul v-if="schedules.length" class="space-y-2 mb-4">
            <li v-for="schedule in schedules" :key="schedule.id" class="schedule-row" :class="{ 'opacity-60': !schedule.is_active }">
                <div class="min-w-0">
                    <p class="text-sm text-light">
                        {{ schedule.summary }}
                        <span v-if="schedule.open_now" class="ml-1 inline-flex px-2 py-0.5 text-xs rounded-full border text-amber-300 bg-amber-500/10 border-amber-500/30">open now</span>
                    </p>
                    <p class="text-xs text-muted mt-0.5">
                        <template v-if="schedule.is_active && schedule.next_start">Next: {{ formatDateTime(schedule.next_start) }}</template>
                        <template v-else-if="!schedule.is_active">Paused</template>
                        <template v-if="schedule.suppress_status_flips"> · Status flips suppressed</template>
                        <template v-if="schedule.note"> · {{ schedule.note }}</template>
                    </p>
                </div>
                <div v-if="canEdit" class="flex items-center gap-3 shrink-0">
                    <ToggleSwitch :label="`${schedule.summary} active`" :is-active="schedule.is_active" @toggle="toggle(schedule)" />
                    <button type="button" class="text-xs text-red-400 hover:text-red-300" @click="remove(schedule)">Remove</button>
                </div>
            </li>
        </ul>
        <p v-else-if="!adding" class="text-sm text-muted mb-4">No recurring windows.</p>

        <form v-if="canEdit && adding" class="schedule-form" @submit.prevent="save">
            <fieldset>
                <legend class="text-xs text-muted mb-1">Days</legend>
                <div class="flex flex-wrap gap-1">
                    <button
                        v-for="day in WEEKDAYS"
                        :key="day.value"
                        type="button"
                        class="day-chip"
                        :class="{ 'day-chip--on': form.days.includes(day.value) }"
                        :aria-pressed="form.days.includes(day.value)"
                        @click="toggleDay(day.value)"
                    >{{ day.label }}</button>
                </div>
                <p v-if="errors.days" class="text-xs text-red-400 mt-1" role="alert">{{ errors.days }}</p>
            </fieldset>
            <div class="flex flex-wrap gap-4">
                <label class="schedule-field">
                    <span>Starts at</span>
                    <input v-model="form.starts_at" type="time" required class="schedule-input">
                    <span v-if="errors.starts_at" class="text-xs text-red-400" role="alert">{{ errors.starts_at }}</span>
                </label>
                <label class="schedule-field">
                    <span>Minutes</span>
                    <input v-model.number="form.duration_minutes" type="number" min="1" max="1440" required class="schedule-input w-24">
                    <span v-if="errors.duration_minutes" class="text-xs text-red-400" role="alert">{{ errors.duration_minutes }}</span>
                </label>
                <label class="schedule-field grow">
                    <span>Note (optional)</span>
                    <input v-model="form.note" type="text" maxlength="255" placeholder="e.g. Nightly backup" class="schedule-input">
                </label>
            </div>
            <label class="flex items-center gap-2 text-sm text-light">
                <input v-model="form.suppress_status_flips" type="checkbox">
                Also keep the status from flipping to down
            </label>
            <div class="flex gap-2">
                <button type="submit" class="schedule-button schedule-button--primary" :disabled="saving">Add</button>
                <button type="button" class="schedule-button" @click="adding = false; errors = {}">Cancel</button>
            </div>
        </form>
    </section>
</template>

<style scoped>
.schedule-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    padding: 0.75rem 1rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background: var(--surface-subtle);
}

.schedule-form {
    display: flex;
    flex-direction: column;
    gap: 0.875rem;
    padding: 1rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
}

.schedule-field {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.schedule-input {
    padding: 0.4rem 0.5rem;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.8125rem;
}

.day-chip {
    padding: 0.3rem 0.6rem;
    border-radius: 999px;
    border: 1px solid var(--btn-default-border);
    color: var(--text-secondary);
    font-size: 0.75rem;
}

.day-chip--on {
    background: var(--accent-primary, #238636);
    border-color: transparent;
    color: #fff;
}

.schedule-button {
    padding: 0.45rem 0.9rem;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    color: var(--text-primary);
    font-size: 0.8125rem;
}

.schedule-button--primary {
    background: var(--accent-primary, #238636);
    border-color: transparent;
    color: #fff;
}
</style>
