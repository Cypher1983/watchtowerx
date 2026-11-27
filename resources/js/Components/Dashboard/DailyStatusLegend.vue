<template>
    <!-- Key for DailyStatusStrip; keep the swatches in step with its colours. -->
    <ul class="status-legend" aria-label="Daily status key">
        <li><span class="status-legend__swatch status-legend__swatch--up" aria-hidden="true" />Up all day</li>
        <li><span class="status-legend__swatch status-legend__swatch--partial" aria-hidden="true" />Partial outage</li>
        <li><span class="status-legend__swatch status-legend__swatch--down" aria-hidden="true" />Down 1 h or more</li>
        <li><span class="status-legend__swatch status-legend__swatch--none" aria-hidden="true" />No data</li>
    </ul>
</template>

<style scoped>
.status-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 1.25rem;
    margin: 0;
    padding: 0.75rem 0 0;
    list-style: none;
    color: var(--text-secondary);
    font-size: 0.75rem;
}

.status-legend li {
    display: inline-flex;
    align-items: center;
    gap: 0.375rem;
}

.status-legend__swatch {
    width: 0.75rem;
    height: 0.75rem;
    border-radius: 2px;
}

.status-legend__swatch--up {
    background: var(--status-success);
}

.status-legend__swatch--partial {
    background: var(--status-warning);
}

.status-legend__swatch--down {
    background: repeating-linear-gradient(
        135deg,
        var(--status-error) 0 3px,
        color-mix(in srgb, var(--status-error) 55%, #000) 3px 5px
    );
}

.status-legend__swatch--none {
    background: var(--surface-strong);
}
</style>
