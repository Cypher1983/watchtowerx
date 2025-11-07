<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TextInput from '@/Components/TextInput.vue';
import IconButton from '@/Components/IconButton.vue';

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

const updateFilters = debounce(() => {
    router.get(route('telegram-activity'), filters.value, {
        preserveState: true,
        preserveScroll: true
    });
}, 300);

const formatDate = (dateString) => {
    if (!dateString) return 'Never';
    return new Date(dateString).toLocaleString();
};
</script>

<template>
    <Head title="Telegram Activity" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Telegram Activity</h2>
                    <p class="text-sm text-muted mt-1">Recent Telegram notifications and activity</p>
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
                                    placeholder="Search telegram messages..."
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

                <!-- Activity table -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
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
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="activity in telegram.data" :key="activity.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-6 py-4">
                                        <div class="text-sm text-light break-words break-all">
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
                                    <td colspan="4" class="px-6 py-8 text-center text-muted">
                                        <div class="flex flex-col items-center">
                                            <svg class="w-12 h-12 mb-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No Telegram activity found</p>
                                            <p class="text-sm">
                                                {{ filters.search ? 'Try adjusting your search criteria.' : 'Telegram messages will appear here once notifications are sent.' }}
                                            </p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="telegram.links && telegram.links.length > 3" class="px-6 py-4 border-t border-white/10">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-muted">
                                Showing {{ telegram.from }} to {{ telegram.to }} of {{ telegram.total }} results
                            </div>
                            <div class="flex space-x-1">
                                <template v-for="link in telegram.links" :key="link.label">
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

.bg-primary {
    background: var(--primary);
}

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
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(110, 231, 183, 0.1);
}
</style>