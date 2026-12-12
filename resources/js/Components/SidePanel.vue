<script setup>
import { ref, useId } from 'vue';
import { useDialogFocus } from '@/composables/useDialogFocus.js';

// A slide-over from the right for one item's details, over a list that stays
// where it was. Escape, the × or a click beside it closes it, and focus goes
// back to the row that opened it.
const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    // A small line above the title, e.g. the item's kind or parent.
    eyebrow: { type: String, default: '' },
    closeLabel: { type: String, default: 'Close' },
    // Room for long text such as a ticket thread.
    wide: { type: Boolean, default: false },
});

const emit = defineEmits(['close']);

const panel = ref(null);
const titleId = useId();

const close = () => emit('close');

useDialogFocus(panel, () => props.open, close);
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="side-panel-backdrop" @click.self="close">
            <aside ref="panel" class="side-panel" :class="{ 'side-panel--wide': wide }" role="dialog" aria-modal="true" :aria-labelledby="titleId">
                <header class="side-panel__head">
                    <div class="min-w-0">
                        <p v-if="eyebrow" class="side-panel__eyebrow">{{ eyebrow }}</p>
                        <h2 :id="titleId" class="side-panel__title">{{ title }}</h2>
                        <div v-if="$slots.badges" class="side-panel__badges">
                            <slot name="badges" />
                        </div>
                    </div>
                    <button type="button" class="side-panel__close" :aria-label="closeLabel" @click="close">×</button>
                </header>

                <div class="side-panel__body">
                    <slot />
                </div>

                <footer v-if="$slots.footer" class="side-panel__foot">
                    <slot name="footer" />
                </footer>
            </aside>
        </div>
    </Teleport>
</template>

<style scoped>
.side-panel-backdrop {
    position: fixed;
    inset: 0;
    z-index: 60;
    display: flex;
    justify-content: flex-end;
    background: rgb(0 0 0 / 0.45);
}

.side-panel {
    display: flex;
    flex-direction: column;
    width: min(100%, 30rem);
    height: 100%;
    background: var(--bg-card);
    border-left: 1px solid var(--border-primary);
    box-shadow: -12px 0 32px rgb(0 0 0 / 0.3);
}

.side-panel--wide {
    width: min(100%, 36rem);
}

.side-panel__head,
.side-panel__foot {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    padding: 1.25rem;
}

.side-panel__head {
    border-bottom: 1px solid var(--border-primary);
}

.side-panel__foot {
    flex-wrap: wrap;
    justify-content: flex-end;
    margin-top: auto;
    border-top: 1px solid var(--border-primary);
}

.side-panel__eyebrow {
    margin: 0;
    color: var(--text-muted);
    font-size: 0.8125rem;
}

.side-panel__title {
    margin: 0.125rem 0 0.375rem;
    color: var(--text-primary);
    font-size: 1.0625rem;
    font-weight: 600;
    overflow-wrap: anywhere;
}

.side-panel__badges {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.25rem;
}

.side-panel__close {
    align-self: flex-start;
    padding: 0 0.5rem;
    background: none;
    border: 0;
    color: var(--text-muted);
    font-size: 1.5rem;
    line-height: 1;
    cursor: pointer;
}

.side-panel__close:hover {
    color: var(--text-primary);
}

.side-panel__close:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.side-panel__body {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: 1.25rem;
    overflow-y: auto;
}
</style>

<style>
/* For what pages put inside the panel: section headings and a term list. */
.side-panel-section {
    margin: 0 0 0.5rem;
    color: var(--text-muted);
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.side-panel-facts {
    display: grid;
    grid-template-columns: max-content minmax(0, 1fr);
    gap: 0.5rem 1rem;
    margin: 0;
    font-size: 0.875rem;
}

.side-panel-facts dt {
    color: var(--text-muted);
}

.side-panel-facts dd {
    margin: 0;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}
</style>
