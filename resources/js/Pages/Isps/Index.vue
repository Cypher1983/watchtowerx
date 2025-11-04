<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import IconButton from '@/Components/IconButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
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
    isps: {
        type: Array,
        default: () => []
    }
});

const search = ref('');
const showDeleted = ref(false);
const showDeleteModal = ref(false);
const showForceDeleteModal = ref(false);
const ispToDelete = ref(null);
const ispToForceDelete = ref(null);

const filteredIsps = computed(() => {
    let isps = props.isps;

    if (!showDeleted.value) {
        isps = isps.filter(isp => !isp.deleted_at);
    }

    if (!search.value) return isps;

    return isps.filter(isp =>
        isp.name.toLowerCase().includes(search.value.toLowerCase()) ||
        isp.code.toLowerCase().includes(search.value.toLowerCase()) ||
        isp.country_display.toLowerCase().includes(search.value.toLowerCase()) ||
        (isp.website && isp.website.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.contact_email && isp.contact_email.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.contact_phone && isp.contact_phone.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.info_email && isp.info_email.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.info_phone && isp.info_phone.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.sales_email && isp.sales_email.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.sales_phone && isp.sales_phone.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.support_email && isp.support_email.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.support_phone && isp.support_phone.toLowerCase().includes(search.value.toLowerCase())) ||
        (isp.notes && isp.notes.toLowerCase().includes(search.value.toLowerCase()))
    );
});

const openDeleteModal = (isp) => {
    ispToDelete.value = isp;
    showDeleteModal.value = true;
};

const closeDeleteModal = () => {
    showDeleteModal.value = false;
    ispToDelete.value = null;
};

const deleteIsp = () => {
    if (ispToDelete.value) {
        router.delete(route('isps.destroy', ispToDelete.value.id), {
            onSuccess: () => closeDeleteModal(),
        });
    }
};

const restoreIsp = (isp) => {
    router.patch(route('isps.restore', isp.id));
};

const openForceDeleteModal = (isp) => {
    ispToForceDelete.value = isp;
    showForceDeleteModal.value = true;
};

const closeForceDeleteModal = () => {
    showForceDeleteModal.value = false;
    ispToForceDelete.value = null;
};

const forceDeleteIsp = () => {
    if (ispToForceDelete.value) {
        router.delete(route('isps.force-delete', ispToForceDelete.value.id), {
            onSuccess: () => closeForceDeleteModal(),
        });
    }
};

const toggleActive = (isp) => {
    router.patch(route('isps.toggle-active', isp.id));
};

const getStatusBadgeColor = (isActive) => {
    return isActive
        ? 'bg-green-400/10 text-green-400 border-green-400/20'
        : 'bg-red-400/10 text-red-400 border-red-400/20';
};

const formatDate = (dateString) => {
    if (!dateString) return 'Never';
    return new Date(dateString).toLocaleString();
};
</script>

<template>
    <Head title="ISPs" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Internet Service Providers</h2>
                    <p class="text-sm text-muted mt-1">Manage ISP information and contact details</p>
                </div>
                <div class="flex space-x-2">
                    <a :href="route('isps.export')" target="_blank">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-4-4m4 4l4-4m-6 4h.01M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            Export CSV
                        </SecondaryButton>
                    </a>
                    <Link :href="route('isps.create')">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                            </svg>
                            Add New ISP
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
                        <div class="flex flex-col sm:flex-row gap-4">
                            <div class="flex-1">
                                <TextInput
                                    v-model="search"
                                    placeholder="Search ISPs by name, code, country, or contact info..."
                                    class="w-full"
                                />
                            </div>
                            <div class="flex items-center gap-4">
                                <label class="flex items-center">
                                    <input
                                        type="checkbox"
                                        v-model="showDeleted"
                                        class="rounded border-gray-300 text-primary shadow-sm focus:ring-primary"
                                    />
                                    <span class="ml-2 text-sm text-muted">Show deleted ISPs</span>
                                </label>
                                <div class="text-sm text-muted">
                                    {{ filteredIsps.length }} of {{ isps.length }} ISPs
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ISPs table -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        ISP
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Country
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Support Info
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Website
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
                                <tr v-for="isp in filteredIsps" :key="isp.id" class="hover:bg-white/5 transition-colors" :class="{ 'opacity-60': isp.deleted_at }">
                                    <td class="px-6 py-4">
                                        <div>
                                            <div class="text-sm font-medium text-light" :class="{ 'line-through': isp.deleted_at }">
                                                {{ isp.name }}
                                                <span v-if="isp.deleted_at" class="ml-2 inline-flex px-2 py-1 text-xs font-medium rounded-full bg-red-400/10 text-red-400 border border-red-400/20">
                                                    Deleted
                                                </span>
                                            </div>
                                            <div class="text-sm text-muted">{{ isp.display_name }}</div>
                                            <div v-if="isp.notes" class="text-xs text-muted mt-1 max-w-xs truncate" :title="isp.notes">
                                                {{ isp.notes }}
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-light">{{ isp.country_display }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="text-sm">
                                            <div v-if="isp.support_email" class="text-light">
                                                <svg class="w-3 h-3 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                                </svg>
                                                {{ isp.support_email }}
                                            </div>
                                            <div v-if="isp.support_phone" class="text-muted mt-1">
                                                <svg class="w-3 h-3 inline mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                                                </svg>
                                                {{ isp.support_phone }}
                                            </div>
                                            <span v-if="!isp.support_email && !isp.support_phone" class="text-muted">No contact info</span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <a
                                            v-if="isp.website"
                                            :href="isp.website"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="text-primary hover:text-primary-light text-sm underline"
                                        >
                                            {{ isp.website.replace(/^https?:\/\//, '') }}
                                        </a>
                                        <span v-else class="text-muted text-sm">-</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <button
                                            v-if="!isp.deleted_at"
                                            @click="toggleActive(isp)"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-dark"
                                            :class="isp.is_active ? 'bg-primary' : 'bg-gray-600'"
                                        >
                                            <span
                                                class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                                                :class="isp.is_active ? 'translate-x-6' : 'translate-x-1'"
                                            />
                                        </button>
                                        <span v-else class="text-sm text-muted">-</span>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <!-- View button -->
                                            <Link :href="route('isps.show', isp.id)">
                                                <IconButton :type="'primary'" :title="'View ISP Details'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <!-- Edit button (only for non-deleted ISPs) -->
                                            <Link v-if="!isp.deleted_at" :href="route('isps.edit', isp.id)">
                                                <IconButton :type="'warning'" :title="'Edit ISP'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                            <!-- Restore button (only for deleted ISPs) -->
                                            <IconButton
                                                v-if="isp.deleted_at"
                                                :type="'success'"
                                                :title="'Restore ISP'"
                                                @click="restoreIsp(isp)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                </svg>
                                            </IconButton>
                                            <!-- Delete/Restore buttons -->
                                            <IconButton
                                                v-if="!isp.deleted_at"
                                                :type="'danger'"
                                                :title="'Delete ISP'"
                                                @click="openDeleteModal(isp)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                            </IconButton>
                                            <!-- Force delete button (only for deleted ISPs) -->
                                            <IconButton
                                                v-if="isp.deleted_at"
                                                :type="'danger'"
                                                :title="'Permanently Delete ISP'"
                                                @click="openForceDeleteModal(isp)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16M10 11v6M14 11v6" />
                                                </svg>
                                            </IconButton>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="filteredIsps.length === 0">
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <div class="text-muted">
                                            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No ISPs found</p>
                                            <p class="text-sm">
                                                {{ search ? 'No ISPs match your search criteria.' : 'Get started by adding your first ISP.' }}
                                            </p>
                                            <Link v-if="!search" :href="route('isps.create')" class="mt-4 inline-block">
                                                <PrimaryButton>Add Your First ISP</PrimaryButton>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showDeleteModal"
            title="Delete ISP"
            :message="`Are you sure you want to delete &quot;<span class='font-medium text-light'>${ispToDelete?.name}</span>&quot;?`"
            confirm-text="Delete ISP"
            cancel-text="Cancel"
            type="danger"
            @confirm="deleteIsp"
            @cancel="closeDeleteModal"
            @close="closeDeleteModal"
        />

        <!-- Force Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showForceDeleteModal"
            title="Force Delete ISP"
            :message="`Are you sure you want to force delete &quot;<span class='font-medium text-light'>${ispToForceDelete?.name}</span>&quot;? This action cannot be undone and will permanently remove the ISP and all its data.`"
            confirm-text="Force Delete ISP"
            cancel-text="Cancel"
            type="danger"
            @confirm="forceDeleteIsp"
            @cancel="closeForceDeleteModal"
            @close="closeForceDeleteModal"
        />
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
</style>