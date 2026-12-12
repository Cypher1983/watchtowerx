<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AlertsTabs from '@/Components/AlertsTabs.vue';
import IndexToolbar from '@/Components/Index/IndexToolbar.vue';
import EmptyState from '@/Components/Index/EmptyState.vue';
import Pagination from '@/Components/Pagination.vue';
import IconButton from '@/Components/IconButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime } = useDateTime();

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
    telegram: {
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

const clearSearch = () => {
    filters.value.search = '';
    updateFilters();
};

const updateFilters = debounce(() => {
    router.get(route('telegram-activity'), filters.value, {
        preserveState: true,
        preserveScroll: true
    });
}, 300);

const formatDate = (dateString) => formatDateTime(dateString, {}, 'Never');
</script>

<template>
    <Head title="Telegram Activity" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Telegram Activity</h1>
                    <p class="text-sm text-muted mt-1">Recent Telegram notifications and activity</p>
                </div>
            </div>
            <AlertsTabs />
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Search and filters -->
                <IndexToolbar
                    v-model:search="filters.search"
                    search-placeholder="Search Telegram messages…"
                    search-label="Search Telegram messages"
                    :shown="telegram.data?.length ?? 0"
                    :total="telegram.total ?? 0"
                    noun="messages"
                    @update:search="updateFilters"
                >
                    <template #filters>
                        <select v-model="filters.per_page" aria-label="Messages per page" class="select-style" @change="updateFilters">
                            <option value="15">15 per page</option>
                            <option value="25">25 per page</option>
                            <option value="50">50 per page</option>
                            <option value="100">100 per page</option>
                        </select>
                    </template>
                </IndexToolbar>

                <!-- Activity table -->
                <div class="bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Message
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Sent At
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Time Ago
                                    </th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-(--border-primary)">
                                <tr v-for="activity in telegram.data" :key="activity.id" class="hover:bg-(--bg-hover) transition-colors">
                                    <td class="px-6 py-4">
                                        <div class="text-sm text-light wrap-break-word break-all">
                                            {{ activity.message_text }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 align-top">
                                        <div class="text-sm text-muted">
                                            {{ formatDate(activity.sent_at) }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 align-top">
                                        <div class="text-sm text-muted whitespace-nowrap">
                                            {{ activity.time }}
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-right align-top">
                                        <div class="flex items-start justify-end">
                                            <Link :href="route('telegram-activity.show', activity.id)">
                                                <IconButton :type="'primary'" :title="'View Details'">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                    </svg>
                                                </IconButton>
                                            </Link>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="telegram.data.length === 0">
                                    <td colspan="4">
                                        <EmptyState
                                            title="No Telegram activity found"
                                            message="Telegram messages will appear here once notifications are sent."
                                            :filtered="!!filters.search"
                                            filtered-message="No messages match your search."
                                            @clear="clearSearch"
                                        >
                                            <template #icon>
                                                <svg class="h-12 w-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                                </svg>
                                            </template>
                                        </EmptyState>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <Pagination
                        :links="telegram.links"
                        :from="telegram.from"
                        :to="telegram.to"
                        :total="telegram.total"
                    />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>



.select-style {
    background: var(--bg-card);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    padding: 6px 10px;
    color: var(--text-primary);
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
    border-color: var(--text-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--text-accent) 10%, transparent);
}
</style>
