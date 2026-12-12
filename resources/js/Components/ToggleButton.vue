<template>
    <div class="flex items-center space-x-3">
        <!-- Status indicator -->
        <!-- <div v-if="showStatus" class="flex items-center space-x-2">
            <span 
                class="text-xs font-medium transition-colors duration-200"
                :class="modelValue ? 'text-green-400' : 'text-gray-400'"
            >
                {{ modelValue ? enabledText : disabledText }}
            </span> -->
            <!-- Loading spinner -->
            <!-- <div 
                v-if="loading" 
                class="w-3 h-3 border border-primary border-t-transparent rounded-full animate-spin"
            ></div>
        </div> -->
        <!-- Toggle button -->
        <button
            @click="handleToggle"
            :disabled="loading || disabled"
            class="relative inline-flex items-center rounded-full transition-all duration-300 focus:outline-hidden focus:ring-2 focus:ring-primary focus:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed hover:scale-105"
            :class="[
                `h-${size === 'sm' ? '5' : size === 'lg' ? '7' : '6'} w-${size === 'sm' ? '9' : size === 'lg' ? '13' : '11'}`,
                modelValue ? 'bg-primary shadow-lg shadow-primary/20' : 'bg-gray-600 hover:bg-gray-500',
                loading ? 'animate-pulse' : ''
            ]"
            style="--tw-ring-offset-color: rgba(11, 18, 32, 0.8);"
        >
            <span
                class="inline-block transform rounded-full bg-white transition-all duration-300 shadow-xs"
                :class="[
                    `h-${size === 'sm' ? '3' : size === 'lg' ? '5' : '4'} w-${size === 'sm' ? '3' : size === 'lg' ? '5' : '4'}`,
                    modelValue ? 
                        `translate-x-${size === 'sm' ? '5' : size === 'lg' ? '7' : '6'}` : 
                        'translate-x-1'
                ]"
            />
        </button>
    </div>
</template>

<script setup>
const props = defineProps({
    modelValue: {
        type: Boolean,
        required: true
    },
    loading: {
        type: Boolean,
        default: false
    },
    disabled: {
        type: Boolean,
        default: false
    },
    size: {
        type: String,
        default: 'md', // sm, md, lg
        validator: (value) => ['sm', 'md', 'lg'].includes(value)
    },
    showStatus: {
        type: Boolean,
        default: false
    },
    enabledText: {
        type: String,
        default: 'Enabled'
    },
    disabledText: {
        type: String,
        default: 'Disabled'
    }
});

const emit = defineEmits(['update:modelValue', 'toggle']);

const handleToggle = () => {
    if (props.loading || props.disabled) return;
    
    const newValue = !props.modelValue;
    emit('update:modelValue', newValue);
    emit('toggle', newValue);
};
</script>

<style scoped>
/* Custom styles for better animation and appearance */
.shadow-primary\/20 {
    box-shadow: 0 0 15px color-mix(in srgb, var(--text-accent) 20%, transparent);
}

/* Ensure smooth transitions */
button {
    transition-property: all;
    transition-timing-function: cubic-bezier(0.4, 0, 0.2, 1);
    transition-duration: 300ms;
}

/* Add hover effect for better UX */
button:hover:not(:disabled) {
    transform: scale(1.05);
}

/* Focus visible for accessibility */
button:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}
</style>