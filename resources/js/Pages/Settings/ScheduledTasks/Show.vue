<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDate, formatDateTime } = useDateTime();

const props = defineProps({
    task: {
        type: Object,
        required: true
    }
});

const toggleForm = useForm({});

const toggleEnabled = () => {
    toggleForm.patch(route('scheduled-tasks.toggle-enabled', props.task.id));
};

const getStatusClass = (isEnabled) => {
    return isEnabled 
        ? 'bg-green-400/10 text-green-400 border-green-400/20' 
        : 'bg-red-400/10 text-red-400 border-red-400/20';
};

const getStatusText = (isEnabled) => {
    return isEnabled ? 'Enabled' : 'Disabled';
};

const formatOptions = (options) => {
    if (!options) return 'None';
    
    const formatted = [];
    if (options.withoutOverlapping) formatted.push('Without Overlapping');
    if (options.runInBackground) formatted.push('Run in Background');
    if (options.appendOutputTo) formatted.push(`Log to: ${options.appendOutputTo}`);
    
    return formatted.length > 0 ? formatted.join(', ') : 'None';
};
</script>

<template>
    <Head :title="task.task_name" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">{{ task.task_name }}</h2>
                    <p class="text-sm text-muted mt-1">Scheduled task details and configuration</p>
                </div>
                <div class="flex items-center space-x-3">
                    <button
                        @click="toggleEnabled"
                        :disabled="toggleForm.processing"
                        class="px-4 py-2 text-sm font-medium rounded-md transition-colors"
                        :class="task.is_enabled 
                            ? 'bg-red-600 hover:bg-red-700 text-white' 
                            : 'bg-green-600 hover:bg-green-700 text-white'"
                    >
                        <span v-if="toggleForm.processing">
                            {{ task.is_enabled ? 'Disabling...' : 'Enabling...' }}
                        </span>
                        <span v-else>
                            {{ task.is_enabled ? 'Disable Task' : 'Enable Task' }}
                        </span>
                    </button>
                    <Link :href="route('scheduled-tasks.edit', task.id)">
                        <PrimaryButton>
                            <svg class="w-4 h-4 mr-2 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                            </svg>
                            Edit
                        </PrimaryButton>
                    </Link>
                    <Link :href="route('scheduled-tasks.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                            </svg>
                            Back
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Overview Cards -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="shrink-0">
                                <svg class="h-8 w-8 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-muted truncate">Status</dt>
                                    <dd class="text-lg font-medium text-light">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border" 
                                              :class="getStatusClass(task.is_enabled)">
                                            {{ getStatusText(task.is_enabled) }}
                                        </span>
                                    </dd>
                                </dl>
                            </div>
                        </div>
                    </div>

                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="shrink-0">
                                <svg class="h-8 w-8 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-muted truncate">Schedule</dt>
                                    <dd class="text-lg font-medium text-light font-mono">{{ task.cron_expression }}</dd>
                                </dl>
                            </div>
                        </div>
                    </div>

                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="shrink-0">
                                <svg class="h-8 w-8 text-yellow-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l3 3-3 3m5 0h3M5 20h14a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-muted truncate">Command</dt>
                                    <dd class="text-sm font-medium text-light font-mono">{{ task.command }}</dd>
                                </dl>
                            </div>
                        </div>
                    </div>

                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <div class="flex items-center">
                            <div class="shrink-0">
                                <svg class="h-8 w-8 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                            </div>
                            <div class="ml-5 w-0 flex-1">
                                <dl>
                                    <dt class="text-sm font-medium text-muted truncate">Last Updated</dt>
                                    <dd class="text-sm font-medium text-light">{{ formatDate(task.updated_at) }}</dd>
                                </dl>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="space-y-6">
                <!-- Task Overview -->
                <div class="bg-dark-card shadow-xl border border-white/10 sm:rounded-xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-white/10">
                        <h3 class="text-lg font-medium text-light">Task Overview</h3>
                        <p class="text-sm text-muted mt-1">Basic information about this scheduled task</p>
                    </div>

                    <div class="p-6 space-y-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Task Name -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Task Name</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-light">{{ task.task_name }}</p>
                                </div>
                            </div>

                            <!-- Status -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Status</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border" 
                                          :class="getStatusClass(task.is_enabled)">
                                        {{ getStatusText(task.is_enabled) }}
                                    </span>
                                </div>
                            </div>

                            <!-- Command -->
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-light mb-2">Artisan Command</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-light font-mono">php artisan {{ task.command }}</p>
                                </div>
                            </div>

                            <!-- Cron Expression -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Cron Expression</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-accent font-mono">{{ task.cron_expression }}</p>
                                </div>
                            </div>

                            <!-- Next Run (estimated) -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Schedule Description</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-muted text-sm">
                                        Based on cron: {{ task.cron_expression }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Task Configuration -->
                <div class="bg-dark-card shadow-xl border border-white/10 sm:rounded-xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-white/10">
                        <h3 class="text-lg font-medium text-light">Configuration Options</h3>
                        <p class="text-sm text-muted mt-1">Advanced settings and execution options</p>
                    </div>

                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Execution Options -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Execution Options</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-light text-sm">{{ formatOptions(task.options) }}</p>
                                </div>
                            </div>

                            <!-- Output Logging -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Output Logging</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-light text-sm font-mono">
                                        {{ task.options?.appendOutputTo || 'No output logging configured' }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Raw Options JSON -->
                        <div class="mt-6" v-if="task.options">
                            <label class="block text-sm font-medium text-light mb-2">Raw Configuration</label>
                            <div class="p-3 bg-white/5 rounded-lg">
                                <pre class="text-xs text-muted font-mono">{{ JSON.stringify(task.options, null, 2) }}</pre>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Task Metadata -->
                <div class="bg-dark-card shadow-xl border border-white/10 sm:rounded-xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-white/10">
                        <h3 class="text-lg font-medium text-light">Task Metadata</h3>
                        <p class="text-sm text-muted mt-1">Creation and modification timestamps</p>
                    </div>

                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <!-- Task ID -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Task ID</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-light">#{{ task.id }}</p>
                                </div>
                            </div>

                            <!-- Created At -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Created</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-light text-sm">{{ formatDateTime(task.created_at) }}</p>
                                </div>
                            </div>

                            <!-- Updated At -->
                            <div>
                                <label class="block text-sm font-medium text-light mb-2">Last Modified</label>
                                <div class="p-3 bg-white/5 rounded-lg">
                                    <p class="text-light text-sm">{{ formatDateTime(task.updated_at) }}</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Actions -->
                <div class="bg-dark-card shadow-xl border border-white/10 sm:rounded-xl overflow-hidden">
                    <div class="px-6 py-4 border-b border-white/10">
                        <h3 class="text-lg font-medium text-light">Quick Actions</h3>
                        <p class="text-sm text-muted mt-1">Common task management actions</p>
                    </div>

                    <div class="p-6">
                        <div class="flex flex-wrap gap-4">
                            <Link :href="route('scheduled-tasks.edit', task.id)">
                                <PrimaryButton>
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                    </svg>
                                    Edit Task
                                </PrimaryButton>
                            </Link>
                            
                            <button
                                @click="toggleEnabled"
                                :disabled="toggleForm.processing"
                                class="inline-flex items-center px-4 py-2 text-sm font-medium rounded-md transition-colors"
                                :class="task.is_enabled 
                                    ? 'bg-red-600 hover:bg-red-700 text-white' 
                                    : 'bg-green-600 hover:bg-green-700 text-white'"
                            >
                                <svg v-if="task.is_enabled" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <svg v-else class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h1m4 0h1m-6 4h.01M12 2a10 10 0 1010 10 10 10 0 00-10-10z" />
                                </svg>
                                {{ task.is_enabled ? 'Disable Task' : 'Enable Task' }}
                            </button>

                            <Link :href="route('scheduled-tasks.index')">
                                <SecondaryButton>
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                                    </svg>
                                    Back to Tasks
                                </SecondaryButton>
                            </Link>
                        </div>
                    </div>
                </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.text-light {
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.text-accent {
    color: var(--primary);
}

.bg-dark-card {
    background: var(--bg-card);
}
</style>