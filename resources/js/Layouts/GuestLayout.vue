<script setup>
import { Link } from '@inertiajs/vue3';
import AppVersion from '@/Components/AppVersion.vue';
import MonitoringLogo from '@/Components/MonitoringLogo.vue';
import { useTheme } from '@/composables/useTheme.js';

defineProps({
    theme: {
        type: Object,
        default: () => ({ current: 'grey' })
    },
    // This page's own heading ("Sign in", "Reset your password", ...), under the welcome.
    heading: {
        type: String,
        default: ''
    },
    // One line under the page heading.
    subheading: {
        type: String,
        default: ''
    }
});

// Use theme composable for localStorage persistence
const { resolvedTheme } = useTheme();
</script>

<template>
    <div class="auth-container" :class="`theme-${resolvedTheme}`">
        <div class="auth-card">
            <div class="auth-header">
                <Link href="/" class="logo-link">
                    <MonitoringLogo size="large" />
                </Link>
                <h1 class="welcome-title">Welcome to WatchTowerX</h1>
                <p class="auth-subtitle">Monitor • Detect • Respond</p>
            </div>

            <div v-if="heading" class="page-heading">
                <h2 class="page-heading__title">{{ heading }}</h2>
                <p v-if="subheading" class="page-heading__text">{{ subheading }}</p>
            </div>

            <div class="auth-content">
                <slot />
            </div>
        </div>

        <AppVersion class="auth-version" />
    </div>
</template>

<style scoped>
.auth-container {
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 1rem;
    background: var(--bg-primary);
    padding: 2rem;
}

.auth-card {
    width: 100%;
    max-width: 28rem;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    border-radius: 12px;
    padding: 2rem;
    box-shadow: 0 8px 32px rgba(4, 8, 15, 0.6);
    backdrop-filter: blur(10px);
}

.auth-header {
    text-align: center;
    margin-bottom: 2rem;
}

.logo-link {
    text-decoration: none;
    display: inline-block;
    margin-bottom: 1rem;
}

.logo-link:hover {
    transform: scale(1.02);
    transition: transform 0.2s ease;
}

.welcome-title {
    color: var(--text-primary);
    font-size: 1.75rem;
    font-weight: 600;
    margin: 1rem 0 0.5rem 0;
    letter-spacing: -0.025em;
}

.auth-subtitle {
    color: var(--text-secondary);
    font-size: 0.95rem;
    margin: 0;
    font-weight: 400;
    letter-spacing: 0.05em;
}

.page-heading {
    margin-bottom: 1.25rem;
}

.page-heading__title {
    color: var(--text-primary);
    font-size: 1.125rem;
    font-weight: 600;
    margin: 0;
}

.page-heading__text {
    color: var(--text-secondary);
    font-size: 0.875rem;
    margin: 0.25rem 0 0;
}

.auth-content {
    color: var(--text-primary);
}

.auth-version {
    text-align: center;
}

/* Form styling to match theme */
:deep(.auth-content) input {
    background: var(--bg-secondary);
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    color: var(--text-primary);
    padding: 0.75rem;
}

:deep(.auth-content) input:focus {
    border-color: var(--text-accent);
    box-shadow: 0 0 0 2px color-mix(in srgb, var(--text-accent) 20%, transparent);
    outline: none;
}

:deep(.auth-content) label {
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
}

/* The page's main button, in the primary button colours (AA contrast in every
   theme). Small helper buttons opt out with .auth-plain-button. */
:deep(.auth-content) button:not(.auth-plain-button) {
    background: var(--btn-primary-bg);
    color: var(--btn-primary-text);
    border: none;
    border-radius: 6px;
    padding: 0.75rem 1.5rem;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.2s ease;
}

:deep(.auth-content) button:not(.auth-plain-button):hover {
    background: color-mix(in srgb, var(--btn-primary-bg) 85%, #000);
}

:deep(.auth-content) a {
    color: var(--text-accent);
    text-decoration: none;
}

:deep(.auth-content) a:hover {
    color: var(--status-success);
}

:deep(.auth-content) .text-gray-600 {
    color: var(--text-secondary) !important;
}

:deep(.auth-content) .text-green-600 {
    color: var(--text-accent) !important;
}

/* Responsive adjustments */
@media (max-width: 480px) {
    .auth-card {
        padding: 1.5rem;
        margin: 1rem;
        max-width: calc(100vw - 2rem);
    }

    .welcome-title {
        font-size: 1.5rem;
    }

    .auth-subtitle {
        font-size: 0.875rem;
    }
}
</style>
