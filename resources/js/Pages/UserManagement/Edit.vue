<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Checkbox from '@/Components/Checkbox.vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormTabs from '@/Components/Form/FormTabs.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';

const props = defineProps({
    user: {
        type: Object,
        required: true
    },
    roles: {
        type: Array,
        default: () => []
    }
});

const form = useForm({
    name: props.user.name,
    email: props.user.email,
    password: '',
    password_confirmation: '',
    current_password: '',
    roles: [...props.user.roles]
});

// Changing your own login (email or password) requires your current password.
const changesOwnLogin = computed(() =>
    usePage().props.auth.user?.id === props.user.id
    && (form.email !== props.user.email || form.password !== '')
);

useUnsavedChangesGuard(form);

// Each tab lists its fields, so a tab can flag errors on fields it hides
// (roles also covers the roles.N errors). Roles only shows when there are any.
const tabs = computed(() => [
    { key: 'who', label: 'Who', fields: ['name', 'email'] },
    { key: 'password', label: 'Password', fields: ['password', 'password_confirmation', 'current_password'] },
    ...(props.roles.length > 0 ? [{ key: 'roles', label: 'Roles', fields: ['roles'] }] : []),
]);

const activeTab = ref('who');

const submit = () => {
    form.patch(route('users.update', props.user.id), {
        onFinish: () => form.reset('current_password'),
    });
};

const toggleRole = (roleName) => {
    const index = form.roles.indexOf(roleName);
    if (index > -1) {
        form.roles.splice(index, 1);
    } else {
        form.roles.push(roleName);
    }
};
</script>

<template>
    <Head title="Edit User" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Edit User</h1>
                    <p class="text-sm text-muted mt-1">Update {{ user.name }}'s information</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('users.show', user.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                            </svg>
                            View
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('users.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                            Back
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <SettingsShell>
            <div class="max-w-2xl mx-auto sm:px-6 lg:px-8">
                <div>
                    <form @submit.prevent="submit" class="space-y-6">
                        <FormTabs v-model="activeTab" :tabs="tabs" :errors="form.errors" label="User settings" sync-hash>
                        <template #who>
                        <FormSection title="Who">
                        <div class="space-y-6">
                        <!-- Name -->
                        <div>
                            <InputLabel for="name" value="Name" />
                            <TextInput
                                id="name"
                                v-model="form.name"
                                type="text"
                                class="mt-1 block w-full"
                                required
                                autofocus
                            />
                            <InputError class="mt-2" :message="form.errors.name" />
                        </div>

                        <!-- Email -->
                        <div>
                            <InputLabel for="email" value="Email" />
                            <TextInput
                                id="email"
                                v-model="form.email"
                                type="email"
                                class="mt-1 block w-full"
                                required
                            />
                            <InputError class="mt-2" :message="form.errors.email" />
                        </div>

                        </div>
                        </FormSection>
                        </template>

                        <template #password>
                        <FormSection title="Password" description="Leave the new password blank to keep the current one.">
                        <div class="space-y-6">
                        <!-- Password (Optional) -->
                        <div>
                            <InputLabel for="password" value="New Password (leave blank to keep current)" />
                            <TextInput
                                id="password"
                                v-model="form.password"
                                type="password"
                                class="mt-1 block w-full"
                            />
                            <InputError class="mt-2" :message="form.errors.password" />
                        </div>

                        <!-- Confirm Password -->
                        <div v-if="form.password">
                            <InputLabel for="password_confirmation" value="Confirm New Password" />
                            <TextInput
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                class="mt-1 block w-full"
                            />
                            <InputError class="mt-2" :message="form.errors.password_confirmation" />
                        </div>

                        <!-- Current Password (own account only) -->
                        <div v-if="changesOwnLogin">
                            <InputLabel for="current_password" value="Your Current Password" />
                            <TextInput
                                id="current_password"
                                v-model="form.current_password"
                                type="password"
                                class="mt-1 block w-full"
                                autocomplete="current-password"
                            />
                            <InputError class="mt-2" :message="form.errors.current_password" />
                        </div>

                        </div>
                        </FormSection>
                        </template>

                        <template v-if="roles.length > 0" #roles>
                        <FormSection title="Roles">
                        <div>
                            <div class="space-y-2">
                                <div v-for="role in roles" :key="role.id" class="flex items-center">
                                    <Checkbox
                                        :id="`role-${role.id}`"
                                        :checked="form.roles.includes(role.name)"
                                        @change="toggleRole(role.name)"
                                    />
                                    <label :for="`role-${role.id}`" class="ml-2 text-sm text-light capitalize">
                                        {{ role.name }}
                                    </label>
                                </div>
                            </div>
                            <InputError class="mt-2" :message="form.errors.roles" />
                        </div>

                        </FormSection>
                        </template>
                        </FormTabs>

                        <FormActionsBar
                            save-label="Update user"
                            saving-label="Updating…"
                            :cancel-href="route('users.show', user.id)"
                            :dirty="form.isDirty"
                            :processing="form.processing"
                        />
                    </form>
                </div>
            </div>
        </SettingsShell>
    </AuthenticatedLayout>
</template>

<style scoped>

.bg-dark-card {
    background: var(--bg-card);
}
</style>