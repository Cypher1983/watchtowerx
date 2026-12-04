<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const props = defineProps({
    overview: { type: Object, required: true },
});

const can = computed(() => usePage().props.auth.user.can ?? {});
const { formatRelative, formatTime } = useDateTime();

const sync = computed(() => props.overview.sync ?? {});
const firstSyncRunning = computed(() => props.overview.enabled && !sync.value.last_success_at);
const unreachable = computed(() => !sync.value.rate_limited_until && sync.value.consecutive_failures > 0);
</script>

<template>
    <Head title="Repos" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Repositories</h1>
                    <p class="text-sm text-muted mt-1">
                        <template v-if="overview.organisation">GitHub organisation {{ overview.organisation }}</template>
                        <template v-else>Builds, deploys, pull requests and security alerts from GitHub</template>
                    </p>
                </div>
                <div v-if="overview.connected" class="repos-status">
                    <span v-if="sync.last_success_at" :class="{ 'text-warn': unreachable || sync.rate_limited_until }">
                        Last synced {{ formatTime(sync.last_success_at) }}
                        <template v-if="unreachable || sync.rate_limited_until">· {{ formatRelative(sync.last_success_at) }}</template>
                    </span>
                    <span class="repos-status__state">
                        <span class="repos-dot" :class="overview.enabled ? 'repos-dot--ok' : 'repos-dot--off'" />
                        {{ overview.enabled ? 'GitHub connected' : 'Sync off' }}
                    </span>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-4">
                <div v-if="!overview.connected" class="repos-card repos-empty">
                    <p class="repos-empty__title">Connect GitHub to see your repositories</p>
                    <p>An organisation owner installs a read-only GitHub App, then you add its details in Settings.</p>
                    <Link v-if="can.updateSystemSettings" :href="route('settings.index', { tab: 'general' })" class="repos-button repos-button--primary">Open GitHub settings</Link>
                </div>

                <template v-else>
                    <div v-if="!overview.enabled" class="repos-banner" role="status">
                        GitHub sync is off, so nothing new is read.
                        <template v-if="can.updateSystemSettings">Turn on "Sync GitHub data" in <Link :href="route('settings.index', { tab: 'general' })" class="underline">Settings → General</Link>.</template>
                    </div>

                    <div v-if="sync.rate_limited_until" class="repos-banner" role="status">
                        GitHub's hourly request limit was reached. Sync resumes at {{ formatTime(sync.rate_limited_until) }}.
                        <template v-if="sync.last_success_at">Data shown is from {{ formatTime(sync.last_success_at) }}.</template>
                    </div>
                    <div v-else-if="unreachable" class="repos-banner" role="status">
                        GitHub didn't respond to the last {{ sync.consecutive_failures === 1 ? 'sync' : `${sync.consecutive_failures} syncs` }}.
                        <template v-if="sync.last_success_at">Showing data from {{ formatTime(sync.last_success_at) }}.</template>
                        Outages and the Ops Board are not affected. WatchTowerX keeps retrying.
                        <span v-if="sync.error" class="repos-banner__detail">{{ sync.error }}</span>
                    </div>

                    <div v-if="firstSyncRunning" class="repos-card space-y-3">
                        <p class="repos-empty__title">Reading {{ overview.organisation || 'the organisation' }} for the first time</p>
                        <template v-if="sync.progress">
                            <div
                                class="repos-progress"
                                role="progressbar"
                                :aria-valuenow="sync.progress.done"
                                aria-valuemin="0"
                                :aria-valuemax="sync.progress.total"
                                aria-label="Repositories synced"
                            >
                                <div class="repos-progress__bar" :style="{ width: `${(sync.progress.done / Math.max(sync.progress.total, 1)) * 100}%` }" />
                            </div>
                            <p class="text-sm text-muted">{{ sync.progress.done }} of {{ sync.progress.total }} repositories synced. Pull requests and alerts follow the repo list.</p>
                        </template>
                        <p v-else class="text-sm text-muted">The first sync starts with the next scheduled run of github:sync.</p>
                    </div>
                </template>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.repos-card {
    padding: 1.25rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.repos-empty {
    display: grid;
    justify-items: center;
    gap: 0.5rem;
    padding: 2rem 1rem;
    color: var(--text-muted);
    text-align: center;
}

.repos-empty__title {
    color: var(--text-primary);
    font-size: 0.9375rem;
    font-weight: 600;
}

.repos-status {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
    color: var(--text-muted);
    font-size: 0.8125rem;
}

.repos-status__state {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
}

.repos-dot {
    width: 0.5625rem;
    height: 0.5625rem;
    border-radius: 999px;
    flex: none;
}

.repos-dot--ok { background: var(--status-success); }
.repos-dot--off { background: var(--text-muted); }

.repos-banner {
    padding: 0.75rem 1rem;
    border-radius: 10px;
    border: 1px solid color-mix(in srgb, var(--status-warning) 55%, transparent);
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--text-primary);
    font-size: 0.875rem;
}

.repos-banner__detail {
    display: block;
    margin-top: 0.25rem;
    color: var(--text-muted);
    font-size: 0.75rem;
}

.repos-button {
    display: inline-flex;
    align-items: center;
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background: var(--surface-subtle);
    color: var(--text-primary);
    font-size: 0.8125rem;
    font-weight: 600;
}

.repos-button--primary {
    border-color: transparent;
    background: var(--btn-primary-bg, #047857);
    color: var(--btn-primary-text, #ecfdf5);
}

.repos-progress {
    height: 0.5rem;
    border-radius: 999px;
    background: var(--surface-subtle);
    overflow: hidden;
}

.repos-progress__bar {
    height: 100%;
    background: var(--status-success);
}

.text-warn { color: var(--status-warning); }
</style>
