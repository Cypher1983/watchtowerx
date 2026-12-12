<template>
    <div class="theme-selector">
        <!-- Theme Toggle Button -->
        <button
            @click="toggleDropdown"
            class="theme-toggle-button"
            :disabled="isUpdating"
            :title="`Current theme: ${currentThemeOption?.label || 'Unknown'}`"
            :aria-label="`Change theme (current: ${currentThemeOption?.label || 'Unknown'})`"
            :aria-expanded="showDropdown"
        >
            <!-- Icon based on current theme -->
            <svg
                v-if="currentThemeIcon === 'moon'"
                class="theme-icon"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"
                />
            </svg>
            
            <svg
                v-else-if="currentThemeIcon === 'sun'"
                class="theme-icon"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"
                />
            </svg>
            
            <svg
                v-else-if="currentThemeIcon === 'squares'"
                class="theme-icon"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"
                />
            </svg>
            
            <svg
                v-else-if="currentThemeIcon === 'computer'"
                class="theme-icon"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
            >
                <path
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    stroke-width="2"
                    d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"
                />
            </svg>
            
            <!-- Loading spinner -->
            <svg
                v-if="isUpdating"
                class="theme-spinner"
                fill="none"
                viewBox="0 0 24 24"
            >
                <circle
                    class="opacity-25"
                    cx="12"
                    cy="12"
                    r="10"
                    stroke="currentColor"
                    stroke-width="4"
                />
                <path
                    class="opacity-75"
                    fill="currentColor"
                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
                />
            </svg>
        </button>
        
        <!-- Dropdown Menu (Portal to body to avoid z-index issues) -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-95"
            >
                <div
                    v-if="showDropdown"
                    :style="dropdownStyle"
                    class="theme-dropdown"
                    @click.stop
                >
                    <div class="theme-dropdown-content">
                        <div class="theme-dropdown-header">
                            <h4 class="theme-dropdown-title">Theme</h4>
                        </div>
                        
                        <div class="theme-options">
                            <button
                                v-for="option in themeOptions"
                                :key="option.value"
                                @click="selectTheme(option.value)"
                                class="theme-option"
                                :class="{ 'theme-option-active': currentTheme === option.value }"
                                :disabled="isUpdating"
                            >
                                <div class="theme-option-icon">
                                    <!-- Moon icon for dark -->
                                    <svg
                                        v-if="option.icon === 'moon'"
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"
                                        />
                                    </svg>
                                    
                                    <!-- Sun icon for light -->
                                    <svg
                                        v-else-if="option.icon === 'sun'"
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"
                                        />
                                    </svg>
                                    
                                    <!-- Squares icon for grey -->
                                    <svg
                                        v-else-if="option.icon === 'squares'"
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z"
                                        />
                                    </svg>
                                    
                                    <!-- Computer icon for auto -->
                                    <svg
                                        v-else-if="option.icon === 'computer'"
                                        class="w-5 h-5"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                            stroke-width="2"
                                            d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"
                                        />
                                    </svg>
                                </div>
                                
                                <div class="theme-option-content">
                                    <div class="theme-option-label">{{ option.label }}</div>
                                    <div class="theme-option-description">{{ option.description }}</div>
                                </div>
                                
                                <!-- Check mark for active theme -->
                                <svg
                                    v-if="currentTheme === option.value"
                                    class="theme-option-check"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M5 13l4 4L19 7"
                                    />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
        
        <!-- Backdrop to close dropdown -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition ease-out duration-100"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition ease-in duration-75"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="showDropdown"
                    class="theme-backdrop"
                    @click="closeDropdown"
                />
            </Transition>
        </Teleport>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useTheme } from '@/composables/useTheme.js';

// Use theme composable
const {
    currentTheme,
    themeOptions,
    isUpdating,
    currentThemeIcon,
    currentThemeOption,
    updateTheme,
} = useTheme();

// Dropdown state
const showDropdown = ref(false);
const buttonRef = ref(null);
const dropdownStyle = ref({});

/**
 * Calculate dropdown position relative to button
 */
const calculateDropdownPosition = () => {
    if (!buttonRef.value) return;
    
    const button = buttonRef.value;
    const rect = button.getBoundingClientRect();
    
    dropdownStyle.value = {
        position: 'fixed',
        top: `${rect.bottom + 8}px`,
        right: `${window.innerWidth - rect.right}px`,
        zIndex: '9999',
    };
};

/**
 * Toggle dropdown visibility
 */
const toggleDropdown = (event) => {
    if (!buttonRef.value) {
        buttonRef.value = event.currentTarget;
    }
    showDropdown.value = !showDropdown.value;
    if (showDropdown.value) {
        calculateDropdownPosition();
    }
};

/**
 * Close dropdown
 */
const closeDropdown = () => {
    showDropdown.value = false;
};

/**
 * Select a theme
 */
const selectTheme = async (theme) => {
    await updateTheme(theme);
    closeDropdown();
};

/**
 * Handle window resize
 */
const handleResize = () => {
    if (showDropdown.value) {
        calculateDropdownPosition();
    }
};

/**
 * Handle escape key
 */
const handleEscape = (event) => {
    if (event.key === 'Escape' && showDropdown.value) {
        closeDropdown();
    }
};

onMounted(() => {
    window.addEventListener('resize', handleResize);
    window.addEventListener('keydown', handleEscape);
});

onUnmounted(() => {
    window.removeEventListener('resize', handleResize);
    window.removeEventListener('keydown', handleEscape);
});
</script>

<style scoped>
.theme-selector {
    position: relative;
    display: inline-block;
}

.theme-toggle-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.05);
    padding: 0.5rem;
    color: #e6eef6;
    transition: all 150ms ease-in-out;
    cursor: pointer;
    position: relative;
}

.theme-toggle-button:hover:not(:disabled) {
    background: color-mix(in srgb, var(--text-accent) 10%, transparent);
    border-color: color-mix(in srgb, var(--text-accent) 20%, transparent);
    color: var(--text-accent);
}

.theme-toggle-button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.theme-icon {
    width: 1.25rem;
    height: 1.25rem;
}

.theme-spinner {
    position: absolute;
    width: 1.25rem;
    height: 1.25rem;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    from {
        transform: rotate(0deg);
    }
    to {
        transform: rotate(360deg);
    }
}

.theme-backdrop {
    position: fixed;
    inset: 0;
    background: transparent;
    z-index: 9998;
}

.theme-dropdown {
    min-width: 280px;
    border-radius: 8px;
    box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
}

.theme-dropdown-content {
    background: rgba(11, 18, 32, 0.98);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 8px;
    overflow: hidden;
    backdrop-filter: blur(12px);
}

.theme-dropdown-header {
    padding: 12px 16px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.theme-dropdown-title {
    font-size: 0.875rem;
    font-weight: 600;
    color: #e6eef6;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.theme-options {
    padding: 8px;
}

.theme-option {
    display: flex;
    align-items: center;
    gap: 12px;
    width: 100%;
    padding: 12px;
    border-radius: 6px;
    border: 1px solid transparent;
    background: transparent;
    text-align: left;
    transition: all 150ms ease-in-out;
    cursor: pointer;
    margin-bottom: 4px;
}

.theme-option:last-child {
    margin-bottom: 0;
}

.theme-option:hover:not(:disabled) {
    background: rgba(255, 255, 255, 0.05);
    border-color: rgba(255, 255, 255, 0.1);
}

.theme-option-active {
    background: color-mix(in srgb, var(--text-accent) 10%, transparent) !important;
    border-color: color-mix(in srgb, var(--text-accent) 20%, transparent) !important;
}

.theme-option:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.theme-option-icon {
    flex-shrink: 0;
    color: #9aa4b2;
}

.theme-option-active .theme-option-icon {
    color: var(--text-accent);
}

.theme-option-content {
    flex: 1;
}

.theme-option-label {
    font-size: 0.875rem;
    font-weight: 500;
    color: #e6eef6;
    margin-bottom: 2px;
}

.theme-option-description {
    font-size: 0.75rem;
    color: #9aa4b2;
    line-height: 1.3;
}

.theme-option-check {
    flex-shrink: 0;
    width: 1.25rem;
    height: 1.25rem;
    color: var(--text-accent);
}

/* Light theme overrides */
.theme-light .theme-toggle-button {
    background: rgba(0, 0, 0, 0.05);
    border-color: rgba(0, 0, 0, 0.1);
    color: #1e293b;
}

.theme-light .theme-toggle-button:hover:not(:disabled) {
    background: rgba(5, 150, 105, 0.1);
    border-color: rgba(5, 150, 105, 0.2);
    color: #059669;
}

.theme-light .theme-dropdown-content {
    background: rgba(255, 255, 255, 0.98);
    border-color: rgba(0, 0, 0, 0.1);
}

.theme-light .theme-dropdown-header {
    border-bottom-color: rgba(0, 0, 0, 0.1);
}

.theme-light .theme-dropdown-title {
    color: #1e293b;
}

.theme-light .theme-option:hover:not(:disabled) {
    background: rgba(0, 0, 0, 0.05);
    border-color: rgba(0, 0, 0, 0.1);
}

.theme-light .theme-option-active {
    background: rgba(5, 150, 105, 0.1) !important;
    border-color: rgba(5, 150, 105, 0.2) !important;
}

.theme-light .theme-option-icon {
    color: #64748b;
}

.theme-light .theme-option-active .theme-option-icon {
    color: #059669;
}

.theme-light .theme-option-label {
    color: #1e293b;
}

.theme-light .theme-option-description {
    color: #64748b;
}

.theme-light .theme-option-check {
    color: #059669;
}
</style>
