<script setup>
// The look of the app's confirmation dialog. Pages don't render it: they ask
// through useConfirm(), and ConfirmDialog in the layout shows this.
import { computed } from 'vue';
import Modal from '@/Components/Modal.vue';
import DangerButton from '@/Components/DangerButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    title: {
        type: String,
        required: true,
    },
    message: {
        type: String,
        required: true,
    },
    confirmText: {
        type: String,
        default: 'Confirm',
    },
    cancelText: {
        type: String,
        default: 'Cancel',
    },
    type: {
        type: String,
        default: 'danger', // 'danger', 'warning', 'info'
        validator: (value) => ['danger', 'warning', 'info'].includes(value),
    },
    maxWidth: {
        type: String,
        default: 'md',
    },
});

const emit = defineEmits(['confirm', 'cancel', 'close']);

const iconConfig = computed(() => {
    const configs = {
        danger: {
            bgClass: 'bg-red-400/10 border-red-400/20',
            iconClass: 'text-red-400',
            iconPath: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z',
        },
        warning: {
            bgClass: 'bg-yellow-400/10 border-yellow-400/20',
            iconClass: 'text-yellow-400',
            iconPath: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z',
        },
        info: {
            bgClass: 'bg-blue-400/10 border-blue-400/20',
            iconClass: 'text-blue-400',
            iconPath: 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        },
    };
    return configs[props.type];
});

const handleConfirm = () => {
    emit('confirm');
    emit('close');
};

const handleCancel = () => {
    emit('cancel');
    emit('close');
};
</script>

<template>
    <Modal :show="show" :max-width="maxWidth" @close="handleCancel">
        <div class="p-6 w-full">
            <div class="flex items-start gap-4">
                <div class="flex h-12 w-12 items-center justify-center rounded-full" :class="iconConfig.bgClass">
                    <svg class="h-6 w-6" :class="iconConfig.iconClass" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconConfig.iconPath"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-xl font-semibold text-light">{{ title }}</h3>
                    <div class="mt-2">
                        <p class="text-sm text-muted">{{ message }}</p>
                    </div>
                </div>
            </div>
            <div class="mt-6 flex flex-col sm:flex-row-reverse gap-2">
                <!-- Only destructive actions get the red button; warning/info confirm normally. -->
                <DangerButton v-if="type === 'danger'" @click="handleConfirm" class="w-full sm:w-auto">
                    {{ confirmText }}
                </DangerButton>
                <PrimaryButton v-else type="button" @click="handleConfirm" class="w-full sm:w-auto justify-center">
                    {{ confirmText }}
                </PrimaryButton>
                <SecondaryButton @click="handleCancel" class="w-full sm:w-auto">
                    {{ cancelText }}
                </SecondaryButton>
            </div>
        </div>
    </Modal>
</template>

<style scoped>
.bg-dark-card {
    /* Opaque, so the page behind never shows through; follows the theme. */
    background: var(--bg-solid);
}
</style>