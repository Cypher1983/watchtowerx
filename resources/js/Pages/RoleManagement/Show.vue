<template>
    <Head :title="`Role: ${role.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light flex items-center">
                        Role: {{ role.name }}
                        <span v-if="role.is_admin" class="ml-3 inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-400/10 text-red-400 border border-red-400/20">
                            Admin
                        </span>
                    </h2>
                    <p class="text-sm text-muted mt-1">Role details and associated permissions</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('roles.edit', role.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            Edit Role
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

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Role Information -->
                    <div class="lg:col-span-1">
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4">Role Information</h3>
                            
                            <div class="space-y-4">
                                <div>
                                    <dt class="text-sm font-medium text-muted">Name</dt>
                                    <dd class="text-sm text-light mt-1">{{ role.name }}</dd>
                                </div>
                                
                                <div>
                                    <dt class="text-sm font-medium text-muted">Guard</dt>
                                    <dd class="text-sm text-light mt-1">{{ role.guard_name }}</dd>
                                </div>
                                
                                <div>
                                    <dt class="text-sm font-medium text-muted">Users with this role</dt>
                                    <dd class="text-sm text-light mt-1">{{ role.users_count }}</dd>
                                </div>
                                
                                <div>
                                    <dt class="text-sm font-medium text-muted">Permissions</dt>
                                    <dd class="text-sm text-light mt-1">{{ role.permissions.length }}</dd>
                                </div>
                                
                                <div>
                                    <dt class="text-sm font-medium text-muted">Created</dt>
                                    <dd class="text-sm text-light mt-1">{{ role.created_at }}</dd>
                                </div>
                                
                                <div>
                                    <dt class="text-sm font-medium text-muted">Updated</dt>
                                    <dd class="text-sm text-light mt-1">{{ role.updated_at }}</dd>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="mt-6 pt-6 border-t border-white/10">
                                <div class="flex flex-col space-y-2">
                                    <Link :href="route('roles.edit', role.id)" class="w-full">
                                        <SecondaryButton class="w-full justify-center">
                                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                            Edit Role
                                        </SecondaryButton>
                                    </Link>
                                    
                                    <DangerButton 
                                        v-if="role.can_be_deleted"
                                        @click="deleteRole" 
                                        class="w-full justify-center"
                                    >
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2    0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                        Delete Role
                                    </DangerButton>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Permissions and Users -->
                    <div class="lg:col-span-2 space-y-6">
                        <!-- Permissions -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4">Permissions</h3>
                            
                            <div v-if="role.permissions.length === 0" class="text-center py-8">
                                <svg class="mx-auto h-12 w-12 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <h3 class="mt-2 text-sm font-medium text-light">No permissions</h3>
                                <p class="mt-1 text-sm text-muted">This role has no permissions assigned.</p>
                                <div class="mt-6">
                                    <Link :href="route('roles.edit', role.id)">
                                        <PrimaryButton>
                                            Add Permissions
                                        </PrimaryButton>
                                    </Link>
                                </div>
                            </div>

                            <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                                <div 
                                    v-for="permission in role.permissions" 
                                    :key="permission.id"
                                    class="flex items-center p-3 border border-white/10 rounded-lg bg-white/5"
                                >
                                    <svg class="w-5 h-5 text-green-400 mr-3" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                                    </svg>
                                    <div>
                                        <div class="text-sm font-medium text-light">
                                            {{ permission.formatted_name }}
                                        </div>
                                        <div class="text-xs text-muted">
                                            {{ permission.name }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Users with this role -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4">Users with this role</h3>
                            
                            <div v-if="role.users.length === 0" class="text-center py-8">
                                <svg class="mx-auto h-12 w-12 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197m13.5-9a2.5 2.5 0 11-5 0 2.5 2.5 0 015 0z" />
                                </svg>
                                <h3 class="mt-2 text-sm font-medium text-light">No users</h3>
                                <p class="mt-1 text-sm text-muted">No users are currently assigned to this role.</p>
                                <div class="mt-6">
                                    <Link :href="route('users.index')">
                                        <PrimaryButton>
                                            Manage Users
                                        </PrimaryButton>
                                    </Link>
                                </div>
                            </div>

                            <div v-else class="space-y-3">
                                <div 
                                    v-for="user in role.users" 
                                    :key="user.id"
                                    class="flex items-center justify-between p-4 border border-white/10 rounded-lg bg-white/5"
                                >
                                    <div class="flex items-center">
                                        <div class="h-10 w-10 shrink-0">
                                            <div class="h-10 w-10 rounded-full bg-primary/20 flex items-center justify-center">
                                                <span class="text-sm font-medium text-primary uppercase">
                                                    {{ user.name.charAt(0) }}
                                                </span>
                                            </div>
                                        </div>
                                        <div class="ml-4">
                                            <div class="text-sm font-medium text-light">{{ user.name }}</div>
                                            <div class="text-sm text-muted">{{ user.email }}</div>
                                        </div>
                                    </div>
                                    <Link :href="route('users.show', user.id)">
                                        <SecondaryButton size="sm">
                                            View User
                                        </SecondaryButton>
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import { useConfirm } from '@/composables/useConfirm.js';

const props = defineProps({
    role: Object,
});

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
.text-light {
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.bg-dark-card {
    background: var(--bg-card);
}

.bg-primary {
    background-color: var(--text-accent);
}

.text-primary {
    color: var(--text-accent);
}
</style>