<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import IconButton from '@/Components/IconButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import axios from 'axios';

const props = defineProps({
    mailboxes: { type: Array, default: () => [] },
});

const search       = ref('');
const showDeleted  = ref(false);
const testingId    = ref(null);
const testResults  = ref({});

const showDeleteModal      = ref(false);
const showForceDeleteModal = ref(false);
const mailboxToDelete      = ref(null);
const mailboxToForce       = ref(null);

const filtered = computed(() => {
    let list = props.mailboxes;
    if (!showDeleted.value) list = list.filter(m => !m.deleted_at);
    if (!search.value) return list;
    const q = search.value.toLowerCase();
    return list.filter(m =>
        m.name.toLowerCase().includes(q) ||
        m.host.toLowerCase().includes(q) ||
        m.username_masked.toLowerCase().includes(q),
    );
});

function toggleActive(mailbox) {
    router.patch(route('settings.email-mailboxes.toggle-active', mailbox.id));
}

async function testConnection(mailbox) {
    testingId.value = mailbox.id;
    testResults.value[mailbox.id] = null;
    try {
        const { data } = await axios.post(route('settings.email-mailboxes.test-connection', mailbox.id));
        testResults.value[mailbox.id] = data;
    } catch {
        testResults.value[mailbox.id] = { success: false, message: 'Request failed.' };
    } finally {
        testingId.value = null;
    }
}

function openDeleteModal(mailbox)  { mailboxToDelete.value = mailbox; showDeleteModal.value = true; }
function closeDeleteModal()        { showDeleteModal.value = false; mailboxToDelete.value = null; }
function confirmDelete() {
    router.delete(route('settings.email-mailboxes.destroy', mailboxToDelete.value.id), {
        onSuccess: closeDeleteModal,
    });
}

function restore(mailbox) {
    router.patch(route('settings.email-mailboxes.restore', mailbox.id));
}

function openForceModal(mailbox)  { mailboxToForce.value = mailbox; showForceDeleteModal.value = true; }
function closeForceModal()        { showForceDeleteModal.value = false; mailboxToForce.value = null; }
function confirmForceDelete() {
    router.delete(route('settings.email-mailboxes.force-delete', mailboxToForce.value.id), {
        onSuccess: closeForceModal,
    });
}
</script>

<template>
    <Head title="Email Mailboxes" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Email Mailboxes</h1>
                    <p class="text-sm text-muted mt-1">Manage IMAP mailboxes and their routing rules</p>
                </div>
                <div class="flex items-center gap-3">
                    <Link :href="route('settings.index')">
                        <SecondaryButton>Back to Settings</SecondaryButton>
                    </Link>
                    <Link :href="route('settings.email-mailboxes.create')">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                            </svg>
                            Add Mailbox
                        </PrimaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <SettingsShell>
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">

                <!-- Filters -->
                <div class="mb-6">
                    <div class="bg-dark-card rounded-lg p-4 border border-(--border-primary)">
                        <div class="flex flex-col sm:flex-row gap-4">
                            <div class="flex-1">
                                <TextInput v-model="search" placeholder="Search mailboxes…" class="w-full" />
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="flex items-center">
                                    <Checkbox v-model:checked="showDeleted" />
                                    <span class="ml-2 text-sm text-muted">Show deleted</span>
                                </label>
                                <span class="text-sm text-muted">{{ filtered.length }} of {{ mailboxes.length }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Table -->
                <div class="bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Mailbox</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Host / Folder</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Rules</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Last Checked</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Active</th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-(--border-primary)">
                                <tr
                                    v-for="mailbox in filtered"
                                    :key="mailbox.id"
                                    class="hover:bg-(--bg-hover) transition-colors"
                                    :class="{ 'opacity-60': mailbox.deleted_at }"
                                >
                                    <td class="px-6 py-4">
                                        <div class="text-sm font-medium text-light" :class="{ 'line-through': mailbox.deleted_at }">
                                            {{ mailbox.name }}
                                            <span v-if="mailbox.deleted_at" class="ml-2 inline-flex px-2 py-1 text-xs font-medium rounded-full bg-red-400/10 text-red-400 border border-red-400/20">Deleted</span>
                                        </div>
                                        <div class="text-sm text-muted font-mono">{{ mailbox.username_masked }}</div>
                                        <!-- Test result inline -->
                                        <div v-if="testResults[mailbox.id]" class="mt-1 text-xs" :class="testResults[mailbox.id].success ? 'text-green-400' : 'text-red-400'">
                                            {{ testResults[mailbox.id].message }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm text-light font-mono">{{ mailbox.host }}:{{ mailbox.port }}</div>
                                        <div class="text-sm text-muted">{{ mailbox.folder }} · {{ mailbox.encryption.toUpperCase() }}</div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-light">{{ mailbox.routing_rules_count }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-muted">{{ mailbox.last_checked_at ?? 'Never' }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <ToggleSwitch :label="`${mailbox.name} active`"
                                            v-if="!mailbox.deleted_at"
                                            :is-active="mailbox.is_active"
                                            @toggle="toggleActive(mailbox)"
                                        />
                                        <span v-else class="text-muted text-sm">-</span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <!-- Test connection -->
                                            <IconButton
                                                v-if="!mailbox.deleted_at"
                                                type="primary"
                                                title="Test Connection"
                                                :disabled="testingId === mailbox.id"
                                                @click="testConnection(mailbox)"
                                            >
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                </svg>
                                            </IconButton>
                                            <!-- Edit -->
                                            <Link v-if="!mailbox.deleted_at" :href="route('settings.email-mailboxes.edit', mailbox.id)">
                                                <IconButton type="warning" title="Edit Mailbox">
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <!-- Restore -->
                                            <IconButton v-if="mailbox.deleted_at" type="success" title="Restore" @click="restore(mailbox)">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                            </IconButton>
                                            <!-- Delete -->
                                            <IconButton v-if="!mailbox.deleted_at" type="danger" title="Delete" @click="openDeleteModal(mailbox)">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </IconButton>
                                            <!-- Force delete -->
                                            <IconButton v-if="mailbox.deleted_at" type="danger" title="Permanently Delete" @click="openForceModal(mailbox)">
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="filtered.length === 0">
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <div class="text-muted">
                                            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No mailboxes found</p>
                                            <p class="text-sm">{{ search ? 'No mailboxes match your search.' : 'Add your first email mailbox to get started.' }}</p>
                                            <Link v-if="!search" :href="route('settings.email-mailboxes.create')" class="mt-4 inline-block">
                                                <PrimaryButton>Add Mailbox</PrimaryButton>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </SettingsShell>

        <ConfirmationModal
            :show="showDeleteModal"
            title="Delete Mailbox"
            :message="`Delete &quot;${mailboxToDelete?.name}&quot;? Routing rules will also be removed.`"
            confirm-text="Delete"
            cancel-text="Cancel"
            type="danger"
            @confirm="confirmDelete"
            @cancel="closeDeleteModal"
            @close="closeDeleteModal"
        />

        <ConfirmationModal
            :show="showForceDeleteModal"
            title="Permanently Delete Mailbox"
            :message="`Permanently delete &quot;${mailboxToForce?.name}&quot;? This cannot be undone.`"
            confirm-text="Permanently Delete"
            cancel-text="Cancel"
            type="danger"
            @confirm="confirmForceDelete"
            @cancel="closeForceModal"
            @close="closeForceModal"
        />
    </AuthenticatedLayout>
</template>

