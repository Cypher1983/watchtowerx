<template>
    <Head title="Errors" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Errors</h1>
                    <p class="text-sm text-muted mt-1">View error logs</p>
                </div>
                <div class="flex space-x-2">

                </div>
            </div>
            <AlertsTabs />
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
                            <div class="flex flex-col sm:flex-row sm:flex-wrap gap-4 min-w-0">
                                <EnvironmentFilter v-model="env" id="errors-environment" />
                                <select
                                    v-model="filters.site_id"
                                    @change="updateFilters"
                                    class="role-select site-select"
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

                                <!-- View toggle -->
                                <div class="view-toggle" role="group" aria-label="View">
                                    <button
                                        type="button"
                                        :aria-pressed="filters.view === 'grouped'"
                                        @click="setView('grouped')"
                                        :class="['toggle-btn', filters.view === 'grouped' ? 'toggle-btn--active' : '']"
                                        title="Grouped view"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="3" y="3" width="7" height="4" rx="1"/>
                                            <rect x="3" y="10" width="7" height="4" rx="1"/>
                                            <rect x="3" y="17" width="7" height="4" rx="1"/>
                                            <line x1="14" y1="5" x2="21" y2="5"/>
                                            <line x1="14" y1="12" x2="21" y2="12"/>
                                            <line x1="14" y1="19" x2="21" y2="19"/>
                                        </svg>
                                        Grouped
                                    </button>
                                    <button
                                        type="button"
                                        :aria-pressed="filters.view === 'individual'"
                                        @click="setView('individual')"
                                        :class="['toggle-btn', filters.view === 'individual' ? 'toggle-btn--active' : '']"
                                        title="Individual view"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <line x1="8" y1="6" x2="21" y2="6"/>
                                            <line x1="8" y1="12" x2="21" y2="12"/>
                                            <line x1="8" y1="18" x2="21" y2="18"/>
                                            <line x1="3" y1="6" x2="3.01" y2="6"/>
                                            <line x1="3" y1="12" x2="3.01" y2="12"/>
                                            <line x1="3" y1="18" x2="3.01" y2="18"/>
                                        </svg>
                                        Individual
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Errors table -->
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
                                    <th v-if="filters.view === 'grouped'" class="px-6 py-4 text-center text-xs font-medium text-muted uppercase tracking-wider">
                                        Count
                                    </th>
                                    <th v-if="filters.view === 'grouped'" class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Last 7 days
                                    </th>
                                    <th v-else class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Message
                                    </th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Date Occurred
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="error in (errors.data ?? [])" :key="error.id ?? (error.system_id + error.error_code + error.error_type)" class="hover:bg-white/5 transition-colors">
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
                                    <td v-if="filters.view === 'grouped'" class="px-6 py-4 text-light text-center whitespace-nowrap">
                                        {{ error.count }}
                                    </td>
                                    <td v-if="filters.view === 'grouped'" class="px-6 py-4">
                                        <!-- One bar per day, oldest first; tallest day fills the box. -->
                                        <span
                                            v-if="error.trend?.length"
                                            role="img"
                                            :aria-label="`Last ${error.trend.length} days, oldest first: ${error.trend.join(', ')}`"
                                            class="error-trend"
                                        >
                                            <span
                                                v-for="(n, i) in error.trend"
                                                :key="i"
                                                class="error-trend__bar"
                                                :class="{ 'error-trend__bar--empty': n === 0 }"
                                                :style="{ height: n === 0 ? undefined : `${Math.max(12, (n / Math.max(...error.trend)) * 100)}%` }"
                                                :title="`${n} on ${trendDayLabel(i, error.trend.length)}`"
                                            />
                                        </span>
                                    </td>
                                    <td v-else class="px-6 py-4 text-light max-w-xs truncate" :title="error.error_message">
                                        {{ error.error_message }}
                                    </td>
                                    <td class="px-6 py-4 text-light text-right whitespace-nowrap">
                                        {{ error.date_occurred }}
                                    </td>
                                </tr>
                                <tr v-if="!errors.data || errors.data.length === 0">
                                    <td :colspan="filters.view === 'grouped' ? 7 : 6" class="px-6 py-4 text-center text-muted">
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
import { ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AlertsTabs from '@/Components/AlertsTabs.vue';
import Pagination from '@/Components/Pagination.vue';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';

const { getEnvBadgeColor } = useMonitoringFormatters();

// Trend bar i of n is (n - 1 - i) days before today; used for the bar tooltips.
const MS_PER_DAY = 24 * 60 * 60 * 1000;
const trendDayLabel = (i, n) => new Date(Date.now() - (n - 1 - i) * MS_PER_DAY)
    .toLocaleDateString(undefined, { day: 'numeric', month: 'short' });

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
    search:     props.filters.search     || '',
    per_page:   props.filters.per_page   || 15,
    site_id:    props.filters.site_id    || '',
    error_type: props.filters.error_type || '',
    view:       props.filters.view       || 'grouped',
});

// The server filters the errors, so a change of environment navigates again.
const { env } = useEnvironmentFilter({ onChange: () => navigate() });

const navigate = () => {
    router.get(route('errors.index'), { ...filters.value, env: env.value }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const updateFilters = debounce(navigate, 300);

const setView = (view) => {
    filters.value.view = view;
    navigate();
};

</script>

<style scoped>
.error-trend {
    display: flex;
    align-items: flex-end;
    gap: 3px;
    width: 7rem;
    height: 1.75rem;
}

.error-trend__bar {
    flex: 1;
    min-height: 2px;
    border-radius: 2px 2px 0 0;
    background: var(--status-warning);
}

/* A day without errors still shows as a thin baseline. */
.error-trend__bar--empty {
    height: 2px;
    background: var(--surface-strong);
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

/* Options read "name (url)", and a select is as wide as its longest option:
   cap it so the row (and the view toggle) stays on screen. */
@media (min-width: 640px) {
    .site-select {
        max-width: 16rem;
    }
}

.role-select:hover {
    border-color: rgba(255, 255, 255, 0.2);
}

.role-select:focus {
    outline: none;
    border-color: var(--primary);
    box-shadow: 0 0 0 1px var(--primary);
}

.view-toggle {
    display: flex;
    flex: none;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    overflow: hidden;
}

.toggle-btn {
    display: flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    font-size: 0.875rem;
    color: var(--text-secondary);
    background: var(--bg-card);
    border: none;
    cursor: pointer;
    transition: background 0.2s ease, color 0.2s ease;
    white-space: nowrap;
}

.toggle-btn:not(:last-child) {
    border-right: 1px solid rgba(255, 255, 255, 0.1);
}

.toggle-btn:hover {
    background: rgba(255, 255, 255, 0.05);
    color: var(--text-primary);
}

.toggle-btn--active {
    background: rgba(255, 255, 255, 0.08);
    color: var(--primary);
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
