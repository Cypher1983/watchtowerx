<script setup>
import { useTheme } from '@/composables/useTheme.js';

// The theme is each user's own choice, so it lives on the profile, where every
// user can reach it (Settings needs the system settings permission).
const {
    currentTheme, themeOptions, resolvedTheme,
    isUpdating, currentThemeOption, updateTheme,
} = useTheme();
</script>

<template>
    <section>
        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
            <header class="mb-4">
                <h2 class="text-lg font-semibold text-light">Appearance</h2>
                <p class="mt-1 text-sm text-muted">
                    Choose how WatchTowerX looks for you. Only your account changes.
                </p>
            </header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h3 class="text-sm font-medium text-light">Theme</h3>
                    <p class="text-xs text-muted mt-1">
                        Current: {{ currentThemeOption?.label || 'Unknown' }}
                        <span v-if="currentTheme === 'auto'">(using {{ resolvedTheme }})</span>
                    </p>
                </div>
                <div class="flex gap-2" role="group" aria-label="Theme">
                    <button
                        v-for="option in themeOptions"
                        :key="option.value"
                        type="button"
                        class="theme-btn"
                        :class="{ 'theme-btn-active': currentTheme === option.value }"
                        :disabled="isUpdating"
                        :title="option.description"
                        :aria-label="option.label"
                        :aria-pressed="currentTheme === option.value"
                        @click="updateTheme(option.value)"
                    >
                        <svg v-if="option.icon === 'moon'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
                        <svg v-else-if="option.icon === 'sun'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                        <svg v-else-if="option.icon === 'squares'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z" /></svg>
                        <svg v-else-if="option.icon === 'computer'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.theme-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.5rem;
    min-height: 2.5rem;
    border-radius: 6px;
    border: 1px solid var(--border-primary);
    background: var(--bg-hover);
    color: var(--text-secondary);
    transition: all 150ms;
    cursor: pointer;
}

.theme-btn:hover:not(:disabled) {
    background: color-mix(in srgb, var(--text-accent) 10%, transparent);
    border-color: color-mix(in srgb, var(--text-accent) 20%, transparent);
    color: var(--text-accent);
}

.theme-btn-active {
    background: color-mix(in srgb, var(--text-accent) 15%, transparent);
    border-color: color-mix(in srgb, var(--text-accent) 30%, transparent);
    color: var(--text-accent);
}

.theme-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
</style>
