<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';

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
        default: 'py-1 bg-dark-card border border-white/10',
    },
});

const closeOnEscape = (e) => {
    if (open.value && e.key === 'Escape') {
        open.value = false;
    }
};

onMounted(() => document.addEventListener('keydown', closeOnEscape));
onUnmounted(() => document.removeEventListener('keydown', closeOnEscape));

const widthClass = computed(() => {
    return {
        48: 'w-48',
    }[props.width.toString()];
});

const alignmentClasses = computed(() => {
    if (props.align === 'left') {
        return 'ltr:origin-top-left rtl:origin-top-right start-0';
    } else if (props.align === 'right') {
        return 'ltr:origin-top-right rtl:origin-top-left end-0';
    } else {
        return 'origin-top';
    }
});

const open = ref(false);
const trigger = ref(null);

const dropdownPosition = computed(() => {
    if (!trigger.value) return {};
    
    const rect = trigger.value.getBoundingClientRect();
    const style = {
        top: `${rect.bottom + 8}px`,
    };
    
    if (props.align === 'right') {
        style.right = `${window.innerWidth - rect.right}px`;
    } else {
        style.left = `${rect.left}px`;
    }
    
    return style;
});
</script>

<template>
    <div class="relative">
        <div ref="trigger" @click="open = !open">
            <slot name="trigger" />
        </div>

        <!-- Portal to body -->
        <Teleport to="body" v-if="open">
            <!-- Full Screen Dropdown Overlay -->
            <div
                class="fixed inset-0 z-[9998]"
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
                    class="fixed z-[9999] rounded-md shadow-lg"
                    :class="widthClass"
                    :style="dropdownPosition"
                    @click="open = false"
                >
                    <div
                        class="rounded-md ring-1 ring-white/10 shadow-2xl"
                        :class="contentClasses"
                        style="background: rgba(11, 18, 32, 0.98); backdrop-filter: blur(20px); border: 1px solid rgba(255, 255, 255, 0.15);"
                    >
                        <slot name="content" />
                    </div>
                </div>
            </Transition>
        </Teleport>
    </div>
</template>
