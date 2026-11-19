<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    user: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <Head title="My Profile" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">My Profile</h2>
                    <p class="text-sm text-muted mt-1">View your profile information and account details.</p>
                </div>
                <div class="flex space-x-2">
                    <a :href="route('my-profile.edit')" class="inline-flex items-center px-4 py-2 bg-primary border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-primary-dark focus:bg-primary-dark active:bg-primary-darker focus:outline-hidden focus:ring-2 focus:ring-primary focus:ring-offset-2 transition ease-in-out duration-150">
                        Edit Profile
                    </a>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Basic Information -->
                        <div>
                            <h3 class="text-lg font-medium text-light mb-4">Basic Information</h3>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-sm font-medium text-muted">Name</label>
                                    <p class="mt-1 text-light">{{ user.name }}</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-muted">Email</label>
                                    <p class="mt-1 text-light">{{ user.email }}</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-muted">Email Verified</label>
                                    <p class="mt-1 text-light">
                                        <span v-if="user.email_verified_at" class="text-green-400">✓ Verified</span>
                                        <span v-else class="text-red-400">✗ Not Verified</span>
                                    </p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-muted">Account Status</label>
                                    <p class="mt-1 text-light">
                                        <span v-if="user.is_active" class="text-green-400">Active</span>
                                        <span v-else class="text-red-400">Inactive</span>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Account Details -->
                        <div>
                            <h3 class="text-lg font-medium text-light mb-4">Account Details</h3>
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-sm font-medium text-muted">User ID</label>
                                    <p class="mt-1 text-light">{{ user.id }}</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-muted">Created</label>
                                    <p class="mt-1 text-light">{{ user.created_at }}</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-muted">Last Updated</label>
                                    <p class="mt-1 text-light">{{ user.updated_at }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Roles -->
                        <div class="md:col-span-2">
                            <h3 class="text-lg font-medium text-light mb-4">Roles</h3>
                            <div v-if="user.roles && user.roles.length > 0" class="flex flex-wrap gap-2">
                                <span v-for="role in user.roles" :key="role"
                                      class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-400/10 text-blue-400 border border-blue-400/20">
                                    {{ role }}
                                </span>
                            </div>
                            <p v-else class="text-muted">No roles assigned</p>
                        </div>

                        <!-- Permissions -->
                        <div class="md:col-span-2">
                            <h3 class="text-lg font-medium text-light mb-4">Permissions</h3>
                            <div v-if="user.permissions && user.permissions.length > 0" class="flex flex-wrap gap-2">
                                <span v-for="permission in user.permissions" :key="permission"
                                      class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-400/10 text-green-400 border border-green-400/20">
                                    {{ permission }}
                                </span>
                            </div>
                            <p v-else class="text-muted">No permissions assigned</p>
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
    background: var(--card-background);
}
</style>