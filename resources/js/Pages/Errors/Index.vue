<template>
    <Head title="Errors" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Errors</h2>
                    <p class="text-sm text-muted mt-1">View error logs</p>
                </div>
                <div class="flex space-x-2">
                    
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
                                    placeholder="Search errors by message or error code..."
                                    class="w-full"
                                    @input="updateFilters"
                                />
                            </div>
                            <div class="flex flex-col sm:flex-row gap-4">
                                <select
                                    v-model="filters.site_id"
                                    @change="updateFilters"
                                    class="role-select"
                                >
                                    <option value="">All Sites</option>
                                    <option v-for="site in sites" :key="site.id" :value="site.id">
                                        {{ site.name }} ({{ site.url }})
                                    </option>
                                </select>
                                <select
                                    v-model="filters.error_type"
                                    @change="updateFilters"
                                    class="role-select"
                                >
                                    <option value="">All Error Types</option>
                                    <option v-for="type in errorTypes" :key="type" :value="type">
                                        {{ type }}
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

                <!-- Users table -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        System
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Env. Type
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Error Code
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Error Type
                                    </th>
                                    <th class="px-6 py-4 text-center text-xs font-medium text-muted uppercase tracking-wider">
                                        Count
                                    </th>
                                    <!-- <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Error
                                    </th> -->
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Date Occurred
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="error in (errors.data ?? [])" :key="error.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-6 py-4 text-light whitespace-nowrap">
                                        <div>
                                            <div class="text-sm font-medium text-light">{{ error.system_name }}</div>
                                            <div class="text-sm text-muted">{{ error.system_url }}</div>
                                            <div v-if="error.system_isp" class="text-xs text-muted mt-1">Hosted with <strong>{{ error.system_isp }}</strong></div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                            :class="getEnvBadgeColor(error.system_env_type)"
                                        >{{ error.system_env_type ?? 'N/A' }}</span>
                                    </td>
                                    <td class="px-6 py-4 text-light whitespace-nowrap">
                                        {{ error.error_code }}
                                    </td>
                                    <td class="px-6 py-4 text-light whitespace-nowrap">
                                        {{ error.error_type }}
                                    </td>
                                    <td class="px-6 py-4 text-light text-center whitespace-nowrap">
                                        {{ error.count }}
                                    </td>
                                    <!-- <td class="px-6 py-4 text-light">
                                        {{ error.error_message }}
                                    </td> -->
                                    <td class="px-6 py-4 text-light text-right whitespace-nowrap">
                                        {{ error.date_occurred }}
                                    </td>
                                </tr>
                                <tr v-if="!errors.data || errors.data.length === 0">
                                    <td colspan="7" class="px-6 py-4 text-center text-muted">
                                        No errors found.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <Pagination
                        :links="errors.links"
                        :from="errors.from"
                        :to="errors.to"
                        :total="errors.total"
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
    errors: {
        type: Object,
        default: () => ({})
    },
    filters: {
        type: Object,
        default: () => ({})
    },
    sites: {
        type: Array,
        default: () => []
    },
    errorTypes: {
        type: Array,
        default: () => []
    }
});

const filters = ref({
    search: props.filters.search || '',
    per_page: props.filters.per_page || 15,
    site_id: props.filters.site_id || '',
    error_type: props.filters.error_type || ''
});

const updateFilters = debounce(() => {
    router.get(route('errors.index'), filters.value, {
        preserveState: true,
        preserveScroll: true
    });
}, 300);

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

.role-select {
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

.role-select:hover {
    border-color: rgba(255, 255, 255, 0.2);
}

.role-select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 1px var(--primary);
}

.bg-primary {
    background-color: var(--primary);
}

.border-primary {
    border-color: var(--primary);
}

.text-primary {
    color: var(--primary);
}
</style>