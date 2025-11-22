<template>
    <Head title="Telegram Configurations" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Telegram Configurations</h2>
                    <p class="text-sm text-muted mt-1">Manage Telegram bot configurations and notifications</p>
                </div>
                <div class="flex space-x-2">
                    <Link
                        :href="route('settings.index')"
                        class="px-4 py-2 bg-gray-600 text-white rounded hover:bg-gray-700 transition-colors"
                    >
                        ← Back to Settings
                    </Link>
                    <Link
                        :href="route('settings.telegram-configs.create')"
                        class="px-4 py-2 bg-primary text-white rounded hover:bg-primary/80 transition-colors"
                    >
                        <svg class="w-4 h-4 mr-2 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path>
                        </svg>
                        Add Configuration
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
                                <h3 class="text-lg font-semibold">Telegram Bot Configurations</h3>
                                <p class="text-muted text-sm mt-1">Configure multiple Telegram bots for different services</p>
                            </div>
                        </div>

                        <!-- Telegram configs table -->
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-white/5 border-b border-white/10">
                                    <tr>
                                        <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                            Configuration
                                        </th>
                                        <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                            Chat ID
                                        </th>
                                        <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                            Status
                                        </th>
                                        <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                            Active
                                        </th>
                                        <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/10">
                                    <tr v-for="config in telegramConfigs" :key="config.name" class="hover:bg-white/5 transition-colors">
                                        <td class="px-6 py-4">
                                            <div>
                                                <div class="text-sm font-medium text-light">{{ config.name }}</div>
                                                <div v-if="config.description" class="text-sm text-muted">{{ config.description }}</div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="text-sm text-muted">{{ config.chat_id }}</span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="text-sm text-muted">{{ config.bot_token_masked }}</span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <ToggleSwitch
                                                :is-active="config.is_active"
                                                :disabled="config.updating"
                                                @toggle="toggleTelegramConfig(config.name, !config.is_active)"
                                            />
                                        </td>
                                        <td class="px-6 py-4 text-right">
                                            <div class="flex items-center justify-end space-x-2">
                                                <!-- View button -->
                                                <Link :href="route('settings.telegram-configs.show', config.name)">
                                                    <IconButton :type="'primary'" :title="'View Configuration'">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                                        </svg>
                                                    </IconButton>
                                                </Link>
                                                <!-- Edit button -->
                                                <Link :href="route('settings.telegram-configs.edit', config.name)">
                                                    <IconButton :type="'warning'" :title="'Edit Configuration'">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                        </svg>
                                                    </IconButton>
                                                </Link>
                                                <!-- Delete button -->
                                                <IconButton
                                                    :type="'danger'"
                                                    :title="'Delete Configuration'"
                                                    @click="openDeleteModal(config)"
                                                >
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                    </svg>
                                                </IconButton>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="telegramConfigs.length === 0">
                                        <td colspan="5" class="px-6 py-12 text-center">
                                            <div class="text-muted">
                                                <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                                </svg>
                                                <h3 class="mt-2 text-sm font-medium text-light">No Telegram configurations</h3>
                                                <p class="mt-1 text-sm text-muted">Get started by adding your first Telegram bot configuration.</p>
                                                <Link :href="route('settings.telegram-configs.create')" class="mt-4 inline-block">
                                                    <PrimaryButton>Add Your First Configuration</PrimaryButton>
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <ConfirmationModal
            :show="showDeleteModal"
            title="Delete Telegram Configuration"
            :message="`Are you sure you want to delete &quot;<span class='font-medium text-light'>${configToDelete?.name}</span>&quot;?`"
            confirm-text="Delete Configuration"
            cancel-text="Cancel"
            type="danger"
            @confirm="deleteConfig"
            @cancel="closeDeleteModal"
            @close="closeDeleteModal"
        />
    </AuthenticatedLayout>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import IconButton from '@/Components/IconButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import axios from 'axios';

const props = defineProps({
    telegramConfigs: {
        type: Array,
        default: () => []
    },
    status: {
        type: String,
    },
});

// Status for showing messages
const status = ref(props.status || null);

// Delete modal state
const showDeleteModal = ref(false);
const configToDelete = ref(null);

// Fetch telegram configs on mount (if not provided via props)
onMounted(async () => {
    if (props.telegramConfigs.length === 0) {
        try {
            const response = await axios.get(route('api.settings.telegram-configs'));
            // Update the props.telegramConfigs somehow, or use a local ref
        } catch (error) {
            console.error('Failed to load Telegram configs:', error);
        }
    }
});

// Telegram configuration methods
const toggleTelegramConfig = async (configName, isActive) => {
    try {
        await axios.patch(route('api.settings.telegram-configs.toggle'), {
            name: configName,
            is_active: isActive
        });

        // Update local config
        const config = props.telegramConfigs.find(c => c.name === configName);
        if (config) {
            config.is_active = isActive;
        }

        status.value = `Telegram configuration '${configName}' ${isActive ? 'enabled' : 'disabled'}`;
    } catch (error) {
        console.error('Failed to toggle Telegram config:', error);
        status.value = 'Failed to toggle Telegram configuration';
    }
};

const openDeleteModal = (config) => {
    configToDelete.value = config;
    showDeleteModal.value = true;
};

const closeDeleteModal = () => {
    showDeleteModal.value = false;
    configToDelete.value = null;
};

const deleteConfig = () => {
    if (configToDelete.value) {
        router.delete(route('api.settings.telegram-configs'), {
            data: { name: configToDelete.value.name },
            onSuccess: () => closeDeleteModal(),
        });
    }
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

.text-primary {
    color: rgb(110, 231, 183);
}

.focus\:border-primary:focus {
    border-color: rgb(110, 231, 183);
}

.focus\:ring-primary:focus {
    --tw-ring-color: rgb(110, 231, 183);
}
</style>