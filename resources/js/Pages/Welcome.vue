<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    canLogin: {
        type: Boolean,
    },
    canRegister: {
        type: Boolean,
    },
    laravelVersion: {
        type: String,
        required: true,
    },
    phpVersion: {
        type: String,
        required: true,
    },
});

function handleImageError() {
    document.getElementById('screenshot-container')?.classList.add('hidden!');
    document.getElementById('docs-card')?.classList.add('row-span-1!');
    document.getElementById('docs-card-content')?.classList.add('flex-row!');
    document.getElementById('background')?.classList.add('hidden!');
}
</script>

<template>
    <Head title="Welcome" />
    <div class="welcome-container">
        <div
            class="relative flex min-h-screen flex-col items-center justify-center selection:bg-[#6ee7b7] selection:text-white"
        >
            <div class="relative w-full max-w-2xl px-6 lg:max-w-[1600px]">
                <header
                    class="grid grid-cols-2 items-center gap-2 py-10 lg:grid-cols-3"
                >
                    <div class="flex lg:col-start-2 lg:justify-center">
                        <div class="text-center">
                            <h1 class="welcome-title">WatchTowerX</h1>
                            <p class="welcome-subtitle">Monitor • Detect • Respond</p>
                        </div>
                    </div>
                    <nav v-if="canLogin" class="-mx-3 flex flex-1 justify-end">
                        <Link
                            v-if="$page.props.auth.user"
                            :href="route('dashboard')"
                            class="nav-link"
                        >
                            Dashboard
                        </Link>

                        <template v-else>
                            <Link
                                :href="route('login')"
                                class="nav-link"
                            >
                                Log in
                            </Link>

                            <Link
                                v-if="canRegister"
                                :href="route('register')"
                                class="nav-link"
                            >
                                Register
                            </Link>
                        </template>
                    </nav>
                </header>

                <main class="mt-6">
                    <div class="feature-grid">
                        <div class="feature-card main-card">
                            <div class="feature-content">
                                <div class="feature-icon">
                                    <svg class="size-8" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <path fill="#6ee7b7" d="M3 8a1 1 0 0 1 1-1h16a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V8zm2 1v6h14V9H5zm3 2a1 1 0 1 1 0 2 1 1 0 0 1 0-2zm4 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2zm4 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h2 class="feature-title">Real-time Monitoring</h2>
                                    <p class="feature-description">
                                        Monitor your websites and services 24/7 with instant alerts when something goes wrong. 
                                        Get detailed uptime statistics and performance metrics.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="feature-card">
                            <div class="feature-content">
                                <div class="feature-icon">
                                    <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <path fill="#6ee7b7" d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-1 17.93c-3.94-.49-7-3.85-7-7.93 0-.62.08-1.21.21-1.79L9 15v1c0 1.1.9 2 2 2v1.93zm6.9-2.54c-.26-.81-1-1.39-1.9-1.39h-1v-3c0-.55-.45-1-1-1H8v-2h2c.55 0 1-.45 1-1V7h2c1.1 0 2-.9 2-2v-.41c2.93 1.19 5 4.06 5 7.41 0 2.08-.8 3.97-2.1 5.39z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="feature-title">Global Coverage</h3>
                                    <p class="feature-description">
                                        Monitor from multiple locations worldwide to ensure your services 
                                        are accessible from anywhere.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="feature-card">
                            <div class="feature-content">
                                <div class="feature-icon">
                                    <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <path fill="#6ee7b7" d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="feature-title">Smart Alerts</h3>
                                    <p class="feature-description">
                                        Get notified via email, SMS, or Telegram. Configure escalation 
                                        rules and avoid alert fatigue.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="feature-card">
                            <div class="feature-content">
                                <div class="feature-icon">
                                    <svg class="size-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <path fill="#6ee7b7" d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zM9 17H7v-7h2v7zm4 0h-2V7h2v10zm4 0h-2v-4h2v4z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="feature-title">Analytics Dashboard</h3>
                                    <p class="feature-description">
                                        Beautiful charts and reports to track performance trends 
                                        and identify issues before they become problems.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </main>

                <footer class="footer">
                    WatchTowerX v{{ laravelVersion }} (PHP v{{ phpVersion }}) • Professional Website Monitoring
                </footer>
            </div>
        </div>
    </div>
</template>

<style scoped>
.welcome-container {
    min-height: 100vh;
    background: linear-gradient(180deg, #071021 0%, #071829 100%);
    color: var(--text-primary);
    font-family: 'Inter', system-ui, Arial, sans-serif;
}

.welcome-title {
    color: var(--text-primary);
    font-size: 2.5rem;
    font-weight: 600;
    margin: 0;
    letter-spacing: -0.025em;
}

.welcome-subtitle {
    color: var(--text-secondary);
    font-size: 1.1rem;
    margin: 0.5rem 0 0 0;
    font-weight: 400;
    letter-spacing: 0.05em;
}

.nav-link {
    display: inline-block;
    padding: 0.75rem 1.5rem;
    margin: 0 0.25rem;
    color: var(--text-primary);
    text-decoration: none;
    border-radius: 8px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    background: rgba(255, 255, 255, 0.05);
    transition: all 0.2s ease;
    font-weight: 500;
}

.nav-link:hover {
    background: var(--primary);
    color: var(--bg-card);
    border-color: var(--primary);
    transform: translateY(-1px);
}

.feature-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 1.5rem;
    margin-top: 2rem;
}

.feature-card {
    background: rgba(11, 18, 32, 0.8);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    padding: 1.5rem;
    box-shadow: 0 8px 32px rgba(4, 8, 15, 0.6);
    backdrop-filter: blur(10px);
    transition: all 0.3s ease;
}

.feature-card:hover {
    transform: translateY(-4px);
    border-color: rgba(110, 231, 183, 0.3);
    box-shadow: 0 12px 48px rgba(4, 8, 15, 0.8);
}

.main-card {
    grid-column: span 2;
}

.feature-content {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
}

.feature-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 3rem;
    height: 3rem;
    background: rgba(110, 231, 183, 0.1);
    border-radius: 12px;
    flex-shrink: 0;
}

.feature-title {
    color: var(--text-primary);
    font-size: 1.25rem;
    font-weight: 600;
    margin: 0 0 0.75rem 0;
}

.feature-description {
    color: var(--text-secondary);
    font-size: 0.95rem;
    line-height: 1.6;
    margin: 0;
}

.footer {
    padding: 3rem 0;
    text-align: center;
    font-size: 0.875rem;
    color: var(--text-secondary);
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    margin-top: 4rem;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .welcome-title {
        font-size: 2rem;
    }
    
    .welcome-subtitle {
        font-size: 1rem;
    }
    
    .main-card {
        grid-column: span 1;
    }
    
    .feature-grid {
        grid-template-columns: 1fr;
        gap: 1rem;
    }
    
    .nav-link {
        padding: 0.5rem 1rem;
        font-size: 0.875rem;
    }
}

@media (max-width: 480px) {
    .feature-card {
        padding: 1rem;
    }
    
    .feature-content {
        flex-direction: column;
        text-align: center;
    }
    
    .feature-icon {
        margin: 0 auto;
    }
}
</style>
