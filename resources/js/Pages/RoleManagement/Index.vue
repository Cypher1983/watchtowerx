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
                            <div class="flex flex-col sm:flex-row gap-4">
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
                                <tr v-for="role in roles.data" :key="role.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-6 py-4">
                                        <Checkbox
                                            :checked="selectedRoles.includes(role.id)"
                                            @change="toggleRoleSelection(role.id)"
                                            :disabled="!role.can_be_deleted"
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
                                                <div class="text-sm font-medium text-light flex items-center">
                                                    {{ role.name }}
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
                                            <span v-if="role.permissions_count === 0" class="text-sm text-muted">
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
                                    <td class="px-6 py-4 text-sm text-muted">
                                        {{ role.created_at }}
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm font-medium">
                                        <div class="flex items-center justify-end space-x-2">
                                            <Link :href="route('roles.show', role.id)">
                                                <SecondaryButton size="sm">
                                                    View
                                                </SecondaryButton>
                                            </Link>
                                            <Link :href="route('roles.edit', role.id)">
                                                <SecondaryButton size="sm">
                                                    Edit
                                                </SecondaryButton>
                                            </Link>
                                            <DangerButton 
                                                v-if="role.can_be_deleted"
                                                @click="deleteRole(role)" 
                                                size="sm"
                                            >
                                                Delete
                                            </DangerButton>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="bg-white/5 px-6 py-4 border-t border-white/10">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-muted">
                                Showing {{ roles.from }} to {{ roles.to }} of {{ roles.total }} results
                            </div>
                            <div class="flex space-x-2">
                                <Link 
                                    v-for="link in roles.links" 
                                    :key="link.label"
                                    :href="link.url"
                                    :class="[
                                        'px-3 py-2 text-sm rounded-md transition-colors',
                                        link.active 
                                            ? 'bg-primary text-white' 
                                            : 'text-muted hover:text-light hover:bg-white/5',
                                        !link.url ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer'
                                    ]"
                                >
                                    <span v-html="link.label"></span>
                                </Link>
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
import { Head, Link, router } from '@inertiajs/vue3';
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

const props = defineProps({
    roles: Object,
    filters: Object,
});

const selectedRoles = ref([]);

const filters = ref({
    search: props.filters.search || '',
    per_page: props.filters.per_page || 15,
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

const deleteRole = (role) => {
    if (confirm(`Are you sure you want to delete the role "${role.name}"? This action cannot be undone.`)) {
        router.delete(route('roles.destroy', role.id));
    }
};

const bulkAction = (action) => {
    const actionText = {
        'delete': 'delete'
    };
    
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