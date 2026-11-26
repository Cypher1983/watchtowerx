<script>
// Module scope, shared by every InfoTip: only one explanation is open at a time.
let closeOpenTip = null;
</script>

<script setup>
import { onBeforeUnmount, ref, useId } from 'vue';

// A "toggletip": an ⓘ button that shows its explanation on click, Enter or tap,
// so keyboard and touch users can read it (a title tooltip only shows on mouse
// hover). The panel is teleported to <body> so card scroll containers can't
// clip it, and the text is also put in a live region for screen readers.

const props = defineProps({
    text: { type: String, required: true },
    // The button's name, e.g. "About uptime".
    label: { type: String, default: 'More information' },
});

const PANEL_WIDTH = 288;
const GAP = 6;
const EDGE = 8;

const open = ref(false);
const button = ref(null);
const panel = ref(null);
const position = ref({});
const panelId = `${useId()}-tip`;

const place = () => {
    const rect = button.value.getBoundingClientRect();
    const left = Math.min(Math.max(EDGE, rect.right - PANEL_WIDTH), window.innerWidth - PANEL_WIDTH - EDGE);
    position.value = { top: `${rect.bottom + GAP}px`, left: `${left}px`, width: `${PANEL_WIDTH}px` };
};

const onPointerDown = (event) => {
    if (!button.value?.contains(event.target) && !panel.value?.contains(event.target)) hide();
};

const onKeydown = (event) => {
    if (event.key === 'Escape' && open.value) {
        hide();
        button.value?.focus();
    }
};

function hide() {
    open.value = false;
    document.removeEventListener('pointerdown', onPointerDown);
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('scroll', hide, true);
    window.removeEventListener('resize', hide);
    if (closeOpenTip === hide) closeOpenTip = null;
}

const show = () => {
    if (closeOpenTip && closeOpenTip !== hide) closeOpenTip();
    closeOpenTip = hide;
    place();
    open.value = true;
    document.addEventListener('pointerdown', onPointerDown);
    document.addEventListener('keydown', onKeydown);
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
};

const toggle = () => (open.value ? hide() : show());

onBeforeUnmount(hide);
</script>

<template>
    <button
        ref="button"
        type="button"
        class="info-tip"
        :aria-label="label"
        :aria-expanded="open"
        :aria-controls="open ? panelId : undefined"
        @click="toggle"
    >
        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
    </button>

    <!-- Announced when it opens; the visible panel below repeats it for sighted users. -->
    <span class="sr-only" role="status">{{ open ? text : '' }}</span>

    <Teleport to="body">
        <div v-if="open" :id="panelId" ref="panel" class="info-tip-panel" :style="position" aria-hidden="true">
            {{ text }}
        </div>
    </Teleport>
</template>

<style scoped>
.info-tip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 2px;
    border-radius: 9999px;
    background: none;
    border: none;
    color: var(--text-secondary);
    cursor: pointer;
    transition: color 0.15s ease;
}

.info-tip:hover,
.info-tip[aria-expanded='true'] {
    color: var(--text-accent);
}

.info-tip:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 1px;
}

.info-tip-panel {
    position: fixed;
    z-index: var(--z-dropdown-panel);
    padding: 0.625rem 0.75rem;
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    background: var(--bg-solid);
    color: var(--text-primary);
    font-size: 0.8125rem;
    font-weight: 400;
    line-height: 1.45;
    text-align: left;
    text-transform: none;
    letter-spacing: normal;
    box-shadow: 0 10px 24px rgba(0, 0, 0, 0.25);
}
</style>
