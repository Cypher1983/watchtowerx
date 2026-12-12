<script setup>
// Explains a system's overall status: which signal(s) hold it Down, and whether
// its BeaconX agent has not reported yet.
defineProps({
    downSources: { type: Array, default: () => [] },
    beaconPending: { type: Boolean, default: false },
});

const labels = {
    http: { text: 'HTTP', title: 'HTTP checks are failing' },
    beacon: { text: 'Beacon', title: 'BeaconX agent is silent' },
};
</script>

<template>
    <span v-if="downSources.length || beaconPending" class="inline-flex flex-wrap items-center gap-1">
        <span
            v-for="source in downSources"
            :key="source"
            :title="labels[source]?.title ?? source"
            class="inline-flex px-1.5 py-0.5 text-(length:--text-2xs) font-semibold uppercase tracking-wide rounded-sm border bg-[rgba(255,123,123,0.15)] text-(--status-error) border-[rgba(255,123,123,0.3)]"
        >
            {{ labels[source]?.text ?? source }}
        </span>
        <span
            v-if="beaconPending"
            title="Beacon monitoring is on, but the agent has not reported yet"
            class="inline-flex px-1.5 py-0.5 text-(length:--text-2xs) font-semibold uppercase tracking-wide rounded-sm border bg-[rgba(255,193,7,0.15)] text-(--status-warning) border-[rgba(255,193,7,0.3)]"
        >
            Agent pending
        </span>
    </span>
</template>
