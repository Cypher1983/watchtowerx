<script setup>
import { computed, watch } from 'vue';
import AppTabs from '@/Components/AppTabs.vue';

// Tabs for a long form: AppTabs with every panel mounted (so all fields
// still submit and dirty tracking sees them) and each tab counting the
// errors on its own fields. Each panel is a named slot matching its tab
// key: <template #site>…</template>.
const props = defineProps({
    // [{ key: 'site', label: 'The site', fields: ['name', 'url'] }]
    tabs: { type: Array, required: true },
    label: { type: String, required: true },
    // The form's errors (form.errors); a tab counts those on its own fields
    // (or nested keys such as "thresholds.cpu"), so no error hides unseen.
    errors: { type: Object, default: () => ({}) },
    // Keep the open tab in the URL hash (#checks).
    syncHash: { type: Boolean, default: false },
});

const active = defineModel({ type: String, required: true });

const errorCount = (tab) =>
    Object.keys(props.errors).filter((key) =>
        (tab.fields ?? []).some((field) => key === field || key.startsWith(`${field}.`)),
    ).length;

const tabsWithCounts = computed(() =>
    props.tabs.map((tab) => {
        const count = errorCount(tab);

        return { ...tab, count, countTone: 'error', countLabel: count === 1 ? 'error' : 'errors' };
    }),
);

// A failed save hands back a new errors object: if the open tab is clean,
// show the first tab that has an error instead of leaving it out of sight.
watch(
    () => props.errors,
    () => {
        const current = props.tabs.find((tab) => tab.key === active.value);
        if (current && errorCount(current) > 0) {
            return;
        }

        const firstWithErrors = props.tabs.find((tab) => errorCount(tab) > 0);
        if (firstWithErrors) {
            active.value = firstWithErrors.key;
        }
    },
);
</script>

<template>
    <AppTabs v-model="active" :tabs="tabsWithCounts" :label="label" :sync-hash="syncHash">
        <template v-for="tab in tabs" :key="tab.key" #[tab.key]>
            <slot :name="tab.key" />
        </template>
    </AppTabs>
</template>
