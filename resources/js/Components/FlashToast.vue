<script setup>
import { onMounted, onUnmounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const SUCCESS_TIMEOUT_MS = 5000;

// Module scope so it outlives the layout remounting on every visit: a message
// brought back by a partial reload or browser history is not shown twice.
const shownFlashIds = new Set();
let nextToastKey = 0;

const page = usePage();
const toasts = ref([]);

const dismiss = (key) => {
    toasts.value = toasts.value.filter((toast) => toast.key !== key);
};

const addToast = (type, text) => {
    const key = ++nextToastKey;
    toasts.value.push({ key, type, text });

    // Errors stay until dismissed so they can't be missed.
    if (type === 'success') {
        setTimeout(() => dismiss(key), SUCCESS_TIMEOUT_MS);
    }
};

const showFlash = (flash) => {
    if (!flash?.id || shownFlashIds.has(flash.id)) {
        return;
    }
    shownFlashIds.add(flash.id);

    if (flash.success) addToast('success', flash.success);
    if (flash.error) addToast('error', flash.error);
};

// A response with validation errors fires 'error' instead of 'success', and
// withErrors(['error' => ...]) arrives that way.
let stopListening = [];

onMounted(() => {
    showFlash(page.props.flash);
    stopListening = [
        router.on('success', (event) => showFlash(event.detail.page.props.flash)),
        router.on('error', (event) => showFlash(event.detail.page?.props.flash)),
    ];
});

onUnmounted(() => stopListening.forEach((stop) => stop()));
</script>

<template>
    <Teleport to="body">
        <div class="flash-toast-stack" aria-live="polite">
            <TransitionGroup name="flash-toast">
                <div
                    v-for="toast in toasts"
                    :key="toast.key"
                    class="flash-toast"
                    :class="`flash-toast--${toast.type}`"
                    :role="toast.type === 'error' ? 'alert' : 'status'"
                >
                    <svg class="flash-toast__icon" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path
                            v-if="toast.type === 'success'"
                            stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"
                        />
                        <path
                            v-else
                            stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                        />
                    </svg>
                    <p class="flash-toast__text">{{ toast.text }}</p>
                    <button type="button" class="flash-toast__close" aria-label="Dismiss message" @click="dismiss(toast.key)">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </TransitionGroup>
        </div>
    </Teleport>
</template>

<style scoped>
/* Bottom-right, so it never covers the page header's action buttons. */
.flash-toast-stack {
    position: fixed;
    bottom: 1.5rem;
    left: 1rem;
    right: 1rem;
    z-index: var(--z-toast);
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    pointer-events: none;
}

@media (min-width: 640px) {
    .flash-toast-stack {
        left: auto;
        width: 24rem;
    }
}

.flash-toast {
    display: flex;
    align-items: flex-start;
    gap: 0.75rem;
    padding: 0.75rem 1rem;
    border: 1px solid var(--border-primary);
    border-left-width: 4px;
    border-radius: 0.5rem;
    background: var(--bg-secondary);
    color: var(--text-primary);
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.2);
    pointer-events: auto;
}

.flash-toast--success {
    border-left-color: var(--status-success);
}

.flash-toast--error {
    border-left-color: var(--status-error);
}

.flash-toast__icon {
    width: 1.25rem;
    height: 1.25rem;
    flex-shrink: 0;
}

.flash-toast--success .flash-toast__icon {
    color: var(--status-success);
}

.flash-toast--error .flash-toast__icon {
    color: var(--status-error);
}

.flash-toast__text {
    flex: 1;
    margin: 0;
    font-size: 0.875rem;
    line-height: 1.25rem;
}

.flash-toast__close {
    flex-shrink: 0;
    border-radius: 0.25rem;
    color: var(--text-secondary);
}

.flash-toast__close:hover {
    color: var(--text-primary);
}

.flash-toast-enter-active,
.flash-toast-leave-active {
    transition: opacity 200ms ease, transform 200ms ease;
}

.flash-toast-enter-from,
.flash-toast-leave-to {
    opacity: 0;
    transform: translateX(1rem);
}
</style>
