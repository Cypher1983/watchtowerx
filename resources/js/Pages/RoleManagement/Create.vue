<template>
    <Head title="Create Role" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Create Role</h1>
                    <p class="text-sm text-muted mt-1">Create a new role with specific permissions</p>
                </div>
                <Link :href="route('roles.index')">
                    <SecondaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        Back to Roles
                    </SecondaryButton>
                </Link>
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
                                id="name"
                                v-model="form.name"
                                type="text"
                                class="mt-1 block w-full"
                                required
                                autofocus
                                placeholder="e.g., manager, editor, viewer"
                            />
                            <p class="mt-1 text-sm text-muted">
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
                            save-label="Create role"
                            saving-label="Creating…"
                            :cancel-href="route('roles.index')"
                            :dirty="form.isDirty"
                            :processing="form.processing"
                        />
                    </form>
                </div>
            </div>
        </SettingsShell>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormTabs from '@/Components/Form/FormTabs.vue';
import PermissionGrid from '@/Components/Roles/PermissionGrid.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';

const props = defineProps({
    permissions: Object,
});

const form = useForm({
    name: '',
    permissions: [],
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
    form.post(route('roles.store'));
};

</script>

<style scoped>

.bg-dark-card {
    background: var(--bg-card);
}
</style>