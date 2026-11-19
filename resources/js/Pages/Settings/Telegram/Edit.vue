<template>
    <Head title="Edit Telegram Configuration" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Edit Telegram Configuration</h2>
                    <p class="text-sm text-muted mt-1">Update configuration for {{ telegramConfig.name }}</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('settings.telegram-configs.index')">
                        <SecondaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Back
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('settings.telegram-configs.show', telegramConfig.name)">
                        <SecondaryButton>
                        <svg class="w-4 h-4 mr-2 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                        </svg>
                        View
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Status Message -->
                <div v-if="status" class="mb-6">
                    <div class="bg-green-400/10 border border-green-400/20 text-green-400 px-4 py-3 rounded-lg">
                        {{ status }}
                    </div>
                </div>

                <form @submit.prevent="submit" class="bg-dark-card border border-white/10 overflow-hidden shadow-xs sm:rounded-lg">
                    <div class="p-6 text-light">
                        <div class="mb-6">
                            <h3 class="text-lg font-semibold">Edit Configuration</h3>
                            <p class="text-muted text-sm mt-1">Update the Telegram bot configuration settings</p>
                        </div>

                        <div class="space-y-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-sm font-medium mb-2 text-light">Configuration Name</label>
                                    <div class="w-full px-3 py-2 bg-dark border border-white/10 rounded-sm text-light">
                                        {{ telegramConfig.name }}
                                    </div>
                                    <p class="text-xs text-muted mt-1">Configuration name cannot be changed</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-2 text-light">Active Status</label>
                                    <div class="flex items-center space-x-3">
                                        <ToggleSwitch
                                            :is-active="form.is_active"
                                            @toggle="form.is_active = !form.is_active"
                                        />
                                        <span class="text-sm text-muted">
                                            {{ form.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label for="bot_token" class="block text-sm font-medium mb-2 text-light">Bot Token</label>
                                    <input
                                        id="bot_token"
                                        type="password"
                                        v-model="form.bot_token"
                                        class="w-full px-3 py-2 bg-dark border border-white/10 rounded-sm text-light focus:border-primary focus:ring-1 focus:ring-primary"
                                        placeholder="Enter bot token..."
                                        required
                                    >
                                    <p class="text-xs text-muted mt-1">Token is encrypted and stored securely</p>
                                </div>
                                <div>
                                    <label for="chat_id" class="block text-sm font-medium mb-2 text-light">Chat ID</label>
                                    <input
                                        id="chat_id"
                                        type="text"
                                        v-model="form.chat_id"
                                        class="w-full px-3 py-2 bg-dark border border-white/10 rounded-sm text-light focus:border-primary focus:ring-1 focus:ring-primary"
                                        placeholder="Enter chat ID..."
                                        required
                                    >
                                    <p class="text-xs text-muted mt-1">The chat ID where messages will be sent</p>
                                </div>
                            </div>

                            <div>
                                <label for="description" class="block text-sm font-medium mb-2 text-light">Description</label>
                                <input
                                    id="description"
                                    type="text"
                                    v-model="form.description"
                                    class="w-full px-3 py-2 bg-dark border border-white/10 rounded-sm text-light focus:border-primary focus:ring-1 focus:ring-primary"
                                    placeholder="Enter description..."
                                >
                            </div>
                        </div>

                        <div class="flex justify-end space-x-3 mt-8">
                            <Link
                                :href="route('settings.telegram-configs.index')"
                                class="px-6 py-2 bg-gray-600 text-white rounded-sm hover:bg-gray-700 transition-colors"
                            >
                                Cancel
                            </Link>
                            <button
                                type="submit"
                                :disabled="processing"
                                class="px-6 py-2 bg-primary text-white rounded-sm hover:bg-primary/80 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                            >
                                {{ processing ? 'Updating...' : 'Update Configuration' }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';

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

// Form handling
const form = useForm({
    bot_token: '',
    chat_id: props.telegramConfig.chat_id,
    description: props.telegramConfig.description || '',
    is_active: props.telegramConfig.is_active,
});

const processing = ref(false);

const submit = () => {
    processing.value = true;

    form.put(route('settings.telegram-configs.update', props.telegramConfig.name), {
        onSuccess: () => {
            processing.value = false;
        },
        onError: () => {
            processing.value = false;
        },
    });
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

.focus\:border-primary:focus {
    border-color: rgb(110, 231, 183);
}

.focus\:ring-primary:focus {
    --tw-ring-color: rgb(110, 231, 183);
}
</style>