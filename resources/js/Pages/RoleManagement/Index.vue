<template>
    <Head title="Role Management" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Role Management</h2>
                    <p class="text-sm text-muted mt-1">Manage roles and permissions</p>
                </div>
                <div class="flex space-x-2">
                    <a :href="route('roles.export', filters)" target="_blank">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-4-4m4 4l4-4m-6 4h.01M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Export CSV
                        </SecondaryButton>
                    </a>
                    <Link :href="route('roles.create')">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                            </svg>
                            Create Role
                        </PrimaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Search and filters -->
                <div class="mb-6">
                    <div class="bg-dark-card rounded-lg p-4 border border-white/10">
                        <div class="flex flex-col lg:flex-row gap-4">
                            <div class="flex-1">
                                <TextInput
                                    v-model="filters.search"
                                    placeholder="Search roles by name..."
                                    class="w-full"
                                    @input="updateFilters"
                                />
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="flex items-center">
                                    <input
                                        type="checkbox"
                                        v-model="showDeleted"
                                        class="rounded border-gray-300 text-primary shadow-sm focus:ring-primary"
                                    />
                                    <span class="ml-2 text-sm text-muted">Show deleted roles</span>
                                </label>
                                <div class="text-sm text-muted">
                                    {{ roles.total }} total roles
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bulk Actions -->
                <div v-if="selectedRoles.length > 0" class="mb-6">
                    <div class="bg-yellow-900/20 border border-yellow-600/20 rounded-lg p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-yellow-300">
                                {{ selectedRoles.length }} role(s) selected
                            </span>
                            <div class="flex space-x-2">
                                <DangerButton @click="bulkAction('delete')" size="sm" :disabled="hasUndeletableRolesSelected">
                                    Delete
                                </DangerButton>
                                <SecondaryButton @click="clearSelection" size="sm">
                                    Clear
                                </SecondaryButton>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Roles table -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
                                <tr>
                                    <th class="px-6 py-4 text-left">
                                        <Checkbox
                                            :checked="selectAll"
                                            @change="toggleSelectAll"
                                        />
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Role
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Permissions
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Users
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Created
                                    </th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="role in roles.data" :key="role.id" class="hover:bg-white/5 transition-colors" :class="{ 'opacity-60': role.deleted_at }">
                                    <td class="px-6 py-4">
                                        <Checkbox
                                            :checked="selectedRoles.includes(role.id)"
                                            @change="toggleRoleSelection(role.id)"
                                            :disabled="!role.can_be_deleted || role.deleted_at"
                                        />
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center">
                                            <div class="h-10 w-10 flex-shrink-0">
                                                <div class="h-10 w-10 rounded-full bg-primary/20 flex items-center justify-center">
                                                    <span class="text-sm font-medium text-primary uppercase">
                                                        {{ role.name.charAt(0) }}
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="ml-4">
                                                <div class="text-sm font-medium text-light flex items-center" :class="{ 'line-through': role.deleted_at }">
                                                    {{ role.name }}
                                                    <span v-if="role.deleted_at" class="ml-2 inline-flex px-2 py-1 text-xs font-medium rounded-full bg-red-400/10 text-red-400 border border-red-400/20">
                                                        Deleted
                                                    </span>
                                                    <span v-if="role.is_admin" class="ml-2 inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-red-400/10 text-red-400 border border-red-400/20">
                                                        Admin
                                                    </span>
                                                </div>
                                                <div class="text-sm text-muted">{{ role.guard_name }} guard</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap gap-1">
                                            <span v-if="role.permissions_count === 0" class="text-xs text-muted">
                                                No permissions
                                            </span>
                                            <template v-else>
                                                <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-medium bg-blue-400/10 text-blue-400 border border-blue-400/20">
                                                    {{ role.permissions_count }} permission{{ role.permissions_count === 1 ? '' : 's' }}
                                                </span>
                                            </template>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-light">
                                            {{ role.users_count }} user{{ role.users_count === 1 ? '' : 's' }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-muted">{{ role.created_at }}</span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <!-- View button -->
                                            <Link :href="route('roles.show', role.id)">
                                                <IconButton :type="'primary'" :title="'View Details'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <!-- Edit button (only for non-deleted roles) -->
                                            <Link v-if="!role.deleted_at" :href="route('roles.edit', role.id)">
                                                <IconButton :type="'warning'" :title="'Edit Role'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <!-- Restore button (only for deleted roles) -->
                                            <IconButton 
                                                v-if="role.deleted_at"
                                                :type="'success'" 
                                                :title="'Restore Role'" 
                                                @click="openRestoreModal(role)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                            </IconButton>
                                            <!-- Delete/Restore buttons -->
                                            <IconButton 
                                                v-if="!role.deleted_at"
                                                :type="'danger'" 
                                                :title="'Delete Role'" 
                                                @click="openDeleteModal(role)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                            </IconButton>
                                            <!-- Force delete button (only for deleted roles) -->
                                            <IconButton 
                                                v-if="role.deleted_at"
                                                :type="'danger'" 
                                                :title="'Permanently Delete Role'" 
                                                @click="openForceDeleteModal(role)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16M10 11v6M14 11v6" />
                                                </svg>
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="roles.data.length === 0">
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <div class="text-muted">
                                            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No roles found</p>
                                            <p class="text-sm">
                                                {{ filters.search ? 'No roles match your search criteria.' : 'Get started by creating your first role.' }}
                                            </p>
                                            <Link v-if="!filters.search" :href="route('roles.create')" class="mt-4 inline-block">
                                                <PrimaryButton>Create Your First Role</PrimaryButton>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="roles.links && roles.links.length > 3" class="px-6 py-4 border-t border-white/10">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-muted">
                                Showing {{ roles.from }} to {{ roles.to }} of {{ roles.total }} results
                            </div>
                            <div class="flex space-x-1">
                                <template v-for="(link, index) in roles.links" :key="`link-${index}`">
                                    <Link
                                        v-if="link.url"
                                        :href="link.url"
                                        :class="[
                                            'px-3 py-2 text-sm border rounded transition-colors',
                                            link.active 
                                                ? 'bg-primary border-primary text-white' 
                                                : 'border-white/20 text-muted hover:bg-white/5'
                                        ]"
                                    >
                                        <span v-html="link.label"></span>
                                    </Link>
                                    <span
                                        v-else
                                        :class="[
                                            'px-3 py-2 text-sm border rounded transition-colors cursor-not-allowed opacity-50',
                                            'border-white/20 text-muted'
                                        ]"
                                        v-html="link.label"
                                    />
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showDeleteModal"
            title="Delete Role"
            :message="`Are you sure you want to delete &quot;<span class='font-medium text-light'>${getRoleName(roleIdToDelete)}</span>&quot;? This action cannot be undone.`"
            confirm-text="Delete Role"
            cancel-text="Cancel"
            type="danger"
            @confirm="confirmDeleteRole"
            @cancel="closeDeleteModal"
            @close="closeDeleteModal"
        />

        <!-- Restore Confirmation Modal -->
        <ConfirmationModal
            :show="showRestoreModal"
            title="Restore Role"
            :message="`Are you sure you want to restore &quot;<span class='font-medium text-light'>${getRoleName(roleIdToRestore)}</span>&quot;? The role will be available for use again.`"
            confirm-text="Restore Role"
            cancel-text="Cancel"
            type="warning"
            @confirm="confirmRestoreRole"
            @cancel="closeRestoreModal"
            @close="closeRestoreModal"
        />

        <!-- Force Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showForceDeleteModal"
            title="Force Delete Role"
            :message="`Are you sure you want to force delete &quot;<span class='font-medium text-light'>${getRoleName(roleIdToForceDelete)}</span>&quot;? This action cannot be undone and will permanently remove the role and all its data.`"
            confirm-text="Force Delete Role"
            cancel-text="Cancel"
            type="danger"
            @confirm="confirmForceDeleteRole"
            @cancel="closeForceDeleteModal"
            @close="closeForceDeleteModal"
        />

        <!-- Error Modal -->
        <ConfirmationModal
            :show="showErrorModal"
            title="Error"
            :message="errorMessage"
            confirm-text="OK"
            type="warning"
            :show-cancel="false"
            @confirm="closeErrorModal"
            @close="closeErrorModal"
        />
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IconButton from '@/Components/IconButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import TextInput from '@/Components/TextInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
// Simple debounce function
const debounce = (func, wait) => {
    let timeout;
    return function executedFunction(...args) {
        const later = () => {
            clearTimeout(timeout);
            func(...args);
        };
        clearTimeout(timeout);
        timeout = setTimeout(later, wait);
    };
};

const page = usePage();

const props = defineProps({
    roles: {
        type: Object,
        default: () => ({})
    },
    filters: {
        type: Object,
        default: () => ({})
    }
});

const selectedRoles = ref([]);

const filters = ref({
    search: props.filters.search || '',
    per_page: props.filters.per_page || 15,
    show_deleted: props.filters.show_deleted || false,
});

// Modal state
const showDeleteModal = ref(false);
const showRestoreModal = ref(false);
const showForceDeleteModal = ref(false);
const showErrorModal = ref(false);
const errorMessage = ref('');
const roleIdToDelete = ref(null);
const roleIdToRestore = ref(null);
const roleIdToForceDelete = ref(null);

// Show deleted roles
const showDeleted = computed({
    get: () => filters.value.show_deleted,
    set: (value) => {
        filters.value.show_deleted = value;
        updateFilters();
    }
});

const selectAll = computed(() => {
    const deletableRoles = props.roles.data.filter(role => role.can_be_deleted);
    return deletableRoles.length > 0 && deletableRoles.every(role => selectedRoles.value.includes(role.id));
});

const hasUndeletableRolesSelected = computed(() => {
    return selectedRoles.value.some(roleId => {
        const role = props.roles.data.find(r => r.id === roleId);
        return role && !role.can_be_deleted;
    });
});

const updateFilters = debounce(() => {
    router.get(route('roles.index'), filters.value, {
        preserveState: true,
        replace: true,
    });
}, 300);

const toggleSelectAll = () => {
    const deletableRoles = props.roles.data.filter(role => role.can_be_deleted);
    if (selectAll.value) {
        selectedRoles.value = [];
    } else {
        selectedRoles.value = deletableRoles.map(role => role.id);
    }
};

const toggleRoleSelection = (roleId) => {
    const index = selectedRoles.value.indexOf(roleId);
    if (index > -1) {
        selectedRoles.value.splice(index, 1);
    } else {
        selectedRoles.value.push(roleId);
    }
};

const clearSelection = () => {
    selectedRoles.value = [];
};

const getRoleName = (roleId) => {
    if (!roleId) return '';
    const role = props.roles.data.find(r => r.id === roleId);
    return role ? role.name : '';
};

const openDeleteModal = (role) => {
    roleIdToDelete.value = role.id;
    showDeleteModal.value = true;
};

const closeDeleteModal = () => {
    showDeleteModal.value = false;
    roleIdToDelete.value = null;
};

const confirmDeleteRole = () => {
    const roleId = roleIdToDelete.value;
    if (roleId) {
        router.delete(route('roles.destroy', roleId), {
            onBefore: () => {
                // Close modal immediately when request starts
                closeDeleteModal();
            },
            onError: (errors) => {
                // Show error modal without re-opening confirmation modal
                if (errors.delete) {
                    errorMessage.value = errors.delete;
                    showErrorModal.value = true;
                } else {
                    errorMessage.value = 'An error occurred while deleting the role.';
                    showErrorModal.value = true;
                }
            }
        });
    }
};

const openRestoreModal = (role) => {
    roleIdToRestore.value = role.id;
    showRestoreModal.value = true;
};

const closeRestoreModal = () => {
    showRestoreModal.value = false;
    roleIdToRestore.value = null;
};

const confirmRestoreRole = () => {
    const roleId = roleIdToRestore.value;
    if (roleId) {
        router.patch(route('roles.restore', roleId), {
            onBefore: () => {
                // Close modal immediately when request starts
                closeRestoreModal();
            },
            onError: (errors) => {
                // Show error modal without re-opening confirmation modal
                if (errors.restore) {
                    errorMessage.value = errors.restore;
                    showErrorModal.value = true;
                } else {
                    errorMessage.value = 'An error occurred while restoring the role.';
                    showErrorModal.value = true;
                }
            }
        });
    }
};

const openForceDeleteModal = (role) => {
    roleIdToForceDelete.value = role.id;
    showForceDeleteModal.value = true;
};

const closeForceDeleteModal = () => {
    showForceDeleteModal.value = false;
    roleIdToForceDelete.value = null;
};

const closeErrorModal = () => {
    showErrorModal.value = false;
    errorMessage.value = '';
};

const confirmForceDeleteRole = () => {
    const roleId = roleIdToForceDelete.value;
    if (roleId) {
        router.delete(route('roles.force-delete', roleId), {
            onBefore: () => {
                // Close modal immediately when request starts
                closeForceDeleteModal();
            },
            onError: (errors) => {
                // Show error modal without re-opening confirmation modal
                if (errors.force_delete) {
                    errorMessage.value = errors.force_delete;
                    showErrorModal.value = true;
                } else {
                    errorMessage.value = 'An error occurred while permanently deleting the role.';
                    showErrorModal.value = true;
                }
            }
        });
    }
};

const bulkAction = (action) => {
    const actionText = {
        'delete': 'delete'
    };
    
    // For bulk actions, we'll use a simple confirm for now since it's multiple items
    if (confirm(`Are you sure you want to ${actionText[action]} ${selectedRoles.value.length} role(s)?`)) {
        router.post(route('roles.bulk-action'), {
            action,
            role_ids: selectedRoles.value
        }, {
            onSuccess: () => {
                selectedRoles.value = [];
            }
        });
    }
};
</script>

<style scoped>
.text-light {
    color: #e6eef6;
}

.text-muted {
    color: #9aa4b2;
}

.bg-dark-card {
    background: #0b1220;
}

.role-select {
    background: #1a2332;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    padding: 6px 10px;
    color: #e6eef6;
    font-size: 0.875rem;
    cursor: pointer;
    transition: border-color 0.2s ease;
    min-width: 120px;
}

.role-select:hover {
    border-color: rgba(255, 255, 255, 0.2);
}

.role-select:focus {
    outline: none;
    border-color: #60a5fa;
    box-shadow: 0 0 0 1px #60a5fa;
}

.bg-primary {
    background-color: #60a5fa;
}

.border-primary {
    border-color: #60a5fa;
}

.text-primary {
    color: #60a5fa;
}
</style>