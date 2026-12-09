<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// The release this build came from (app_build(), shared by HandleInertiaRequests).
const build = computed(() => usePage().props.appBuild ?? { version: 'dev', commit: null, built_at: null });

const detail = computed(() => {
    const builtAt = build.value.built_at ? `built ${new Date(build.value.built_at).toLocaleString()}` : '';

    return [build.value.commit ? `Commit ${build.value.commit}` : '', builtAt].filter(Boolean).join(', ');
});
</script>

<template>
    <span class="app-version" :title="detail">WatchTowerX {{ build.version }}</span>
</template>

<style scoped>
.app-version {
    color: var(--text-secondary);
    font-size: 0.75rem;
    letter-spacing: 0.02em;
    font-variant-numeric: tabular-nums;
}
</style>
