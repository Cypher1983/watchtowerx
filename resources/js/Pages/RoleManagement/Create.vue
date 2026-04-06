<template>
    <Head title="Create Role" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Create Role</h2>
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

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                    <form @submit.prevent="submitForm">
                        <!-- Role Name -->
                        <div class="mb-6">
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

                        <!-- Permissions -->
                        <div class="mb-6">
                            <InputLabel value="Permissions" />
                            <p class="mt-1 text-sm text-muted mb-4">
                                Select the permissions this role should have. Users with this role will inherit these permissions.
                            </p>
                            
                            <div class="space-y-6">
                                <div v-for="(groupPermissions, groupName) in permissions" :key="groupName" class="border border-white/10 rounded-lg p-4">
                                    <div class="flex items-center justify-between mb-4">
                                        <h3 class="text-lg font-medium text-light">{{ groupName }} Permissions</h3>
                                        <div class="flex space-x-2">
                                            <SecondaryButton 
                                                type="button" 
                                                @click="selectAllInGroup(groupName)"
                                                size="sm"
                                            >
                                                Select All
                                            </SecondaryButton>
                                            <SecondaryButton 
                                                type="button" 
                                                @click="deselectAllInGroup(groupName)"
                                                size="sm"
                                            >
                                                Deselect All
                                            </SecondaryButton>
                                        </div>
                                    </div>
                                    
                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                        <label 
                                            v-for="permission in groupPermissions" 
                                            :key="permission.name"
                                            class="flex items-center p-3 border border-white/10 rounded-lg hover:bg-white/5 cursor-pointer transition-colors"
                                        >
                                            <Checkbox
                                                :checked="form.permissions.includes(permission.name)"
                                                @change="togglePermission(permission.name)"
                                                class="mr-3"
                                            />
                                            <div>
                                                <div class="text-sm font-medium text-light">
                                                    {{ permission.formatted_name }}
                                                </div>
                                                <div class="text-xs text-muted">
                                                    {{ permission.name }}
                                                </div>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            
                            <InputError class="mt-2" :message="form.errors.permissions" />
                        </div>

                        <!-- Actions -->
                        <div class="flex items-center justify-between">
                            <Link :href="route('roles.index')">
                                <SecondaryButton type="button">
                                    Cancel
                                </SecondaryButton>
                            </Link>

                            <PrimaryButton type="submit" :disabled="form.processing">
                                <svg v-if="form.processing" class="animate-spin -ml-1 mr-3 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                {{ form.processing ? 'Creating...' : 'Create Role' }}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Checkbox from '@/Components/Checkbox.vue';

const props = defineProps({
    permissions: Object,
});

const form = useForm({
    name: '',
    permissions: [],
});

const submitForm = () => {
    form.post(route('roles.store'));
};

const togglePermission = (permissionName) => {
    const index = form.permissions.indexOf(permissionName);
    if (index > -1) {
        form.permissions.splice(index, 1);
    } else {
        form.permissions.push(permissionName);
    }
};

const selectAllInGroup = (groupName) => {
    const groupPermissions = props.permissions[groupName] || [];
    groupPermissions.forEach(permission => {
        if (!form.permissions.includes(permission.name)) {
            form.permissions.push(permission.name);
        }
    });
};

const deselectAllInGroup = (groupName) => {
    const groupPermissions = props.permissions[groupName] || [];
    groupPermissions.forEach(permission => {
        const index = form.permissions.indexOf(permission.name);
        if (index > -1) {
            form.permissions.splice(index, 1);
        }
    });
};
</script>

<style scoped>
.text-light {
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.bg-dark-card {
    background: var(--bg-card);
}
</style>