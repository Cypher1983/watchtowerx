<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputError from '@/Components/InputError.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { ALERT_SOUNDS, useAlertSounds } from '@/composables/useAlertSounds.js';
import { useAppConfig } from '@/composables/useAppConfig.js';
import { useDateTime } from '@/composables/useDateTime.js';

const props = defineProps({
    // The library, deleted sounds too: { id, name, mime_type, size_bytes, uploaded_by, created_at, deleted_at, url }.
    sounds: { type: Array, default: () => [] },
    // Every event's setting, most severe first: { event_key, is_enabled, alert_sound_id, volume }.
    events: { type: Array, default: () => [] },
});

const BYTES_PER_KB = 1024;
const ACCEPT = '.mp3,.wav,.ogg,audio/mpeg,audio/wav,audio/ogg';

const { isEnabled } = useAppConfig();
const { formatDateTime } = useDateTime();
const { preview } = useAlertSounds();

const labelOf = Object.fromEntries(ALERT_SOUNDS.map((sound) => [sound.key, sound.label]));
const activeSounds = computed(() => props.sounds.filter((sound) => !sound.deleted_at));
const soundById = computed(() => Object.fromEntries(props.sounds.map((sound) => [sound.id, sound])));
const sizeOf = (bytes) => `${Math.max(1, Math.round(bytes / BYTES_PER_KB))} KB`;

// ── Master switch ────────────────────────────────────────────────────────────
const switching = ref(false);
const toggleSounds = () => {
    switching.value = true;
    router.patch(route('settings.alert-sounds.switch'), {}, { preserveScroll: true, onFinish: () => { switching.value = false; } });
};

// ── Event sounds ─────────────────────────────────────────────────────────────
const eventsForm = useForm({ events: props.events.map((event) => ({ ...event })) });
// Once saved, what was saved is the form's new starting point.
const saveEvents = () => eventsForm.put(route('settings.alert-sounds.events.update'), {
    preserveScroll: true,
    onSuccess: () => eventsForm.defaults(),
});
// A chosen sound that has since been deleted plays the tone; say so.
const chosenDeleted = (event) => event.alert_sound_id !== null && soundById.value[event.alert_sound_id]?.deleted_at;
const previewEvent = (event) => preview(event.event_key, {
    url: chosenDeleted(event) ? null : soundById.value[event.alert_sound_id]?.url ?? null,
    volume: event.volume,
});

// ── Library ──────────────────────────────────────────────────────────────────
const showDeleted = ref(false);
const listed = computed(() => (showDeleted.value ? props.sounds : activeSounds.value));

const uploadForm = useForm({ name: '', file: null });
const uploadInput = ref(null);
const upload = () => uploadForm.post(route('settings.alert-sounds.store'), {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => {
        uploadForm.reset();
        if (uploadInput.value) uploadInput.value.value = '';
    },
});

// One sound is edited at a time, in its row: a new name, and a new file if given.
const editing = ref(null);
const editForm = useForm({ name: '', file: null, _method: 'put' });
const startEdit = (sound) => {
    editing.value = sound.id;
    editForm.clearErrors();
    editForm.name = sound.name;
    editForm.file = null;
};
const saveEdit = (sound) => editForm.post(route('settings.alert-sounds.update', sound.id), {
    preserveScroll: true,
    forceFormData: true,
    onSuccess: () => { editing.value = null; },
});

const toDelete = ref(null);
const confirmDelete = () => router.delete(route('settings.alert-sounds.destroy', toDelete.value.id), {
    preserveScroll: true,
    onFinish: () => { toDelete.value = null; },
});
const restore = (sound) => router.patch(route('settings.alert-sounds.restore', sound.id), {}, { preserveScroll: true });
// Events using a sound, by label, so deleting it says what falls back to the tone.
const usedBy = (sound) => eventsForm.events.filter((event) => event.alert_sound_id === sound.id).map((event) => labelOf[event.event_key]);
</script>

<template>
    <Head title="Alert Sounds" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-light">Alert sounds</h1>
            <p class="text-sm text-muted mt-1">What the Ops Board TV screens play for each kind of event</p>
        </template>

        <SettingsShell>
            <div class="flex flex-col gap-6">
                <!-- Master switch -->
                <section class="sounds-card flex items-center justify-between gap-4" aria-labelledby="sounds-switch">
                    <div>
                        <h2 id="sounds-switch" class="text-sm font-medium text-light">Ops Board sounds</h2>
                        <p class="text-xs text-muted mt-1">While off, every TV screen stays silent, whatever its own sound button says.</p>
                    </div>
                    <ToggleSwitch label="Ops Board sounds" :is-active="isEnabled('ops_board_sounds')" :disabled="switching" @toggle="toggleSounds" />
                </section>

                <!-- Event sounds -->
                <section class="sounds-card" aria-labelledby="sounds-events" :class="{ 'opacity-60': !isEnabled('ops_board_sounds') }">
                    <h2 id="sounds-events" class="text-base font-semibold text-light">Event sounds</h2>
                    <p class="text-sm text-muted mt-1 mb-4">Most severe first. When several events arrive together, the TV plays only the most severe.</p>
                    <form @submit.prevent="saveEvents">
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-xs text-muted uppercase tracking-wider text-left">
                                    <tr>
                                        <th scope="col" class="py-2 pr-4">Event</th>
                                        <th scope="col" class="py-2 pr-4">On</th>
                                        <th scope="col" class="py-2 pr-4">Sound</th>
                                        <th scope="col" class="py-2 pr-4">Volume</th>
                                        <th scope="col" class="py-2"><span class="sr-only">Preview</span></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-(--border-primary)">
                                    <tr v-for="(event, index) in eventsForm.events" :key="event.event_key" :class="{ 'opacity-60': !event.is_enabled }">
                                        <td class="py-2 pr-4 text-light font-medium">{{ labelOf[event.event_key] ?? event.event_key }}</td>
                                        <td class="py-2 pr-4">
                                            <ToggleSwitch :label="`${labelOf[event.event_key]} on`" :is-active="event.is_enabled" @toggle="event.is_enabled = !event.is_enabled" />
                                        </td>
                                        <td class="py-2 pr-4">
                                            <select v-model="event.alert_sound_id" class="sounds-select" :aria-label="`${labelOf[event.event_key]} sound`">
                                                <option :value="null">Built-in tone</option>
                                                <option v-for="sound in activeSounds" :key="sound.id" :value="sound.id">{{ sound.name }}</option>
                                                <option v-if="chosenDeleted(event)" :value="event.alert_sound_id" disabled>{{ soundById[event.alert_sound_id].name }} (deleted)</option>
                                            </select>
                                            <p v-if="chosenDeleted(event)" class="text-xs text-(--status-warning) mt-1">Deleted: plays the built-in tone until restored.</p>
                                            <InputError :message="eventsForm.errors[`events.${index}.alert_sound_id`]" class="mt-1" />
                                        </td>
                                        <td class="py-2 pr-4">
                                            <div class="flex items-center gap-2">
                                                <input v-model.number="event.volume" type="range" min="0" max="100" step="5" class="sounds-range" :aria-label="`${labelOf[event.event_key]} volume`">
                                                <span class="w-10 text-right tabular-nums text-muted">{{ event.volume }}%</span>
                                            </div>
                                        </td>
                                        <td class="py-2 text-right">
                                            <SecondaryButton type="button" @click="previewEvent(event)">▶ Play<span class="sr-only"> {{ labelOf[event.event_key] }}</span></SecondaryButton>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="flex items-center gap-3 mt-4">
                            <PrimaryButton :disabled="eventsForm.processing || !eventsForm.isDirty">{{ eventsForm.processing ? 'Saving…' : 'Save event sounds' }}</PrimaryButton>
                            <span v-if="eventsForm.isDirty" class="text-xs text-muted">Unsaved changes</span>
                        </div>
                    </form>
                </section>

                <!-- Library -->
                <section class="sounds-card" aria-labelledby="sounds-library">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="sounds-library" class="text-base font-semibold text-light">Sound library</h2>
                            <p class="text-sm text-muted mt-1">mp3, wav or ogg, 1 MB at most. Short sounds (under 2 seconds) suit a wall screen best.</p>
                        </div>
                        <label class="flex items-center">
                            <Checkbox v-model:checked="showDeleted" />
                            <span class="ml-2 text-sm text-muted">Show deleted</span>
                        </label>
                    </div>

                    <form class="flex flex-wrap items-start gap-3 mt-4" @submit.prevent="upload">
                        <div>
                            <label for="sound-name" class="sr-only">Name</label>
                            <TextInput id="sound-name" v-model="uploadForm.name" maxlength="100" placeholder="Name, e.g. Siren" />
                            <InputError :message="uploadForm.errors.name" class="mt-1" />
                        </div>
                        <div>
                            <label for="sound-file" class="sr-only">Sound file</label>
                            <input id="sound-file" ref="uploadInput" type="file" :accept="ACCEPT" class="sounds-file" @input="uploadForm.file = $event.target.files[0] ?? null">
                            <InputError :message="uploadForm.errors.file" class="mt-1" />
                        </div>
                        <PrimaryButton :disabled="uploadForm.processing || !uploadForm.name || !uploadForm.file">{{ uploadForm.processing ? 'Uploading…' : 'Add sound' }}</PrimaryButton>
                    </form>

                    <div class="overflow-x-auto mt-4">
                        <table class="w-full text-sm">
                            <thead class="text-xs text-muted uppercase tracking-wider text-left">
                                <tr>
                                    <th scope="col" class="py-2 pr-4">Sound</th>
                                    <th scope="col" class="py-2 pr-4">File</th>
                                    <th scope="col" class="py-2 pr-4">Added</th>
                                    <th scope="col" class="py-2 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-(--border-primary)">
                                <tr v-for="sound in listed" :key="sound.id" :class="{ 'opacity-60': sound.deleted_at }">
                                    <td class="py-2 pr-4">
                                        <form v-if="editing === sound.id" class="flex flex-wrap items-start gap-2" @submit.prevent="saveEdit(sound)">
                                            <div>
                                                <TextInput v-model="editForm.name" maxlength="100" :aria-label="`New name for ${sound.name}`" />
                                                <InputError :message="editForm.errors.name" class="mt-1" />
                                            </div>
                                            <div>
                                                <input type="file" :accept="ACCEPT" class="sounds-file" :aria-label="`New file for ${sound.name} (optional)`" @input="editForm.file = $event.target.files[0] ?? null">
                                                <InputError :message="editForm.errors.file" class="mt-1" />
                                            </div>
                                            <PrimaryButton :disabled="editForm.processing || !editForm.name">Save</PrimaryButton>
                                            <SecondaryButton type="button" @click="editing = null">Cancel</SecondaryButton>
                                        </form>
                                        <template v-else>
                                            <span class="text-light font-medium" :class="{ 'line-through': sound.deleted_at }">{{ sound.name }}</span>
                                            <span v-if="sound.deleted_at" class="ml-2 text-xs text-(--status-error)">Deleted</span>
                                            <p v-if="usedBy(sound).length" class="text-xs text-muted mt-0.5">Used for {{ usedBy(sound).join(', ') }}</p>
                                        </template>
                                    </td>
                                    <td class="py-2 pr-4 text-muted">{{ sound.mime_type }} · {{ sizeOf(sound.size_bytes) }}</td>
                                    <td class="py-2 pr-4 text-muted" :title="sound.created_at ? formatDateTime(sound.created_at) : null">
                                        {{ sound.created_at ? formatDateTime(sound.created_at) : '—' }}<template v-if="sound.uploaded_by"> · {{ sound.uploaded_by }}</template>
                                    </td>
                                    <td class="py-2 text-right">
                                        <div v-if="editing !== sound.id" class="flex justify-end gap-2">
                                            <template v-if="!sound.deleted_at">
                                                <SecondaryButton type="button" @click="preview(null, { url: sound.url })">▶ Play<span class="sr-only"> {{ sound.name }}</span></SecondaryButton>
                                                <SecondaryButton type="button" @click="startEdit(sound)">Edit<span class="sr-only"> {{ sound.name }}</span></SecondaryButton>
                                                <SecondaryButton type="button" class="sounds-danger" @click="toDelete = sound">Delete<span class="sr-only"> {{ sound.name }}</span></SecondaryButton>
                                            </template>
                                            <SecondaryButton v-else type="button" @click="restore(sound)">Restore<span class="sr-only"> {{ sound.name }}</span></SecondaryButton>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!listed.length">
                                    <td colspan="4" class="py-4 text-muted">No sounds yet. Every event plays its built-in tone until you add one.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </SettingsShell>

        <ConfirmationModal
            :show="toDelete !== null"
            title="Delete sound"
            :message="toDelete ? `Delete “${toDelete.name}”?${usedBy(toDelete).length ? ` ${usedBy(toDelete).join(', ')} will play the built-in tone until you restore it.` : ''}` : ''"
            confirm-text="Delete"
            type="danger"
            @confirm="confirmDelete"
            @cancel="toDelete = null"
        />
    </AuthenticatedLayout>
</template>

<style scoped>
.sounds-card {
    padding: 1.25rem;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}
.sounds-select {
    min-width: 12rem;
    padding: 0.375rem 2rem 0.375rem 0.625rem;
    border-radius: 6px;
    border: 1px solid var(--border-primary);
    background-color: var(--bg-primary);
    color: var(--text-primary);
    font-size: 0.875rem;
}
.sounds-range { width: 8rem; accent-color: var(--text-accent); }
.sounds-file { color: var(--text-muted); font-size: 0.875rem; }
.sounds-file::file-selector-button {
    margin-right: 0.75rem;
    padding: 0.375rem 0.75rem;
    border-radius: 6px;
    border: 1px solid var(--border-primary);
    background: var(--bg-primary);
    color: var(--text-primary);
    cursor: pointer;
}
.sounds-danger { color: var(--status-error); }
</style>
