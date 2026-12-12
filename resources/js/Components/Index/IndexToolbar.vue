<script setup>
import { useId } from 'vue';
import TextInput from '@/Components/TextInput.vue';

// The bar above a list: optional status filter, search, the page's own
// filters, and how many rows show. The count is announced as it changes.
defineProps({
    searchPlaceholder: { type: String, default: 'Search…' },
    // Accessible name of the search box.
    searchLabel: { type: String, default: 'Search' },
    // Rows showing and rows in all; leave either out to hide the count.
    shown: { type: Number, default: null },
    total: { type: Number, default: null },
    // What the rows are, plural: "sites".
    noun: { type: String, default: 'items' },
});

const search = defineModel('search', { type: String, default: '' });

const searchId = useId();
</script>

<template>
    <div class="index-toolbar">
        <div v-if="$slots.status" class="index-toolbar__status">
            <slot name="status" />
        </div>
        <div class="index-toolbar__row">
            <div class="index-toolbar__search">
                <label :for="searchId" class="sr-only">{{ searchLabel }}</label>
                <TextInput :id="searchId" v-model="search" type="search" :placeholder="searchPlaceholder" class="w-full" />
            </div>
            <div v-if="$slots.filters" class="index-toolbar__filters">
                <slot name="filters" />
            </div>
            <p v-if="shown !== null && total !== null" class="index-toolbar__count" role="status">
                {{ shown }} of {{ total }} {{ noun }}
            </p>
        </div>
    </div>
</template>

<style scoped>
.index-toolbar {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    margin-bottom: 1.5rem;
    padding: 1rem;
    border-radius: 0.5rem;
    border: 1px solid var(--border-primary);
    background: var(--bg-card);
}

.index-toolbar__row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem 1rem;
}

.index-toolbar__search {
    flex: 1 1 18rem;
    min-width: 0;
}

.index-toolbar__filters {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}

.index-toolbar__count {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.875rem;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
</style>
