<script setup>
// A numbered form section ("1 · The site"). A real fieldset/legend, so screen
// readers announce the group name with each field inside it.
defineProps({
    title: { type: String, required: true },
    step: { type: [Number, String], default: null },
    description: { type: String, default: '' },
});
</script>

<template>
    <fieldset class="form-section">
        <legend class="form-section__legend">
            <span v-if="step !== null" class="form-section__step" aria-hidden="true">{{ step }}</span>
            {{ title }}
        </legend>
        <div class="form-section__body">
            <p v-if="description" class="form-section__desc">{{ description }}</p>
            <slot />
        </div>
    </fieldset>
</template>

<style scoped>
/* No margin here: the page's space-y gap between sections must win (Tailwind
   preflight already zeroes a fieldset's default margin). */
.form-section {
    padding: 1.25rem;
    min-width: 0;
    border: 1px solid var(--border-primary);
    border-radius: 12px;
    background: var(--bg-card);
}

/* Float the legend so it sits inside the box instead of on its border. */
.form-section__legend {
    float: left;
    width: 100%;
    display: flex;
    align-items: center;
    gap: 0.625rem;
    margin: 0 0 1rem;
    padding: 0;
    color: var(--text-primary);
    font-size: 1rem;
    font-weight: 600;
}

.form-section__step {
    display: grid;
    place-items: center;
    width: 1.625rem;
    height: 1.625rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--text-accent) 15%, transparent);
    color: var(--text-accent);
    font-size: 0.8125rem;
    font-weight: 700;
}

.form-section__body {
    clear: both;
}

.form-section__desc {
    margin: 0 0 1rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}
</style>
