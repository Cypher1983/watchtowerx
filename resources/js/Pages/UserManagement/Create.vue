<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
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
    roles: {
        type: Array,
        default: () => []
    }
});

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
    roles: []
});

useUnsavedChangesGuard(form);

// Each tab lists its fields, so a tab can flag errors on fields it hides
// (roles also covers the roles.N errors). Roles only shows when there are any.
const tabs = computed(() => [
    { key: 'who', label: 'Who', fields: ['name', 'email'] },
    { key: 'password', label: 'Password', fields: ['password', 'password_confirmation'] },
    ...(props.roles.length > 0 ? [{ key: 'roles', label: 'Roles', fields: ['roles'] }] : []),
]);

const activeTab = ref('who');

const submit = () => {
    form.post(route('users.store'), {
        onSuccess: () => {
            form.reset();
        }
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
    <Head title="Create User" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Create User</h1>
                    <p class="text-sm text-muted mt-1">Add a new user to the system</p>
                </div>
                <Link :href="route('users.index')">
                    <SecondaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        Back
                    </SecondaryButton>
                </Link>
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
                        <FormSection title="Password">
                        <div class="space-y-6">
                        <!-- Password -->
                        <div>
                            <InputLabel for="password" value="Password" />
                            <TextInput
                                id="password"
                                v-model="form.password"
                                type="password"
                                class="mt-1 block w-full"
                                required
                            />
                            <InputError class="mt-2" :message="form.errors.password" />
                        </div>

                        <!-- Confirm Password -->
                        <div>
                            <InputLabel for="password_confirmation" value="Confirm Password" />
                            <TextInput
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                class="mt-1 block w-full"
                                required
                            />
                            <InputError class="mt-2" :message="form.errors.password_confirmation" />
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
                            save-label="Create user"
                            saving-label="Creating…"
                            :cancel-href="route('users.index')"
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