<template>
    <Head title="Settings" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Settings</h2>
                    <p class="text-sm text-muted mt-1">Configure your application settings</p>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Status Message -->
                <div v-if="status" class="mb-6">
                    <div class="bg-green-400/10 border border-green-400/20 text-green-400 px-4 py-3 rounded-lg">
                        {{ status }}
                    </div>
                </div>
                
                <div class="bg-dark-card border border-white/10 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-light">
                        <h3 class="text-lg font-semibold mb-4">Application Settings</h3>
                        <p class="text-muted">Settings configuration will be available here in future updates.</p>
                        
                        <!-- Placeholder for future settings sections -->
                        <div class="mt-8 space-y-6">
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-2">General</h4>
                                <p class="text-muted text-sm">General application settings</p>
                            </div>
                            
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-4">Notifications</h4>
                                <p class="text-muted text-sm mb-6">Email and Telegram notification preferences</p>
                                
                                <div class="space-y-4">
                                    <!-- Email Notifications Toggle -->
                                    <div class="flex items-center justify-between py-2">
                                        <div>
                                            <h5 class="text-sm font-medium text-light">Email Notifications</h5>
                                            <p class="text-xs text-muted">Receive email alerts for monitored site status changes</p>
                                        </div>
                                        <button
                                            @click="toggleEmail"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2"
                                            :class="config.send_monitored_site_email ? 'bg-primary' : 'bg-gray-600'"
                                            style="--tw-ring-offset-color: rgba(11, 18, 32, 0.8);"
                                        >
                                            <span
                                                class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                                                :class="config.send_monitored_site_email ? 'translate-x-6' : 'translate-x-1'"
                                            />
                                        </button>
                                    </div>
                                    
                                    <!-- Telegram Notifications Toggle -->
                                    <div class="flex items-center justify-between py-2">
                                        <div>
                                            <h5 class="text-sm font-medium text-light">Telegram Notifications</h5>
                                            <p class="text-xs text-muted">Receive Telegram alerts for monitored site status changes</p>
                                        </div>
                                        <button
                                            @click="toggleNotifications"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2"
                                            :class="config.send_monitored_site_notifications ? 'bg-primary' : 'bg-gray-600'"
                                            style="--tw-ring-offset-color: rgba(11, 18, 32, 0.8);"
                                        >
                                            <span
                                                class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                                                :class="config.send_monitored_site_notifications ? 'translate-x-6' : 'translate-x-1'"
                                            />
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="border border-white/10 rounded-lg p-4">
                                <h4 class="font-medium text-light mb-2">Monitoring</h4>
                                <p class="text-muted text-sm">Default monitoring intervals and thresholds</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    status: {
        type: String,
    },
    config: {
        type: Object,
        required: true,
    },
});

const toggleEmail = () => {
    router.patch(route('settings.toggle-email'));
};

const toggleNotifications = () => {
    router.patch(route('settings.toggle-notifications'));
};
</script>

<style scoped>
.bg-dark-card {
    background: rgba(11, 18, 32, 0.8);
}

.text-light {
    color: #e6eef6;
}

.text-muted {
    color: #9aa4b2;
}
</style>