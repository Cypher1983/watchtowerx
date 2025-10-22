<template>
    <Head title="User Management" />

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
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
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
                                        Error Code
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Error Type
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Error
                                    </th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Date Occurred
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="error in (errors.data ?? [])" :key="error.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-6 py-4 text-light whitespace-nowrap">
                                        {{ error.system }}
                                    </td>
                                    <td class="px-6 py-4 text-light whitespace-nowrap">
                                        {{ error.error_code }}
                                    </td>
                                    <td class="px-6 py-4 text-light whitespace-nowrap">
                                        {{ error.error_type }}
                                    </td>
                                    <td class="px-6 py-4 text-light">
                                        {{ error.error_message }}
                                    </td>
                                    <td class="px-6 py-4 text-light text-right whitespace-nowrap">
                                        {{ error.date_occurred }}
                                    </td>
                                </tr>
                                <tr v-if="!errors.data || errors.data.length === 0">
                                    <td colspan="5" class="px-6 py-4 text-center text-muted">
                                        No errors found.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="errors.links && Array.isArray(errors.links) && errors.links.length > 3" class="px-6 py-4 border-t border-white/10">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-muted">
                                Showing {{ errors.from }} to {{ errors.to }} of {{ errors.total }} results
                            </div>
                            <div class="flex space-x-1">
                                <template v-for="(link, index) in errors.links" :key="`link-${index}`">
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

const page = usePage();

const props = defineProps({
    errors: {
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
    router.get(route('errors.index'), filters.value, {
        preserveState: true,
        preserveScroll: true
    });
}, 300);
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