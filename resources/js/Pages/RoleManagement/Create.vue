<template>
    <Head title="Create Role" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Create Role</h1>
                    <p class="text-sm text-muted mt-1">Create a new role with specific permissions</p>
                </div>
                <SecondaryButton :href="route('roles.index')">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    Back to Roles
                </SecondaryButton>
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
                        <p v-if="cloneOf" class="role-start__note">
                            Copied from <strong>{{ cloneOf.name }}</strong>; change anything before you save.
                        </p>
                        <div v-else-if="templates.length" class="role-start">
                            <span class="role-start__label">Start from</span>
                            <div class="role-start__options">
                                <button
                                    v-for="template in templates"
                                    :key="template.key"
                                    type="button"
                                    class="role-start__option"
                                    :aria-pressed="chosenTemplate === template.key"
                                    @click="applyTemplate(template)"
                                >
                                    <span class="role-start__name">{{ template.label }}</span>
                                    <span class="role-start__description">{{ template.description }}</span>
                                </button>
                            </div>
                        </div>
                        <div>
                            <PermissionGrid v-model="form.permissions" :permissions="permissions" :help="permissionHelp" />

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
import { Head, useForm } from '@inertiajs/vue3';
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
    permissionHelp: { type: Object, default: () => ({ areas: {}, permissions: {} }) },
    templates: { type: Array, default: () => [] },
    // { id, name, permissions } when cloning a role
    cloneOf: { type: Object, default: null },
});

const form = useForm({
    name: props.cloneOf ? `${props.cloneOf.name}-copy` : '',
    permissions: props.cloneOf ? [...props.cloneOf.permissions] : [],
});

// A template replaces the ticked permissions; the person can change them after.
const chosenTemplate = ref(null);

const applyTemplate = (template) => {
    chosenTemplate.value = template.key;
    form.permissions = [...template.permissions];
};

useUnsavedChangesGuard(form);

// Each tab lists its fields, so a tab can flag errors on fields it hides
// (permissions also covers the permissions.N errors).
const tabs = [
    { key: 'role', label: 'Role', fields: ['name'] },
    { key: 'permissions', label: 'Permissions', fields: ['permissions'] },
];

// A clone opens on its permissions, which is what the person came to change.
const activeTab = ref(props.cloneOf ? 'permissions' : 'role');

const submitForm = () => {
    form.post(route('roles.store'));
};

</script>

<style scoped>
.role-start {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin-bottom: 1rem;
}

.role-start__label {
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.role-start__options {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));
    gap: 0.75rem;
}

.role-start__option {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0.75rem 1rem;
    text-align: left;
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    background: var(--bg-card);
    color: var(--text-primary);
}

.role-start__option[aria-pressed='true'] {
    border-color: var(--text-accent);
    box-shadow: 0 0 0 1px var(--text-accent);
}

.role-start__name {
    font-weight: 600;
    font-size: 0.875rem;
}

.role-start__description,
.role-start__note {
    font-size: 0.8125rem;
    color: var(--text-secondary);
}

.role-start__note {
    margin-bottom: 1rem;
}
</style>
