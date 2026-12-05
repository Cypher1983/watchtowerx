<template>
    <Head title="Edit Role" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Edit Role</h1>
                    <p class="text-sm text-muted mt-1">Modify role and permissions</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('roles.show', role.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            View Role
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('roles.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                            Back to Roles
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <SettingsShell>
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div>
                    <form @submit.prevent="submitForm" class="space-y-6">
                        <FormTabs v-model="activeTab" :tabs="tabs" :errors="form.errors" label="Role settings" sync-hash>
                        <template #role>
                        <FormSection title="Role">
                        <div>
                            <InputLabel for="name" value="Role Name" />
                            <TextInput
                                v-if="!role.is_admin"
                                id="name"
                                v-model="form.name"
                                type="text"
                                class="mt-1 block w-full"
                                required
                                autofocus
                                placeholder="e.g., manager, editor, viewer"
                            />
                            <div v-else class="mt-1">
                                <div class="px-3 py-2 bg-gray-100 border border-gray-300 rounded-md text-gray-700">
                                    {{ role.name }}
                                </div>
                                <p class="mt-1 text-sm text-muted">
                                    Admin role name cannot be changed.
                                </p>
                            </div>
                            <p v-if="!role.is_admin" class="mt-1 text-sm text-muted">
                                Use lowercase letters, numbers, hyphens, and underscores only. Spaces will be converted to hyphens.
                            </p>
                            <InputError class="mt-2" :message="form.errors.name" />
                        </div>

                        </FormSection>
                        </template>

                        <template #permissions>
                        <FormSection title="Permissions" description="Users with this role get every permission ticked here.">
                        <div>
                            <PermissionGrid v-model="form.permissions" :permissions="permissions" />

                            <InputError class="mt-2" :message="form.errors.permissions" />
                        </div>

                        </FormSection>
                        </template>
                        </FormTabs>

                        <FormActionsBar
                            save-label="Update role"
                            saving-label="Updating…"
                            :cancel-href="route('roles.index')"
                            :dirty="form.isDirty"
                            :processing="form.processing"
                        >
                            <template #start>
                                <DangerButton
                                    v-if="role.can_be_deleted"
                                    type="button"
                                    @click="deleteRole"
                                >
                                    Delete role
                                </DangerButton>
                            </template>
                        </FormActionsBar>
                    </form>
                </div>
            </div>
        </SettingsShell>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormTabs from '@/Components/Form/FormTabs.vue';
import PermissionGrid from '@/Components/Roles/PermissionGrid.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';
import { useConfirm } from '@/composables/useConfirm.js';

const props = defineProps({
    role: Object,
    permissions: Object,
});

const form = useForm({
    name: props.role.name,
    permissions: [...props.role.permissions],
});

useUnsavedChangesGuard(form);

// Each tab lists its fields, so a tab can flag errors on fields it hides
// (permissions also covers the permissions.N errors).
const tabs = [
    { key: 'role', label: 'Role', fields: ['name'] },
    { key: 'permissions', label: 'Permissions', fields: ['permissions'] },
];

const activeTab = ref('role');

const submitForm = () => {
    form.put(route('roles.update', props.role.id));
};

const { confirm } = useConfirm();

const deleteRole = async () => {
    const confirmed = await confirm({
        title: 'Delete Role',
        message: `Delete the role "${props.role.name}"? It can be restored later from the Roles list.`,
        confirmText: 'Delete Role',
    });
    if (confirmed) {
        router.delete(route('roles.destroy', props.role.id));
    }
};
</script>

<style scoped>

.bg-dark-card {
    background: var(--bg-card);
}
</style>