<template>
    <Head title="User Management" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">User Management</h2>
                    <p class="text-sm text-muted mt-1">Manage users, roles, and permissions</p>
                </div>
                <div class="flex space-x-2">
                    <a :href="route('users.export', filters)" target="_blank">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-4-4m4 4l4-4m-6 4h.01M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Export CSV
                        </SecondaryButton>
                    </a>
                    <Link :href="route('users.create')">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                            </svg>
                            Add
                        </PrimaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Search and filters -->
                <div class="mb-6">
                    <div class="bg-dark-card rounded-lg p-4 border border-white/10">
                        <div class="flex flex-col lg:flex-row gap-4">
                            <div class="flex-1">
                                <TextInput
                                    v-model="filters.search"
                                    placeholder="Search users by name or email..."
                                    class="w-full"
                                    @input="updateFilters"
                                />
                            </div>
                            <div class="flex flex-col sm:flex-row gap-4">
                                <select
                                    v-model="filters.role"
                                    @change="updateFilters"
                                    class="role-select"
                                >
                                    <option value="">All Roles</option>
                                    <option v-for="role in roles" :key="role.id" :value="role.name">
                                        {{ role.name }}
                                    </option>
                                </select>
                                <select
                                    v-model="filters.per_page"
                                    @change="updateFilters"
                                    class="role-select"
                                >
                                    <option value="15">15 per page</option>
                                    <option value="25">25 per page</option>
                                    <option value="50">50 per page</option>
                                    <option value="100">100 per page</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Refused action (e.g. deactivating the last active admin) -->
                <div v-if="actionError" class="mb-6 bg-red-900/20 border border-red-600/20 rounded-lg p-4 text-sm text-red-300">
                    {{ actionError }}
                </div>

                <!-- Bulk Actions -->
                <div v-if="selectedUsers.length > 0" class="mb-6">
                    <div class="bg-yellow-900/20 border border-yellow-600/20 rounded-lg p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-yellow-300">
                                {{ selectedUsers.length }} user(s) selected
                            </span>
                            <div class="flex space-x-2">
                                <SecondaryButton v-if="selectionAllows('toggle_status')" @click="bulkAction('activate')" size="sm">
                                    Activate
                                </SecondaryButton>
                                <SecondaryButton v-if="selectionAllows('toggle_status')" @click="bulkAction('deactivate')" size="sm">
                                    Deactivate
                                </SecondaryButton>
                                <DangerButton v-if="selectionAllows('delete')" @click="bulkAction('delete')" size="sm">
                                    Delete
                                </DangerButton>
                                <SecondaryButton @click="clearSelection" size="sm">
                                    Clear
                                </SecondaryButton>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Users table -->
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
                                        User
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Status
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Roles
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
                                <tr v-for="user in users.data" :key="user.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-6 py-4">
                                        <Checkbox
                                            v-if="isSelectable(user)"
                                            :checked="selectedUsers.includes(user.id)"
                                            @change="toggleUserSelection(user.id)"
                                        />
                                    </td>
                                    <td class="px-6 py-4">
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
                                    </td>
                                    <td class="px-6 py-4">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                            :class="getStatusBadgeColor(user.is_active)"
                                        >
                                            {{ getStatusText(user.is_active) }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex flex-wrap gap-1">
                                            <span 
                                                v-for="role in user.roles" 
                                                :key="role"
                                                :class="getRoleBadgeColor(role)"
                                                class="inline-flex px-2 py-1 text-xs font-medium rounded-full border capitalize"
                                            >
                                                {{ role }}
                                            </span>
                                            <span v-if="user.roles.length === 0" class="text-xs text-muted">
                                                No roles
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-muted">{{ user.created_at }}</span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <Link :href="route('users.show', user.id)">
                                                <IconButton :type="'primary'" :title="'View User'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <Link :href="route('users.edit', user.id)">
                                                <IconButton :type="'warning'" :title="'Edit User'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <IconButton 
                                                v-if="user.can.toggle_status"
                                                :type="user.is_active ? 'danger' : 'success'" 
                                                :title="user.is_active ? 'Deactivate User' : 'Activate User'" 
                                                @click="toggleUserStatus(user)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728L5.636 5.636m12.728 12.728L18.364 5.636M5.636 18.364l12.728-12.728"></path>
                                                </svg>
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="users.data.length === 0">
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <div class="text-muted">
                                            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.196-2.121l-.041-.088A5 5 0 0112 14a5 5 0 00-4.763 1.791l-.041.088A3 3 0 002 18v2h5.172a3 3 0 00-.172-1z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14a4 4 0 100-8 4 4 0 000 8z" />
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No users found</p>
                                            <p class="text-sm">
                                                {{ filters.search || filters.role ? 'No users match your search criteria.' : 'Get started by creating your first user.' }}
                                            </p>
                                            <Link v-if="!filters.search && !filters.role" :href="route('users.create')" class="mt-4 inline-block">
                                                <PrimaryButton>Create Your First User</PrimaryButton>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <Pagination
                        :links="users.links"
                        :from="users.from"
                        :to="users.to"
                        :total="users.total"
                    />
                </div>
            </div>
        </div>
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
import TextInput from '@/Components/TextInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
import { useConfirm } from '@/composables/useConfirm.js';
import Pagination from '@/Components/Pagination.vue';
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
    users: {
        type: Object,
        default: () => ({})
    },
    roles: {
        type: Array,
        default: () => []
    },
    filters: {
        type: Object,
        default: () => ({})
    }
});

const filters = ref({
    search: props.filters.search || '',
    role: props.filters.role || '',
    per_page: props.filters.per_page || 15
});

const selectedUsers = ref([]);

const actionError = computed(() => {
    const errors = page.props.errors || {};

    return errors.status || errors.bulk_action || errors.delete || null;
});

// Rows the signed-in user may act on (never their own account).
const isSelectable = (user) => user.can.toggle_status || user.can.delete;
const selectableUsers = computed(() => (props.users.data || []).filter(isSelectable));

// A bulk action is offered only when every selected user allows it.
const selectionAllows = (action) => selectableUsers.value
    .filter(user => selectedUsers.value.includes(user.id))
    .every(user => user.can[action]);

const selectAll = computed({
    get: () => selectableUsers.value.length > 0 && selectedUsers.value.length === selectableUsers.value.length,
    set: (value) => {
        selectedUsers.value = value ? selectableUsers.value.map(user => user.id) : [];
    }
});

const updateFilters = debounce(() => {
    router.get(route('users.index'), filters.value, {
        preserveState: true,
        preserveScroll: true
    });
}, 300);

const toggleSelectAll = () => {
    selectAll.value = !selectAll.value;
};

const toggleUserSelection = (userId) => {
    const index = selectedUsers.value.indexOf(userId);
    if (index > -1) {
        selectedUsers.value.splice(index, 1);
    } else {
        selectedUsers.value.push(userId);
    }
};

const clearSelection = () => {
    selectedUsers.value = [];
};

const { confirm } = useConfirm();

const bulkAction = async (action) => {
    const count = selectedUsers.value.length;
    if (count === 0) return;

    const dialogs = {
        activate: {
            title: 'Activate Users',
            message: `Activate ${count} user(s)? They will be able to sign in again.`,
            confirmText: `Activate ${count} User(s)`,
            type: 'info',
        },
        deactivate: {
            title: 'Deactivate Users',
            message: `Deactivate ${count} user(s)? They won't be able to sign in until reactivated.`,
            confirmText: `Deactivate ${count} User(s)`,
            type: 'warning',
        },
        delete: {
            title: 'Delete Users',
            message: `Permanently delete ${count} user(s)? This cannot be undone.`,
            confirmText: `Delete ${count} User(s)`,
            type: 'danger',
        },
    };

    if (await confirm(dialogs[action])) {
        router.post(route('users.bulk-action'), {
            action,
            user_ids: selectedUsers.value
        }, {
            onSuccess: () => {
                selectedUsers.value = [];
            }
        });
    }
};

const toggleUserStatus = (user) => {
    router.patch(route('users.toggle-status', user.id));
};

const getStatusBadgeColor = (isActive) => {
    return isActive 
        ? 'bg-green-400/10 text-green-400 border-green-400/20' 
        : 'bg-red-400/10 text-red-400 border-red-400/20';
};

const getStatusText = (isActive) => {
    return isActive ? 'Active' : 'Inactive';
};

const getRoleBadgeColor = (role) => {
    const colors = {
        'admin': 'bg-red-400/10 text-red-400 border-red-400/20',
        'manager': 'bg-blue-400/10 text-blue-400 border-blue-400/20',
        'user': 'bg-green-400/10 text-green-400 border-green-400/20',
        'viewer': 'bg-yellow-400/10 text-yellow-400 border-yellow-400/20'
    };
    return colors[role.toLowerCase()] || 'bg-muted/10 text-muted border-muted/20';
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

.bg-muted {
    background: var(--bg-card);
}

.role-select {
    background: var(--bg-secondary);
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    padding: 6px 10px;
    color: var(--text-primary);
    font-size: 0.875rem;
    cursor: pointer;
    transition: border-color 0.2s ease;
    min-width: 120px;
}

.role-select:hover {
    border-color: var(--border-secondary);
}

.role-select:focus {
    outline: none;
    border-color: var(--text-accent);
    box-shadow: 0 0 0 1px var(--text-accent);
}

.bg-primary {
    background-color: var(--text-accent);
}

.border-primary {
    border-color: var(--text-accent);
}

.text-primary {
    color: var(--text-accent);
}
</style>