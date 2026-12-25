<script setup>
import { computed } from 'vue';
import { gradeTone } from '@/utils/securityGrade.js';

const props = defineProps({
    grade: { type: String, required: true },
    // { grades: [{ grade, rule }], next_step, includes_related } (SecurityPanelService)
    legend: { type: Object, required: true },
    // Whose page this is: 'site' or 'server'.
    context: { type: String, required: true },
});

const relatedNote = computed(() => {
    if (!props.legend.includes_related) return null;

    return props.context === 'server' ? "Includes findings on this server's sites." : "Includes its server's findings.";
});
</script>

<template>
    <aside class="grade-legend" aria-labelledby="grade-legend-title">
        <h3 id="grade-legend-title" class="legend-title">How the grade works</h3>
        <ul class="legend-list">
            <li
                v-for="row in legend.grades"
                :key="row.grade"
                class="legend-row"
                :class="{ 'legend-row--current': row.grade === grade }"
                :aria-current="row.grade === grade ? 'true' : undefined"
            >
                <span class="legend-grade" :class="`tone--${gradeTone(row.grade)}`">{{ row.grade }}</span>
                <span class="legend-rule">{{ row.rule }}</span>
                <span v-if="row.grade === grade" class="legend-current">Current</span>
            </li>
        </ul>
        <div v-if="legend.next_step || relatedNote" class="legend-notes">
            <p v-if="legend.next_step" class="legend-next">{{ legend.next_step }}</p>
            <p v-if="relatedNote">{{ relatedNote }}</p>
        </div>
    </aside>
</template>

<style scoped>
.grade-legend {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
}

.legend-title {
    margin: 0 0 10px;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
}

.legend-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.legend-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 5px 8px;
    border: 1px solid transparent;
    border-radius: var(--radius-xs);
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.legend-row--current {
    border-color: var(--border-primary);
    color: var(--text-primary);
    font-weight: 600;
}

.legend-grade {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    flex-shrink: 0;
    font-size: 12px;
    font-weight: 800;
    border-radius: var(--radius-xs);
    border: 1px solid transparent;
}

.legend-rule {
    flex: 1;
    min-width: 0;
}

.legend-current {
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--text-secondary);
}

.legend-notes {
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid var(--border-secondary);
    display: flex;
    flex-direction: column;
    gap: 4px;
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.legend-notes p {
    margin: 0;
}

.legend-notes .legend-next {
    font-size: var(--text-sm);
    color: var(--text-primary);
}

.tone--error   { color: var(--status-error);   background: color-mix(in srgb, var(--status-error) 12%, transparent);   border-color: color-mix(in srgb, var(--status-error) 25%, transparent); }
.tone--warning { color: var(--status-warning); background: color-mix(in srgb, var(--status-warning) 12%, transparent); border-color: color-mix(in srgb, var(--status-warning) 25%, transparent); }
.tone--success { color: var(--status-success); background: color-mix(in srgb, var(--status-success) 12%, transparent); border-color: color-mix(in srgb, var(--status-success) 25%, transparent); }
.tone--muted   { color: var(--text-secondary); background: color-mix(in srgb, var(--text-secondary) 12%, transparent); border-color: color-mix(in srgb, var(--text-secondary) 25%, transparent); }
</style>
