<script setup>
import { computed } from 'vue';

const props = defineProps({ title: String, type: String, disabled: Boolean });
const buttonClasses = computed(() => ({
  'p-2 rounded-sm bg-primary/10 border border-primary/20 text-primary hover:bg-primary/20 transition': props.type === 'success',
  'p-2 rounded-sm bg-blue-400/10 border border-blue-400/20 text-blue-400 hover:bg-blue-400/20 transition': props.type === 'primary',
  'p-2 rounded-sm bg-yellow-400/10 border border-yellow-400/20 text-yellow-400 hover:bg-yellow-400/20 transition': props.type === 'warning',
  'p-2 rounded-sm bg-red-400/10 border border-red-400/20 text-red-400 hover:bg-red-400/20 transition': props.type === 'danger',
  'btn-disabled': props.disabled,
}));
</script>

<template>
    <!-- Icon-only, so the title is also its accessible name: a tooltip alone is
         not reliably announced by screen readers. -->
    <!-- The `type` prop is the colour variant; the element is always a plain
         button so it can't submit a form it's placed in. -->
    <button
        type="button"
        :class="buttonClasses"
        :title="title"
        :aria-label="title"
        :disabled="disabled"
    >
        <slot />
    </button>
</template>
