<script setup>
import { nextTick, onMounted, onUnmounted, ref, useId, watch } from 'vue';
import { router } from '@inertiajs/vue3';

// Accessible tabs (WAI-ARIA tabs pattern). Each panel is a named slot
// matching its tab key: <template #checks>…</template>.
const props = defineProps({
    // [{ key: 'checks', label: 'Checks', count: 3, countTone: 'error', countLabel: 'failing' }]
    // count is optional; countTone is a badge tone (neutral by default).
    tabs: { type: Array, required: true },
    label: { type: String, required: true },
    // Keep the open tab in the URL hash (#checks), so a reload or a shared
    // link opens the same tab.
    syncHash: { type: Boolean, default: false },
    // false: every panel stays mounted (v-show), so a form's fields all
    // submit. true: only the open panel renders, for heavy detail pages.
    lazy: { type: Boolean, default: false },
});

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

    // A request that replaces the page in place (a failed save, a partial
    // reload) drops the hash from the URL: put it back once it finishes, but
    // only while still on this page, not after leaving it.
    const pagePath = window.location.pathname;
    let stopListening = () => {};
    onMounted(() => {
        stopListening = router.on('finish', () => {
            if (window.location.pathname === pagePath && window.location.hash !== `#${active.value}`) {
                writeHash(active.value);
            }
        });
    });
    onUnmounted(() => stopListening());
}

const hasCount = (tab) => typeof tab.count === 'number' && tab.count > 0;

const uid = useId();
const tabRefs = ref([]);

const tabId = (key) => `${uid}-tab-${key}`;
const panelId = (key) => `${uid}-panel-${key}`;

// Arrows move and select, Home/End jump to the ends.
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
        <div role="tablist" :aria-label="label" class="app-tabs">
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
                class="app-tab"
                :class="{ 'app-tab--current': active === tab.key }"
                @click="active = tab.key"
                @keydown="onKeydown($event, index)"
            >
                {{ tab.label }}
                <span
                    v-if="hasCount(tab)"
                    class="app-tab__count"
                    :class="`app-tab__count--${tab.countTone ?? 'neutral'}`"
                >
                    {{ tab.count }}
                    <span v-if="tab.countLabel" class="sr-only">{{ tab.countLabel }}</span>
                </span>
            </button>
        </div>

        <template v-for="tab in tabs" :key="tab.key">
            <div
                v-if="!lazy || active === tab.key"
                v-show="active === tab.key"
                :id="panelId(tab.key)"
                role="tabpanel"
                :aria-labelledby="tabId(tab.key)"
                tabindex="0"
                class="app-tabs__panel"
            >
                <slot :name="tab.key" />
            </div>
        </template>
    </div>
</template>

<style scoped>
.app-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
    border-bottom: 1px solid var(--border-primary);
}

.app-tab {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.5rem;
    padding: 0 0.875rem;
    margin-bottom: -1px;
    border-bottom: 2px solid transparent;
    color: var(--text-secondary);
    font-size: var(--text-sm);
    font-weight: 500;
}

.app-tab:hover {
    color: var(--text-primary);
}

/* Inside the tab row, so the global ring isn't clipped by the next tab. */
.app-tab:focus-visible {
    outline-offset: -2px !important;
}

.app-tab--current {
    border-bottom-color: var(--text-accent);
    color: var(--text-primary);
    font-weight: 600;
}

.app-tab__count {
    display: inline-grid;
    place-items: center;
    min-width: 1.25rem;
    height: 1.25rem;
    padding: 0 0.375rem;
    border-radius: 999px;
    font-size: var(--text-xs);
    font-weight: 700;
}

.app-tab__count--neutral {
    background: var(--surface-strong);
    color: var(--text-secondary);
}

.app-tab__count--error {
    background: color-mix(in srgb, var(--status-error) 20%, transparent);
    color: var(--status-error);
}

.app-tab__count--warning {
    background: color-mix(in srgb, var(--status-warning) 20%, transparent);
    color: var(--status-warning);
}

.app-tab__count--ok {
    background: color-mix(in srgb, var(--status-success) 20%, transparent);
    color: var(--status-success);
}

.app-tab__count--info {
    background: color-mix(in srgb, var(--status-info) 20%, transparent);
    color: var(--status-info);
}

.app-tabs__panel {
    padding-top: 1.5rem;
}

.app-tabs__panel:focus-visible {
    outline-offset: 4px !important;
}
</style>
