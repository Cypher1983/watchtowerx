<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
    align: {
        type: String,
        default: 'right',
    },
    width: {
        type: String,
        default: '48',
    },
    contentClasses: {
        type: String,
        default: 'py-1 bg-theme-secondary border border-theme-primary',
    },
});

// The panel is teleported to the end of <body>, so without help Tab from the
// trigger walks the whole page before reaching it. Focus moves into the panel
// when it opens and back to the trigger when it closes from the keyboard.
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
const focusableItems = () => (dropdown.value ? [...dropdown.value.querySelectorAll(FOCUSABLE)] : []);
const triggerControl = () => trigger.value?.querySelector('button, a[href], [tabindex]:not([tabindex="-1"])');

// Tabbing past either end of the panel closes it and returns to the trigger,
// rather than wandering off to the top of the page with the menu left open.
const leaveWithTab = (e) => {
    if (e.key !== 'Tab') return;
    const items = focusableItems();
    const atEnd = e.shiftKey ? document.activeElement === items[0] : document.activeElement === items[items.length - 1];
    if (items.length === 0 || atEnd) {
        e.preventDefault();
        open.value = false;
        triggerControl()?.focus();
    }
};

const closeOnEscape = (e) => {
    if (open.value && e.key === 'Escape') {
        open.value = false;
        triggerControl()?.focus();
    }
};

onMounted(() => document.addEventListener('keydown', closeOnEscape));
onUnmounted(() => document.removeEventListener('keydown', closeOnEscape));

const widthClass = computed(() => {
    return {
        48: 'w-48',
        56: 'w-56',
        64: 'w-64',
    }[props.width.toString()];
});

const alignmentClasses = computed(() => {
    if (props.align === 'left') {
        return 'ltr:origin-top-left rtl:origin-top-right inset-s-0';
    } else if (props.align === 'right') {
        return 'ltr:origin-top-right rtl:origin-top-left inset-e-0';
    } else {
        return 'origin-top';
    }
});

const open = ref(false);
const trigger = ref(null);
const dropdown = ref(null);
const dropdownPosition = ref({});

const close = () => {
    open.value = false;
};

const updateDropdownPosition = () => {
    if (!open.value || !trigger.value) return;

    const viewportPadding = 8;
    const gap = 8;
    const rect = trigger.value.getBoundingClientRect();

    const panelWidth = dropdown.value?.offsetWidth || rect.width || 256;
    const panelHeight = dropdown.value?.offsetHeight || 320;

    const spaceBelow = window.innerHeight - rect.bottom - gap - viewportPadding;
    const spaceAbove = rect.top - gap - viewportPadding;
    const shouldOpenBelow = spaceBelow >= Math.min(panelHeight, 240) || spaceBelow >= spaceAbove;

    let top;
    let maxHeight;

    if (shouldOpenBelow) {
        top = rect.bottom + gap;
        maxHeight = Math.max(120, spaceBelow);
    } else {
        maxHeight = Math.max(120, spaceAbove);
        top = Math.max(
            viewportPadding,
            rect.top - gap - Math.min(panelHeight, maxHeight)
        );
    }

    let left;
    if (props.align === 'left') {
        left = rect.left;
    } else if (props.align === 'right') {
        left = rect.right - panelWidth;
    } else {
        left = rect.left + rect.width / 2 - panelWidth / 2;
    }

    const clampedLeft = Math.min(
        Math.max(viewportPadding, left),
        window.innerWidth - panelWidth - viewportPadding
    );

    dropdownPosition.value = {
        top: `${Math.max(viewportPadding, top)}px`,
        left: `${clampedLeft}px`,
        maxHeight: `${maxHeight}px`,
    };
};

const recalculatePosition = () => {
    updateDropdownPosition();
};

const openDropdown = async () => {
    open.value = true;
    await nextTick();
    updateDropdownPosition();
    focusableItems()[0]?.focus({ preventScroll: true });
};

const toggleDropdown = async () => {
    if (open.value) {
        close();
        return;
    }
    await openDropdown();
};

// Disclosure pattern: the trigger says whether its panel is open.
const syncExpanded = () => triggerControl()?.setAttribute('aria-expanded', String(open.value));
onMounted(syncExpanded);

watch(open, (isOpen) => {
    syncExpanded();
    if (isOpen) {
        window.addEventListener('resize', recalculatePosition);
        window.addEventListener('scroll', recalculatePosition, true);
        updateDropdownPosition();
        return;
    }

    window.removeEventListener('resize', recalculatePosition);
    window.removeEventListener('scroll', recalculatePosition, true);
});

onUnmounted(() => {
    window.removeEventListener('resize', recalculatePosition);
    window.removeEventListener('scroll', recalculatePosition, true);
});
</script>

<template>
    <div class="relative">
        <div ref="trigger" @click="toggleDropdown">
            <slot name="trigger" />
        </div>

        <!-- Portal to body -->
        <Teleport to="body" v-if="open">
            <!-- Full Screen Dropdown Overlay -->
            <div
                class="fixed inset-0 z-9998"
                @click="open = false"
            ></div>

            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition ease-in duration-75"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-95"
            >
                <div
                    ref="dropdown"
                    class="fixed z-9999 rounded-md shadow-lg"
                    :class="widthClass"
                    :style="dropdownPosition"
                    @click.stop
                    @keydown="leaveWithTab"
                >
                    <div
                        class="rounded-md shadow-2xl backdrop-blur-md overflow-hidden"
                        :class="contentClasses"
                    >
                        <slot name="content" :close="close" :open="open" />
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
