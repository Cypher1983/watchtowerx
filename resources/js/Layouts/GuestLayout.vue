<script setup>
import { Link } from '@inertiajs/vue3';
import MonitoringLogo from '@/Components/MonitoringLogo.vue';
</script>

<template>
    <div class="auth-container">
        <div class="auth-card">
            <div class="auth-header">
                <Link href="/" class="logo-link">
                    <MonitoringLogo size="large" />
                </Link>
                <h1 class="welcome-title">Welcome to WatchTowerX</h1>
                <p class="auth-subtitle">Monitor • Detect • Respond</p>
            </div>
            
            <div class="auth-content">
                <slot />
            </div>
        </div>
    </div>
</template>

<style scoped>
.auth-container {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(180deg, #071021 0%, #071829 100%);
    padding: 2rem;
}

.auth-card {
    width: 100%;
    max-width: 28rem;
    background: rgba(11, 18, 32, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.1);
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

.auth-content {
    color: var(--text-primary);
}

/* Form styling to match dark theme */
:deep(.auth-content) input {
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    color: var(--text-primary);
    padding: 0.75rem;
}

:deep(.auth-content) input:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 2px rgba(110, 231, 183, 0.1);
    outline: none;
}

:deep(.auth-content) label {
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
}

:deep(.auth-content) button {
    background: var(--primary);
    color: var(--bg-card);
    border: none;
    border-radius: 6px;
    padding: 0.75rem 1.5rem;
    font-weight: 600;
    cursor: pointer;
    transition: background-color 0.2s ease;
}

:deep(.auth-content) button:hover {
    background: #5dd7a5;
}

:deep(.auth-content) a {
    color: var(--primary);
    text-decoration: none;
}

:deep(.auth-content) a:hover {
    color: #5dd7a5;
}

:deep(.auth-content) .text-gray-600 {
    color: var(--text-secondary) !important;
}

:deep(.auth-content) .text-green-600 {
    color: var(--primary) !important;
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
