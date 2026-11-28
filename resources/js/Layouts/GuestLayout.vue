<script setup>
import { Link } from '@inertiajs/vue3';
import MonitoringLogo from '@/Components/MonitoringLogo.vue';
import { useTheme } from '@/composables/useTheme.js';

defineProps({
    theme: {
        type: Object,
        default: () => ({ current: 'grey' })
    },
    // This page's main heading ("Sign in", "Reset your password", ...).
    heading: {
        type: String,
        default: 'Welcome to WatchTowerX'
    },
    // One line under the heading.
    subheading: {
        type: String,
        default: ''
    }
});

// Use theme composable for localStorage persistence
const { resolvedTheme } = useTheme();

// Decorative only: a calm row of "up" days with one partial outage. No live data
// is shown before sign-in.
const STRIP_DAYS = 30;
const PARTIAL_DAYS = [11, 23];
</script>

<template>
    <div class="auth-container" :class="`theme-${resolvedTheme}`">
        <!-- Brand side: what WatchTowerX is for. Stacks above the form on phones. -->
        <section class="auth-brand" aria-label="About WatchTowerX">
            <Link href="/" class="logo-link">
                <MonitoringLogo size="large" />
            </Link>
            <div class="auth-brand__pitch">
                <p class="auth-brand__headline">Know before your clients call.</p>
                <p class="auth-brand__text">Uptime checks, server health from BeaconX, and alerts on Telegram and email, in one place.</p>
                <div class="auth-brand__strip" aria-hidden="true">
                    <span
                        v-for="day in STRIP_DAYS"
                        :key="day"
                        class="auth-brand__day"
                        :class="{ 'auth-brand__day--partial': PARTIAL_DAYS.includes(day) }"
                    />
                </div>
            </div>
            <p class="auth-brand__tagline">Monitor • Detect • Respond</p>
        </section>

        <main class="auth-main">
            <div class="auth-card">
                <div class="auth-header">
                    <h1 class="welcome-title">{{ heading }}</h1>
                    <p v-if="subheading" class="auth-subtitle">{{ subheading }}</p>
                </div>

                <div class="auth-content">
                    <slot />
                </div>
            </div>
        </main>
    </div>
</template>

<style scoped>
.auth-container {
    min-height: 100vh;
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    /* Stacked on phones: rows sit at the top instead of stretching to fill the screen. */
    align-content: start;
    background: var(--bg-primary);
}

.auth-brand {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: 1.5rem 1.5rem 0;
}

.auth-brand__pitch,
.auth-brand__tagline {
    display: none;
}

/* Phones: a small, centred logo so the form starts near the top. */
.auth-brand {
    align-items: center;
}

.auth-brand .logo-link :deep(img),
.auth-brand .logo-link :deep(svg) {
    width: auto;
    height: 4rem;
}

.auth-main {
    display: flex;
    align-items: flex-start;
    justify-content: center;
    padding: 1.5rem;
}

/* Wide screens: brand on the left, form on the right. */
@media (min-width: 900px) {
    .auth-container {
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        align-content: stretch;
    }

    .auth-brand {
        align-items: flex-start;
        justify-content: space-between;
        padding: 3.5rem;
        background: var(--bg-secondary);
        border-right: 1px solid var(--border-primary);
    }

    .auth-brand .logo-link :deep(img),
    .auth-brand .logo-link :deep(svg) {
        height: 9rem;
    }

    .auth-brand__pitch {
        display: flex;
        flex-direction: column;
        gap: 1rem;
        max-width: 28rem;
    }

    .auth-brand__tagline {
        display: block;
        margin: 0;
        color: var(--text-muted);
        font-size: 0.8125rem;
        letter-spacing: 0.05em;
    }

    .auth-main {
        align-items: center;
        padding: 3rem 2rem;
    }
}

.auth-brand__headline {
    margin: 0;
    color: var(--text-primary);
    font-size: 2rem;
    font-weight: 700;
    line-height: 1.15;
    letter-spacing: -0.01em;
}

.auth-brand__text {
    margin: 0;
    color: var(--text-secondary);
    font-size: 1rem;
    line-height: 1.6;
}

.auth-brand__strip {
    display: flex;
    gap: 3px;
    height: 1.75rem;
    margin-top: 0.5rem;
}

.auth-brand__day {
    flex: 1;
    border-radius: 2px;
    background: var(--status-success);
}

.auth-brand__day--partial {
    background: var(--status-warning);
}

.auth-card {
    width: 100%;
    max-width: 26rem;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
    border-radius: 12px;
    padding: 2rem;
    box-shadow: 0 8px 32px rgba(4, 8, 15, 0.4);
}

.auth-header {
    margin-bottom: 1.5rem;
}

.logo-link {
    text-decoration: none;
    display: inline-block;
}

.logo-link:hover {
    transform: scale(1.02);
    transition: transform 0.2s ease;
}

.welcome-title {
    color: var(--text-primary);
    font-size: 1.625rem;
    font-weight: 700;
    margin: 0 0 0.375rem 0;
    letter-spacing: -0.02em;
}

.auth-subtitle {
    color: var(--text-secondary);
    font-size: 0.9375rem;
    margin: 0;
}

.auth-content {
    color: var(--text-primary);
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

/* The main action of each page; small helper buttons opt out with .auth-plain-button. */
/* The app's primary button colours: AA contrast in every theme (the accent
   colour with inverse text was too faint for small text). */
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
    text-decoration: underline;
}

:deep(.auth-content) .text-gray-600 {
    color: var(--text-secondary) !important;
}

:deep(.auth-content) .text-green-600 {
    color: var(--text-accent) !important;
}

@media (max-width: 480px) {
    .auth-card {
        padding: 1.5rem;
    }

    .welcome-title {
        font-size: 1.375rem;
    }
}
</style>
