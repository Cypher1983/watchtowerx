<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { useConfirm } from '@/composables/useConfirm.js';

const { formatDate } = useDateTime();

const props = defineProps({
    user: {
        type: Object,
        required: true
    }
});

const page = usePage();

// Refused action (e.g. deactivating the last active admin).
const actionError = computed(() => {
    const errors = page.props.errors || {};

    return errors.status || errors.delete || null;
});

const toggleStatus = () => {
    router.patch(route('users.toggle-status', props.user.id));
};

const { confirm } = useConfirm();

const deleteUser = async () => {
    const confirmed = await confirm({
        title: 'Delete User',
        message: `Permanently delete ${props.user.name}? This cannot be undone.`,
        confirmText: 'Delete User',
    });
    if (confirmed) {
        router.delete(route('users.destroy', props.user.id));
    }
};

const getBadgeColor = (isActive) => {
    return isActive 
        ? 'bg-green-400/10 text-green-400 border-green-400/20' 
        : 'bg-red-400/10 text-red-400 border-red-400/20';
};

const getStatusText = (isActive) => {
    return isActive ? 'Active' : 'Inactive';
};
</script>

<template>
    <Head :title="`User: ${user.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">User Details</h2>
                    <p class="text-sm text-muted mt-1">View and manage {{ user.name }}'s information</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('users.edit', user.id)">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                            </svg>
                            Edit
                        </PrimaryButton>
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

        <div class="py-12">
            <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Main Info -->
                    <div class="lg:col-span-2">
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-semibold text-light mb-6">User Information</h3>
                            
                            <div class="space-y-6">
                                <!-- Basic Info -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Name</label>
                                        <p class="mt-1 text-lg text-light">{{ user.name }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Email</label>
                                        <p class="mt-1 text-lg text-light">{{ user.email }}</p>
                                    </div>
                                </div>

                                <!-- Status -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Status</label>
                                        <div class="mt-1 flex items-center">
                                            <span 
                                                class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                                :class="getBadgeColor(user.is_active)"
                                            >
                                                {{ getStatusText(user.is_active) }}
                                            </span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Email Verified</label>
                                        <p class="mt-1 text-sm text-light">
                                            {{ user.email_verified_at ? 'Yes' : 'No' }}
                                            <span v-if="user.email_verified_at" class="text-muted">
                                                ({{ formatDate(user.email_verified_at) }})
                                            </span>
                                        </p>
                                    </div>
                                </div>

                                <!-- Timestamps -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Created</label>
                                        <p class="mt-1 text-sm text-light">{{ user.created_at }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Last Updated</label>
                                        <p class="mt-1 text-sm text-light">{{ user.updated_at }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sidebar -->
                    <div class="space-y-6">
                        <!-- Roles & Permissions -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-semibold text-light mb-4">Roles & Permissions</h3>
                            
                            <!-- Roles -->
                            <div class="mb-6">
                                <label class="block text-sm font-medium text-muted mb-2">Roles</label>
                                <div v-if="user.roles && user.roles.length > 0" class="flex flex-wrap gap-2">
                                    <span 
                                        v-for="role in user.roles" 
                                        :key="role"
                                        class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-blue-400/10 text-blue-400 border border-blue-400/20 capitalize"
                                    >
                                        {{ role }}
                                    </span>
                                </div>
                                <p v-else class="text-sm text-muted">No roles assigned</p>
                            </div>

                            <!-- Permissions -->
                            <div>
                                <label class="block text-sm font-medium text-muted mb-2">Permissions</label>
                                <div v-if="user.permissions && user.permissions.length > 0" class="space-y-1">
                                    <div 
                                        v-for="permission in user.permissions" 
                                        :key="permission"
                                        class="text-xs text-light bg-white/5 px-2 py-1 rounded-sm"
                                    >
                                        {{ permission }}
                                    </div>
                                </div>
                                <p v-else class="text-sm text-muted">No direct permissions</p>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-semibold text-light mb-4">Quick Actions</h3>

                            <p v-if="actionError" class="mb-4 rounded-md bg-red-900/20 border border-red-600/20 p-3 text-sm text-red-300">
                                {{ actionError }}
                            </p>

                            <div class="space-y-3">
                                <button
                                    v-if="user.can.toggle_status"
                                    @click="toggleStatus"
                                    class="w-full flex items-center justify-center px-4 py-2 text-sm font-medium rounded-md border border-white/20 text-light hover:bg-white/5 transition-colors"
                                >
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4"></path>
                                    </svg>
                                    {{ user.is_active ? 'Deactivate' : 'Activate' }} User
                                </button>

                                <Link :href="route('users.edit', user.id)" class="block w-full">
                                    <SecondaryButton class="w-full justify-center">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                        Edit User
                                    </SecondaryButton>
                                </Link>

                                <DangerButton v-if="user.can.delete" @click="deleteUser" class="w-full justify-center">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                    </svg>
                                    Delete User
                                </DangerButton>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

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