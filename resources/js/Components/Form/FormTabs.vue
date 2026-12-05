<script setup>
import { nextTick, onMounted, onUnmounted, ref, useId, watch } from 'vue';
import { router } from '@inertiajs/vue3';

// Tabs for a long form. Every panel stays mounted (v-show), so all fields
// still submit and dirty tracking sees them; each panel is a named slot
// matching its tab key: <template #site>…</template>.
const props = defineProps({
    // [{ key: 'site', label: 'The site', fields: ['name', 'url'] }]
    tabs: { type: Array, required: true },
    label: { type: String, required: true },
    // The form's errors (form.errors); a tab counts those on its own fields
    // (or nested keys such as "thresholds.cpu"), so no error hides unseen.
    errors: { type: Object, default: () => ({}) },
    // Keep the open tab in the URL hash (#checks), so a reload or a shared
    // link opens the same tab.
    syncHash: { type: Boolean, default: false },
});

const errorCount = (tab) =>
    Object.keys(props.errors).filter((key) =>
        (tab.fields ?? []).some((field) => key === field || key.startsWith(`${field}.`)),
    ).length;

const active = defineModel({ type: String, required: true });

if (props.syncHash && typeof window !== 'undefined') {
    const fromHash = window.location.hash.slice(1);
    if (props.tabs.some((tab) => tab.key === fromHash)) {
        active.value = fromHash;
    }

    // replaceState with the current state: Inertia keeps its page in it, and
    // switching tabs should not add a Back-button step.
    const writeHash = (key) => window.history.replaceState(window.history.state, '', `#${key}`);
    watch(active, writeHash);

    // A failed save replaces the page in place (no "navigate" event) and its
    // URL drops the hash: put it back once the request finishes, but only
    // while still on this form's page, not after leaving it.
    const formPath = window.location.pathname;
    let stopListening = () => {};
    onMounted(() => {
        stopListening = router.on('finish', () => {
            if (window.location.pathname === formPath && window.location.hash !== `#${active.value}`) {
                writeHash(active.value);
            }
        });
    });
    onUnmounted(() => stopListening());
}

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

const uid = useId();
const tabRefs = ref([]);

const tabId = (key) => `${uid}-tab-${key}`;
const panelId = (key) => `${uid}-panel-${key}`;

// WAI-ARIA tabs pattern: arrows move and select, Home/End jump to the ends.
const onKeydown = (event, index) => {
    const last = props.tabs.length - 1;
    const next = {
        ArrowRight: index === last ? 0 : index + 1,
        ArrowLeft: index === 0 ? last : index - 1,
        Home: 0,
        End: last,
    }[event.key];

    if (next === undefined) {
        return;
    }

    event.preventDefault();
    active.value = props.tabs[next].key;
    nextTick(() => tabRefs.value[next]?.focus());
};
</script>

<template>
    <div>
        <div role="tablist" :aria-label="label" class="form-tabs">
            <button
                v-for="(tab, index) in tabs"
                :id="tabId(tab.key)"
                :key="tab.key"
                ref="tabRefs"
                type="button"
                role="tab"
                :aria-selected="active === tab.key"
                :aria-controls="panelId(tab.key)"
                :tabindex="active === tab.key ? 0 : -1"
                class="form-tab"
                :class="{ 'form-tab--current': active === tab.key }"
                @click="active = tab.key"
                @keydown="onKeydown($event, index)"
            >
                {{ tab.label }}
                <span v-if="errorCount(tab)" class="form-tab__errors">
                    {{ errorCount(tab) }}
                    <span class="sr-only">{{ errorCount(tab) === 1 ? 'error' : 'errors' }}</span>
                </span>
            </button>
        </div>

        <div
            v-for="tab in tabs"
            v-show="active === tab.key"
            :id="panelId(tab.key)"
            :key="tab.key"
            role="tabpanel"
            :aria-labelledby="tabId(tab.key)"
            class="form-tabs__panel"
        >
            <slot :name="tab.key" />
        </div>
    </div>
</template>

<style scoped>
.form-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
    border-bottom: 1px solid var(--border-primary);
}

.form-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.5rem;
    padding: 0 0.875rem;
    margin-bottom: -1px;
    border-bottom: 2px solid transparent;
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
}

.form-tab:hover {
    color: var(--text-primary);
}

.form-tab:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
}

.form-tab--current {
    border-bottom-color: var(--text-accent);
    color: var(--text-primary);
    font-weight: 600;
}

.form-tab__errors {
    display: inline-grid;
    place-items: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 0.375rem;
    border-radius: 999px;
    background: color-mix(in srgb, var(--status-error) 20%, transparent);
    color: var(--status-error);
    font-size: 0.75rem;
    font-weight: 700;
}

.form-tabs__panel {
    padding-top: 1.5rem;
}
</style>
