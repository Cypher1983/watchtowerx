<script setup>
import { computed } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';

// A host's pending OS updates and reboot (BeaconX 9.3+), from ServerSpecService:
// on the server page, and on a site's page for its server or, with none, itself.
const props = defineProps({
    // { reboot_required, pending, security, checked_at, reported_at, system } or null
    updates: { type: Object, default: null },
    // Says whose host the figures are, under the title (e.g. "Server web-01").
    about: { type: String, default: null },
});

const STALE_DAYS = 7;

const { formatRelative } = useDateTime();

const stale = computed(() => Boolean(props.updates?.checked_at)
    && Date.now() - new Date(props.updates.checked_at).getTime() > STALE_DAYS * 86400000);
</script>

<template>
    <div class="bg-dark-card rounded-lg border border-(--border-primary) p-5">
        <h3 class="text-xs font-medium text-muted uppercase tracking-wider mb-1">OS updates</h3>
        <p v-if="about" class="text-xs text-muted mb-1">{{ about }}</p>
        <template v-if="updates">
            <p class="text-xs mb-3" :class="stale ? 'text-amber-400' : 'text-muted'">
                <template v-if="updates.checked_at">Counted {{ formatRelative(updates.checked_at) }}</template>
                <template v-else>Reported {{ formatRelative(updates.reported_at) }}</template>
                by {{ updates.system }}'s agent<template v-if="stale"> · may be out of date</template>
            </p>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">Pending</dt>
                    <dd :class="updates.pending ? 'text-amber-400' : 'text-light'">{{ updates.pending ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">Security</dt>
                    <dd :class="updates.security ? 'text-red-400' : 'text-light'">{{ updates.security ?? '—' }}</dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-muted">Reboot</dt>
                    <dd :class="updates.reboot_required ? 'text-amber-400' : 'text-light'">
                        {{ updates.reboot_required === null ? '—' : (updates.reboot_required ? 'Required' : 'Not needed') }}
                    </dd>
                </div>
            </dl>
            <p v-if="updates.pending === null" class="text-xs text-muted mt-3">
                Counts come from Ubuntu's update-notifier; on dnf systems set WATCHTOWER_CHECK_OS_UPDATES=true in the app's .env.
            </p>
        </template>
        <p v-else class="text-sm text-muted mt-2">Not reported yet. BeaconX 9.3+ reports pending updates and reboots.</p>
    </div>
</template>
