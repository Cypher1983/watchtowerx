<script setup>
import { reactive, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import SidePanel from '@/Components/SidePanel.vue';

// The settings of one cron job (CronJobSettingsController), in a side panel.
const props = defineProps({
    job: { type: Object, default: null },
    siteId: { type: Number, required: true },
});

const emit = defineEmits(['close']);

const CRITICALITIES = [
    { value: 'low', label: 'Low' },
    { value: 'normal', label: 'Normal' },
    { value: 'high', label: 'High' },
    { value: 'critical', label: 'Critical' },
];

const form = reactive({});
const errors = ref({});
const saving = ref(false);

const fill = (job) => Object.assign(form, {
    display_name: job?.display_name ?? '',
    owner: job?.owner ?? '',
    criticality: job?.criticality ?? 'normal',
    notify_on_success: job?.notify_on_success ?? false,
    must_succeed_within_hours: job?.must_succeed_within_hours ?? '',
    max_run_minutes: job?.max_run_minutes ?? '',
    muted: job?.muted ?? false,
});

watch(() => props.job, (job) => { fill(job); errors.value = {}; }, { immediate: true });

const blankToNull = (value) => (value === '' ? null : value);

const save = () => {
    saving.value = true;
    errors.value = {};
    router.patch(route('monitored-sites.cron-jobs.update', [props.siteId, props.job.id]), {
        ...form,
        display_name: blankToNull(form.display_name),
        owner: blankToNull(form.owner),
        must_succeed_within_hours: blankToNull(form.must_succeed_within_hours),
        max_run_minutes: blankToNull(form.max_run_minutes),
    }, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onError: (e) => { errors.value = e; },
        onFinish: () => { saving.value = false; },
    });
};
</script>

<template>
    <SidePanel :open="job !== null" :title="job?.name ?? ''" eyebrow="Cron job settings" @close="emit('close')">
        <form v-if="job" id="cron-job-settings" class="settings-form" @submit.prevent="save">
            <label class="settings-field">
                <span>Friendly name</span>
                <input v-model="form.display_name" type="text" maxlength="100" :placeholder="job.name" class="settings-input">
                <span v-if="errors.display_name" class="settings-error" role="alert">{{ errors.display_name }}</span>
            </label>
            <label class="settings-field">
                <span>Owner</span>
                <input v-model="form.owner" type="text" maxlength="100" placeholder="e.g. Ops team" class="settings-input">
                <span v-if="errors.owner" class="settings-error" role="alert">{{ errors.owner }}</span>
            </label>
            <label class="settings-field">
                <span>Criticality</span>
                <select v-model="form.criticality" class="settings-input">
                    <option v-for="option in CRITICALITIES" :key="option.value" :value="option.value">{{ option.label }}</option>
                </select>
            </label>
            <label class="settings-field">
                <span>Must succeed within (hours)</span>
                <input v-model.number="form.must_succeed_within_hours" type="number" min="1" max="720" placeholder="No limit" class="settings-input">
                <span class="settings-hint">Alert when the job has not succeeded for this long, e.g. 26 for a nightly backup.</span>
                <span v-if="errors.must_succeed_within_hours" class="settings-error" role="alert">{{ errors.must_succeed_within_hours }}</span>
            </label>
            <label class="settings-field">
                <span>Longest run (minutes)</span>
                <input v-model.number="form.max_run_minutes" type="number" min="1" max="10080" placeholder="No limit" class="settings-input">
                <span class="settings-hint">Alert when a run is still going after this long.</span>
                <span v-if="errors.max_run_minutes" class="settings-error" role="alert">{{ errors.max_run_minutes }}</span>
            </label>
            <label class="settings-check">
                <input v-model="form.notify_on_success" type="checkbox">
                Announce each success
                <span class="settings-hint">A quiet Telegram message when a run succeeds.</span>
            </label>
            <label class="settings-check">
                <input v-model="form.muted" type="checkbox">
                Mute this job's alerts
            </label>
        </form>

        <template #footer>
            <button type="submit" form="cron-job-settings" class="settings-button settings-button--primary" :disabled="saving">Save</button>
            <button type="button" class="settings-button" @click="emit('close')">Cancel</button>
        </template>
    </SidePanel>
</template>

<style scoped>
.settings-form {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.settings-field {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.settings-input {
    padding: 0.4rem 0.5rem;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.875rem;
}

.settings-hint {
    font-size: 0.75rem;
}

.settings-error {
    color: var(--status-error);
}

.settings-check {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem 0.5rem;
    font-size: 0.875rem;
    color: var(--text-primary);
}

.settings-check .settings-hint {
    flex-basis: 100%;
    padding-left: 1.5rem;
    color: var(--text-secondary);
}

.settings-button {
    padding: 0.4rem 0.9rem;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.875rem;
}

.settings-button--primary {
    background: var(--text-accent);
    border-color: var(--text-accent);
    color: var(--bg-card);
}

.settings-button:disabled {
    opacity: 0.6;
}
</style>
