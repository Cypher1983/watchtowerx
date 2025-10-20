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
                            Create User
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

                <!-- Bulk Actions -->
                <div v-if="selectedUsers.length > 0" class="mb-6">
                    <div class="bg-yellow-900/20 border border-yellow-600/20 rounded-lg p-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-yellow-300">
                                {{ selectedUsers.length }} user(s) selected
                            </span>
                            <div class="flex space-x-2">
                                <SecondaryButton @click="bulkAction('activate')" size="sm">
                                    Activate
                                </SecondaryButton>
                                <SecondaryButton @click="bulkAction('deactivate')" size="sm">
                                    Deactivate
                                </SecondaryButton>
                                <DangerButton @click="bulkAction('delete')" size="sm">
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
                                            :checked="selectedUsers.includes(user.id)"
                                            @change="toggleUserSelection(user.id)"
                                        />
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center">
                                            <div class="h-10 w-10 flex-shrink-0">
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
                                                <SecondaryButton size="sm">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </SecondaryButton>
                                            </Link>
                                            <Link :href="route('users.edit', user.id)">
                                                <SecondaryButton size="sm">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                    </svg>
                                                </SecondaryButton>
                                            </Link>
                                            <DangerButton 
                                                v-if="user.is_active"
                                                @click="toggleUserStatus(user)" 
                                                size="sm"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728L5.636 5.636m12.728 12.728L18.364 5.636M5.636 18.364l12.728-12.728"></path>
                                                </svg>
                                            </DangerButton>
                                            <SecondaryButton 
                                                v-else
                                                @click="toggleUserStatus(user)" 
                                                size="sm"
                                                class="text-green-400 hover:text-green-300"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                                </svg>
                                            </SecondaryButton>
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
                    <div v-if="users.links && users.links.length > 3" class="px-6 py-4 border-t border-white/10">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-muted">
                                Showing {{ users.from }} to {{ users.to }} of {{ users.total }} results
                            </div>
                            <div class="flex space-x-1">
                                <template v-for="(link, index) in users.links" :key="`link-${index}`">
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
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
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

const selectAll = computed({
    get: () => props.users.data && selectedUsers.value.length === props.users.data.length,
    set: (value) => {
        selectedUsers.value = value ? props.users.data.map(user => user.id) : [];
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

const bulkAction = (action) => {
    if (selectedUsers.value.length === 0) return;

    const actionText = {
        activate: 'activate',
        deactivate: 'deactivate',
        delete: 'delete'
    };

    if (confirm(`Are you sure you want to ${actionText[action]} ${selectedUsers.value.length} user(s)?`)) {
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
    return colors[role.toLowerCase()] || 'bg-gray-400/10 text-gray-400 border-gray-400/20';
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