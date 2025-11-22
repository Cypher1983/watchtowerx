<template>
    <Head title="View Telegram Configuration" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">View Telegram Configuration</h2>
                    <p class="text-sm text-muted mt-1">Configuration details for {{ telegramConfig.name }}</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('settings.telegram-configs.edit', telegramConfig.name)">
                        <PrimaryButton>
                        <svg class="w-4 h-4 mr-2 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                        </svg>
                        Edit
                        </PrimaryButton>
                    </Link>
                    <Link :href="route('settings.telegram-configs.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Back
                        </SecondaryButton>
                    </Link>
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
                        <div class="flex items-center justify-between mb-6">
                            <div>
                                <h3 class="text-lg font-semibold">{{ telegramConfig.name }}</h3>
                                <p v-if="telegramConfig.description" class="text-muted text-sm mt-1">
                                    {{ telegramConfig.description }}
                                </p>
                            </div>
                            <div class="flex items-center space-x-4">
                                <div class="text-sm">
                                    <span class="text-muted">Status: </span>
                                    <span :class="telegramConfig.is_active ? 'text-green-400' : 'text-red-400'">
                                        {{ telegramConfig.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </div>
                                <ToggleSwitch
                                    :is-active="telegramConfig.is_active"
                                    @toggle="toggleActive"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium mb-2 text-light">Bot Token</label>
                                <div class="w-full px-3 py-2 bg-dark border border-white/10 rounded text-light">
                                    {{ telegramConfig.bot_token_masked }}
                                </div>
                                <p class="text-xs text-muted mt-1">Token is encrypted and stored securely</p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-2 text-light">Chat ID</label>
                                <div class="w-full px-3 py-2 bg-dark border border-white/10 rounded text-light">
                                    {{ telegramConfig.chat_id }}
                                </div>
                                <p class="text-xs text-muted mt-1">The chat ID where messages will be sent</p>
                            </div>
                        </div>

                        <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-sm font-medium mb-2 text-light">Created At</label>
                                <div class="w-full px-3 py-2 bg-dark border border-white/10 rounded text-light">
                                    {{ formatDate(telegramConfig.created_at) }}
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-medium mb-2 text-light">Updated At</label>
                                <div class="w-full px-3 py-2 bg-dark border border-white/10 rounded text-light">
                                    {{ formatDate(telegramConfig.updated_at) }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import axios from 'axios';
import PrimaryButton from 'vendor/laravel/breeze/stubs/inertia-react/resources/js/Components/PrimaryButton';

const props = defineProps({
    telegramConfig: {
        type: Object,
        required: true
    },
    status: {
        type: String,
    },
});

const status = ref(props.status || null);

const toggleActive = async () => {
    try {
        await axios.patch(route('api.settings.telegram-configs.toggle'), {
            name: props.telegramConfig.name,
            is_active: !props.telegramConfig.is_active
        });

        props.telegramConfig.is_active = !props.telegramConfig.is_active;
        status.value = `Configuration ${props.telegramConfig.is_active ? 'enabled' : 'disabled'}`;
    } catch (error) {
        console.error('Failed to toggle configuration:', error);
        status.value = 'Failed to update configuration status';
    }
};

const formatDate = (dateString) => {
    if (!dateString) return 'Never';
    return new Date(dateString).toLocaleString();
};
</script>

<style scoped>
.bg-dark-card {
    background: var(--bg-card);
}

.text-light {
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.bg-primary {
    background: rgb(110, 231, 183);
}
</style>