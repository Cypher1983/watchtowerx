<template>
    <Head title="Errors" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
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
                    <div class="bg-dark-card rounded-lg p-4 border border-(--border-primary)">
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
                <div class="bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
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
                            <tbody class="divide-y divide-(--border-primary)">
                                <template v-for="day in days" :key="day.key">
                                    <tr class="error-day">
                                        <th :colspan="filters.view === 'grouped' ? 7 : 6" scope="colgroup" class="error-day__title">
                                            {{ filters.view === 'grouped' ? `Last seen ${day.label}` : day.label }}
                                        </th>
                                    </tr>
                                    <tr
                                        v-for="error in day.items"
                                        :key="error.id ?? (error.system_id + error.error_code + error.error_type)"
                                        class="error-row hover:bg-(--bg-hover) transition-colors"
                                        :class="{ 'error-row--selected': selected === error }"
                                        @click="openError(error)"
                                    >
                                        <td class="px-6 py-4 text-light whitespace-nowrap">
                                            <div>
                                                <button type="button" class="error-name text-sm font-medium text-light" @click.stop="openError(error)">{{ error.system_name }}</button>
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
                                </template>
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
        <SidePanel
            :open="selected !== null"
            :title="selected ? (selected.error_type || selected.error_code || 'Error') : ''"
            :eyebrow="selected?.system_name ?? ''"
            close-label="Close error"
            @close="closeError"
        >
            <template v-if="selected" #badges>
                <span
                    class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                    :class="getEnvBadgeColor(selected.system_env_type)"
                >{{ selected.system_env_type ?? 'N/A' }}</span>
                <span v-if="isGroup(selected)" class="error-panel__count">{{ selected.count }} {{ Number(selected.count) === 1 ? 'time' : 'times' }}</span>
            </template>

            <template v-if="selected">
                <section aria-labelledby="error-panel-message">
                    <h3 id="error-panel-message" class="side-panel-section">Message</h3>
                    <p class="error-panel__message">{{ selected.error_message || 'No message.' }}</p>
                </section>

                <dl class="side-panel-facts">
                    <dt>{{ isGroup(selected) ? 'Last seen' : 'Occurred' }}</dt>
                    <dd>{{ selected.date_occurred }}</dd>
                    <dt>Code</dt>
                    <dd>{{ selected.error_code || '—' }}</dd>
                    <dt>Type</dt>
                    <dd>{{ selected.error_type || '—' }}</dd>
                    <dt>Site</dt>
                    <dd>
                        <Link v-if="selected.system_id && can.viewMonitoredSites" :href="route('monitored-sites.show', selected.system_id)" class="error-panel__link">{{ selected.system_name }}</Link>
                        <template v-else>{{ selected.system_name }}</template>
                    </dd>
                    <dt>URL</dt>
                    <dd>{{ selected.system_url }}</dd>
                    <dt>ISP</dt>
                    <dd>{{ selected.system_isp }}</dd>
                </dl>

                <section v-if="isGroup(selected) && selected.trend?.length" aria-labelledby="error-panel-trend">
                    <h3 id="error-panel-trend" class="side-panel-section">Last {{ selected.trend.length }} days</h3>
                    <ol class="error-panel__days">
                        <li v-for="(n, i) in selected.trend" :key="i" class="error-panel__day">
                            <span class="error-panel__bar-box" aria-hidden="true">
                                <span
                                    class="error-trend__bar"
                                    :class="{ 'error-trend__bar--empty': n === 0 }"
                                    :style="{ height: n === 0 ? undefined : `${Math.max(12, (n / Math.max(...selected.trend)) * 100)}%` }"
                                />
                            </span>
                            <span class="error-panel__day-count">{{ n }}</span>
                            <span class="error-panel__day-label">{{ trendDayLabel(i, selected.trend.length) }}</span>
                        </li>
                    </ol>
                </section>
            </template>

            <template v-if="selected" #footer>
                <SecondaryButton v-if="isGroup(selected)" @click="showOccurrences(selected)">Show each occurrence</SecondaryButton>
                <SecondaryButton v-if="selected.system_id && can.viewMonitoredSites" :href="route('monitored-sites.show', selected.system_id)">Open site</SecondaryButton>
            </template>
        </SidePanel>
    </AuthenticatedLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import SidePanel from '@/Components/SidePanel.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AlertsTabs from '@/Components/AlertsTabs.vue';
import Pagination from '@/Components/Pagination.vue';
import EnvironmentFilter from '@/Components/EnvironmentFilter.vue';
import { useEnvironmentFilter } from '@/composables/useEnvironmentFilter.js';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';
import { debounce } from '@/utils/debounce.js';
import { groupByDay } from '@/utils/groupByDay.js';
import { useDateTime } from '@/composables/useDateTime.js';

const { getEnvBadgeColor } = useMonitoringFormatters();
const { formatDate } = useDateTime();

// Trend bar i of n is (n - 1 - i) days before today; used for the bar tooltips.
const MS_PER_DAY = 24 * 60 * 60 * 1000;
const trendDayLabel = (i, n) => new Date(Date.now() - (n - 1 - i) * MS_PER_DAY)
    .toLocaleDateString(undefined, { day: 'numeric', month: 'short' });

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

// Rows arrive newest first (a group by when it was last seen); one heading per day.
const days = computed(() => groupByDay(
    props.errors.data ?? [],
    (error) => error.occurred_at ?? error.last_occurred,
    formatDate,
));

const setView = (view) => {
    filters.value.view = view;
    navigate();
};

// ── Error panel ──────────────────────────────────────────────────────────────

// The search box matches part of the message, so a long one is cut to this.
const OCCURRENCE_SEARCH_LENGTH = 200;

const can = computed(() => page.props.auth?.user?.can ?? {});

const selected = ref(null);

// Grouped rows carry a count; individual ones an id.
const isGroup = (error) => error.count !== undefined;

const openError = (error) => { selected.value = error; };
const closeError = () => { selected.value = null; };

// The individual errors behind a group: same site and type, matching message.
const showOccurrences = (group) => {
    filters.value = {
        ...filters.value,
        view: 'individual',
        site_id: group.system_id ?? '',
        error_type: group.error_type ?? '',
        search: (group.error_message ?? '').slice(0, OCCURRENCE_SEARCH_LENGTH),
    };
    selected.value = null;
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


.error-row {
    cursor: pointer;
}

.error-day__title {
    padding: 0.625rem 1.5rem 0.375rem;
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-align: left;
    text-transform: uppercase;
}

.error-row--selected {
    background: var(--surface-subtle);
}

.error-name {
    padding: 0;
    background: none;
    border: 0;
    text-align: left;
    cursor: pointer;
}

.error-name:hover {
    text-decoration: underline;
}

.error-name:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.error-panel__count {
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.error-panel__message {
    margin: 0;
    color: var(--text-primary);
    font-size: 0.875rem;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.error-panel__link {
    color: var(--text-accent);
    text-decoration: none;
}

.error-panel__link:hover {
    text-decoration: underline;
}

.error-panel__days {
    display: flex;
    gap: 0.375rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.error-panel__day {
    display: flex;
    flex: 1;
    flex-direction: column;
    align-items: center;
    gap: 0.25rem;
    font-size: 0.75rem;
}

.error-panel__bar-box {
    display: flex;
    align-items: flex-end;
    width: 100%;
    height: 3rem;
}

.error-panel__day-count {
    color: var(--text-primary);
    font-variant-numeric: tabular-nums;
}

.error-panel__day-label {
    color: var(--text-muted);
    white-space: nowrap;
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
    border-color: var(--text-accent);
    box-shadow: 0 0 0 1px var(--text-accent);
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
    color: var(--text-accent);
}



</style>
