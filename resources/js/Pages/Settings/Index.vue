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
                                <h4 class="font-medium text-light mb-2">Notifications</h4>
                                <p class="text-muted text-sm">Email and Telegram notification preferences</p>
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
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

defineProps({
    status: {
        type: String,
    },
});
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