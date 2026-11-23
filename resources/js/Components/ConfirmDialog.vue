<script setup>
import { onUnmounted } from 'vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import { useConfirmDialog } from '@/composables/useConfirm.js';

const { state, accept, cancel } = useConfirmDialog();

// Leaving the page (e.g. browser back) answers an open question with "no",
// so it doesn't reappear on the next page.
onUnmounted(() => {
    if (state.show) {
        cancel();
    }
});
</script>

<template>
    <ConfirmationModal
        :show="state.show"
        :title="state.title"
        :message="state.message"
        :confirm-text="state.confirmText"
        :cancel-text="state.cancelText"
        :type="state.type"
        @confirm="accept"
        @cancel="cancel"
    />
</template>
