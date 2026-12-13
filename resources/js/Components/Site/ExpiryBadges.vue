<script setup>
import { computed } from 'vue';
import { expiryState, expiryToneClass } from '@/utils/expiry.js';
import { useDateTime } from '@/composables/useDateTime.js';

// Small badges on the Sites list for a certificate or domain that expires within
// the warning window (or already has); nothing while both are comfortably far off.
const props = defineProps({
    site: { type: Object, required: true },
});

const { formatDateTime } = useDateTime();

const badges = computed(() => [
    { key: 'ssl', label: 'SSL', date: props.site.ssl_expires_at, what: 'TLS certificate' },
    { key: 'domain', label: 'Domain', date: props.site.domain_expires_at, what: 'Domain registration' },
]
    .map((badge) => ({ ...badge, state: expiryState(badge.date) }))
    .filter((badge) => badge.state && badge.state.tone !== 'ok'));
</script>

<template>
    <div v-if="badges.length" class="flex flex-wrap gap-1">
        <span
            v-for="badge in badges"
            :key="badge.key"
            class="inline-flex items-center gap-1 px-2 py-0.5 text-xs font-medium rounded-full border"
            :class="expiryToneClass[badge.state.tone]"
            :title="`${badge.what} ${badge.state.days < 0 ? 'expired' : 'expires'} ${formatDateTime(badge.date)}`"
        >
            <span class="text-(length:--text-2xs) uppercase tracking-wide opacity-75">{{ badge.label }}</span>{{ badge.state.text }}
        </span>
    </div>
</template>
