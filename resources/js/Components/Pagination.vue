<template>
    <div v-if="links && links.length > 3" class="px-6 py-4 border-t border-(--border-primary)">
        <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
            <div class="text-sm text-muted text-center sm:text-left">
                Showing {{ from }} to {{ to }} of {{ total }} results
            </div>
            <div class="flex flex-wrap justify-center gap-1">
                <template v-for="(link, index) in links" :key="`pagination-link-${index}`">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        class="pagination-link"
                        :class="[
                            link.active
                                ? 'pagination-link-active'
                                : 'pagination-link-inactive'
                        ]"
                    >
                        <span v-html="link.label"></span>
                    </Link>
                    <span
                        v-else
                        class="pagination-link pagination-link-disabled"
                        v-html="link.label"
                    />
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    links: {
        type: Array,
        default: () => []
    },
    from: {
        type: Number,
        default: 0
    },
    to: {
        type: Number,
        default: 0
    },
    total: {
        type: Number,
        default: 0
    }
});
</script>

<style scoped>
.pagination-link {
    display: inline-block;
    padding: 8px 12px;
    font-size: 0.875rem;
    border: 1px solid;
    border-radius: 6px;
    transition: all 0.2s ease;
    min-width: 40px;
    text-align: center;
    font-weight: 500;
    text-decoration: none;
}

.pagination-link-active {
    background: var(--btn-primary-bg);
    border-color: var(--btn-primary-bg);
    color: var(--btn-primary-text);
}

.pagination-link-inactive {
    border-color: rgba(255, 255, 255, 0.2);
    color: var(--text-secondary);
    background: transparent;
}

.pagination-link-inactive:hover {
    background: rgba(255, 255, 255, 0.05);
    color: var(--text-primary);
    border-color: rgba(255, 255, 255, 0.3);
}

.pagination-link-disabled {
    border-color: rgba(255, 255, 255, 0.2);
    color: var(--text-secondary);
    background: transparent;
    cursor: not-allowed;
    opacity: 0.5;
}

/* Mobile responsive adjustments */
@media (max-width: 640px) {
    .pagination-link {
        padding: 6px 10px;
        font-size: 0.8125rem;
        min-width: 36px;
    }
}
</style>