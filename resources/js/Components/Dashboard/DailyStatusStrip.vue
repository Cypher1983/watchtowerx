<script setup>
import { computed } from 'vue';

// One cell per day: up all day, partial outage, down an hour or more, or no data.
const props = defineProps({
    // [{ date: 'Y-m-d', state: 'up'|'partial'|'down'|'none', uptime: number|null }]
    // null while the page is still loading the strips.
    days: { type: Array, default: null },
});

const STATE_LABELS = { up: 'up', partial: 'partial', down: 'down', none: 'no data' };

const dateLabel = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' });

const cells = computed(() => (props.days ?? []).map((day) => ({
    ...day,
    title: day.uptime === null
        ? `${dateLabel(day.date)}: no data`
        : `${dateLabel(day.date)}: ${day.uptime}% up`,
})));

// One sentence for screen readers instead of a cell-by-cell reading.
const summary = computed(() => {
    const counts = { up: 0, partial: 0, down: 0, none: 0 };
    cells.value.forEach((cell) => { counts[cell.state] = (counts[cell.state] ?? 0) + 1; });
    const parts = Object.entries(counts)
        .filter(([, count]) => count > 0)
        .map(([state, count]) => `${count} ${STATE_LABELS[state]}`);

    return `Last ${cells.value.length} days: ${parts.join(', ')}`;
});
</script>

<template>
    <span v-if="days === null" class="status-strip status-strip--loading" aria-label="Daily status loading" role="img" />
    <span v-else role="img" :aria-label="summary" class="status-strip">
        <span
            v-for="cell in cells"
            :key="cell.date"
            class="status-strip__day"
            :class="`status-strip__day--${cell.state}`"
            :title="cell.title"
        />
    </span>
</template>

<style scoped>
.status-strip {
    display: flex;
    gap: 2px;
    height: 1.25rem;
    min-width: 9rem;
}

.status-strip--loading {
    border-radius: 3px;
    background: var(--surface-strong);
}

.status-strip__day {
    flex: 1;
    min-width: 2px;
    border-radius: 2px;
}

.status-strip__day--up {
    background: var(--status-success);
}

.status-strip__day--partial {
    background: var(--status-warning);
}

/* Stripes as well as colour, so down days stand apart from up days for
   everyone, in every theme. */
.status-strip__day--down {
    background: repeating-linear-gradient(
        135deg,
        var(--status-error) 0 3px,
        color-mix(in srgb, var(--status-error) 55%, #000) 3px 5px
    );
}

.status-strip__day--none {
    background: var(--surface-strong);
}
</style>
