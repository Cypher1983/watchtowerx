<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IconButton from '@/Components/IconButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import TextInput from '@/Components/TextInput.vue';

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
    sites: {
        type: Object,
        default: () => ({})
    },
    filters: {
        type: Object,
        default: () => ({})
    }
});

const filters = ref({
    search: props.filters.search || '',
    per_page: props.filters.per_page || 15
});

const showDeleteModal = ref(false);
const siteToDelete = ref(null);

const updateFilters = debounce(() => {
    router.get(route('monitored-sites.index'), filters.value, {
        preserveState: true,
        preserveScroll: true
    });
}, 300);

const openDeleteModal = (site) => {
    siteToDelete.value = site;
    showDeleteModal.value = true;
};

const closeDeleteModal = () => {
    showDeleteModal.value = false;
    siteToDelete.value = null;
};

const deleteSite = () => {
    if (siteToDelete.value) {
        router.delete(route('monitored-sites.destroy', siteToDelete.value.id), {
            onSuccess: () => closeDeleteModal(),
        });
    }
};

const toggleActive = (site) => {
    router.patch(route('monitored-sites.toggle-active', site.id));
};

const getStatusColor = (status) => {
    switch (status) {
        case 'Up':
            return 'text-green-400';
        case 'Down':
            return 'text-red-400';
        case 'Warning':
            return 'text-yellow-400';
        default:
            return 'text-gray-400';
    }
};

const getStatusBadgeColor = (status) => {
    switch (status) {
        case 'Up':
            return 'bg-green-400/10 text-green-400 border-green-400/20';
        case 'Down':
            return 'bg-red-400/10 text-red-400 border-red-400/20';
        case 'Warning':
            return 'bg-yellow-400/10 text-yellow-400 border-yellow-400/20';
        default:
            return 'bg-gray-400/10 text-gray-400 border-gray-400/20';
    }
};

const getEnvBadgeColor = (env) => {
    switch (env) {
        case 'Production':
            return 'bg-green-400/10 text-green-400 border-green-400/20';
        case 'Staging':
            return 'bg-yellow-400/10 text-yellow-400 border-yellow-400/20';
        case 'Development':
            return 'bg-blue-400/10 text-blue-400 border-blue-400/20';
        default:
            return 'bg-gray-400/10 text-gray-400 border-gray-400/20';
    }
};

const formatUptime = (uptime) => {
    if (!uptime) return 'N/A';
    return `${parseFloat(uptime).toFixed(2)}%`;
};

const formatDate = (dateString) => {
    if (!dateString) return 'Never';
    return new Date(dateString).toLocaleString();
};

const getErrorBadgeColor = (errorCount) => {
    if (errorCount === 0) {
        return 'bg-green-400/10 text-green-400 border-green-400/20';
    } else if (errorCount <= 5) {
        return 'bg-yellow-400/10 text-yellow-400 border-yellow-400/20';
    } else {
        return 'bg-red-400/10 text-red-400 border-red-400/20';
    }
};

const getErrorMessage = (errorCount) => {
    if (errorCount === 0) return 'No errors';
    return errorCount === 1 ? '1 error' : `${errorCount} errors`;
};
</script>

<template>
    <Head title="Monitored Sites" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Monitored Sites</h2>
                    <p class="text-sm text-muted mt-1">Manage and monitor your websites and services</p>
                </div>
                <div class="flex space-x-2">
                    <a :href="route('monitored-sites.export', filters)" target="_blank">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-4-4m4 4l4-4m-6 4h.01M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Export CSV
                        </SecondaryButton>
                    </a>
                    <Link :href="route('monitored-sites.create')">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Add New Site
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
                                    placeholder="Search sites by name, URL, or notes..."
                                    class="w-full"
                                    @input="updateFilters"
                                />
                            </div>
                            <div class="flex flex-col sm:flex-row gap-4">
                                <select
                                    v-model="filters.per_page"
                                    @change="updateFilters"
                                    class="select-style"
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

                <!-- Sites table -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Site
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Status
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Env. Type
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Uptime
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Last Checked
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Errors (24h)
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Active
                                    </th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="site in sites.data" :key="site.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-6 py-4">
                                        <div>
                                            <div class="text-sm font-medium text-light">{{ site.name }}</div>
                                            <div class="text-sm text-muted">{{ site.url }}</div>
                                            <div v-if="site.host" class="text-xs text-muted mt-1">Hosted with <strong>{{ site.host }}</strong></div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                            :class="getStatusBadgeColor(site.status)"
                                        >
                                            {{ site.status }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                            :class="getEnvBadgeColor(site.env_type)"
                                        >{{ site.env_type ?? 'N/A' }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-light">{{ formatUptime(site.uptime_30d) }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-muted">{{ formatDate(site.last_checked_at) }}</span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border cursor-help"
                                            :class="getErrorBadgeColor(site.errors_24h || 0)"
                                            :title="getErrorMessage(site.errors_24h || 0) + ' in the last 24 hours'"
                                        >
                                            {{ site.errors_24h || 0 }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <button
                                            @click="toggleActive(site)"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-dark"
                                            :class="site.is_active ? 'bg-primary' : 'bg-gray-600'"
                                        >
                                            <span
                                                class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                                                :class="site.is_active ? 'translate-x-6' : 'translate-x-1'"
                                            />
                                        </button>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <Link :href="route('monitored-sites.show', site.id)">
                                                <IconButton :type="'primary'" :title="'View Monitored Site'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <Link :href="route('monitored-sites.edit', site.id)">
                                                <IconButton :type="'warning'" :title="'Edit Monitored Site'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <IconButton :type="'danger'" :title="'Delete Monitored Site'"
                                                @click="openDeleteModal(site)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="sites.data.length === 0">
                                    <td colspan="8" class="px-6 py-12 text-center">
                                        <div class="text-muted">
                                            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No sites found</p>
                                            <p class="text-sm">
                                                {{ filters.search ? 'No sites match your search criteria.' : 'Get started by adding your first monitored site.' }}
                                            </p>
                                            <Link v-if="!filters.search" :href="route('monitored-sites.create')" class="mt-4 inline-block">
                                                <PrimaryButton>Add Your First Site</PrimaryButton>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="sites.links && sites.links.length > 3" class="px-6 py-4 border-t border-white/10">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-muted">
                                Showing {{ sites.from }} to {{ sites.to }} of {{ sites.total }} results
                            </div>
                            <div class="flex space-x-1">
                                <template v-for="link in sites.links" :key="link.label">
                                    <Link
                                        v-if="link.url"
                                        :href="link.url"
                                        class="px-3 py-2 text-sm rounded-md transition-colors"
                                        :class="[
                                            link.active
                                                ? 'bg-primary text-white'
                                                : 'text-muted hover:text-light hover:bg-white/5'
                                        ]"
                                    >
                                        <span v-html="link.label"></span>
                                    </Link>
                                    <span
                                        v-else
                                        class="px-3 py-2 text-sm rounded-md transition-colors text-gray-500 cursor-not-allowed"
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
        <Modal :show="showDeleteModal" @close="closeDeleteModal">
            <div class="p-6">
                <div class="flex items-center">
                    <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                        <svg class="h-6 w-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                        </svg>
                    </div>
                    <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                        <h3 class="text-base font-semibold leading-6 text-light">Delete Monitored Site</h3>
                        <div class="mt-2">
                            <p class="text-sm text-muted">
                                Are you sure you want to delete "<span class="font-medium">{{ siteToDelete?.name }}</span>"?
                                This action cannot be undone and will also delete all associated uptime logs and alerts.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="mt-5 sm:mt-4 sm:flex sm:flex-row-reverse">
                    <DangerButton @click="deleteSite" class="w-full sm:ml-3 sm:w-auto">
                        Delete Site
                    </DangerButton>
                    <SecondaryButton @click="closeDeleteModal" class="mt-3 w-full sm:mt-0 sm:w-auto">
                        Cancel
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>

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

.select-style {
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

.select-style:hover {
    border-color: rgba(255, 255, 255, 0.2);
}

.select-style:focus {
    outline: none;
    border-color: #60a5fa;
    box-shadow: 0 0 0 1px #60a5fa;
}
</style>