<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

defineProps({
    allowedCommands: {
        type: Array,
        required: true
    }
});

const form = useForm({
    task_name: '',
    command: '',
    cron_expression: '*/5 * * * *',
    is_enabled: true,
    options: {
        withoutOverlapping: true,
        runInBackground: false,
        appendOutputTo: ''
    }
});

const submit = () => {
    form.post(route('scheduled-tasks.store'));
};

const cronExamples = [
    { expression: '*/5 * * * *', description: 'Every 5 minutes' },
    { expression: '0 * * * *', description: 'Every hour' },
    { expression: '0 0 * * *', description: 'Every day at midnight' },
    { expression: '0 0 * * 0', description: 'Every Sunday at midnight' },
    { expression: '0 9 * * 1-5', description: 'Every weekday at 9 AM' }
];
</script>

<template>
    <Head title="Create Scheduled Task" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Create Scheduled Task</h2>
                    <p class="text-sm text-muted mt-1">Set up a new automated background task</p>
                </div>
                <Link :href="route('scheduled-tasks.index')">
                    <SecondaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        Back
                    </SecondaryButton>
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Form Section -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <form @submit.prevent="submit" class="space-y-6">
                        <!-- Task Name -->
                        <div>
                            <InputLabel for="task_name" value="Task Name" />
                            <TextInput
                                id="task_name"
                                v-model="form.task_name"
                                type="text"
                                class="mt-1 block w-full"
                                placeholder="e.g., Monitor URLs"
                                required
                            />
                            <div v-if="form.errors.task_name" class="text-red-400 text-sm mt-1">
                                {{ form.errors.task_name }}
                            </div>
                        </div>

                        <!-- Command -->
                        <div>
                            <InputLabel for="command" value="Artisan Command" />
                            <select
                                id="command"
                                v-model="form.command"
                                class="mt-1 block w-full font-mono rounded-md border border-white/10 bg-dark-card text-light text-sm px-3 py-2 focus:border-primary focus:ring-1 focus:ring-primary"
                                required
                            >
                                <option value="" disabled>Select a command…</option>
                                <option v-for="cmd in allowedCommands" :key="cmd" :value="cmd">{{ cmd }}</option>
                            </select>
                            <p class="text-xs text-muted mt-1">Only approved Artisan commands can be scheduled</p>
                            <div v-if="form.errors.command" class="text-red-400 text-sm mt-1">
                                {{ form.errors.command }}
                            </div>
                        </div>

                        <!-- Cron Expression -->
                        <div>
                            <InputLabel for="cron_expression" value="Cron Expression" />
                            <TextInput
                                id="cron_expression"
                                v-model="form.cron_expression"
                                type="text"
                                class="mt-1 block w-full font-mono"
                                placeholder="*/5 * * * *"
                                required
                            />
                            <div class="mt-2">
                                <p class="text-xs text-muted mb-2">Common examples:</p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                                    <div v-for="example in cronExamples" :key="example.expression" 
                                         class="flex items-center justify-between p-2 bg-white/5 rounded-sm text-xs">
                                        <code class="text-accent">{{ example.expression }}</code>
                                        <span class="text-muted">{{ example.description }}</span>
                                    </div>
                                </div>
                            </div>
                            <div v-if="form.errors.cron_expression" class="text-red-400 text-sm mt-1">
                                {{ form.errors.cron_expression }}
                            </div>
                        </div>

                        <!-- Options -->
                        <div class="space-y-4">
                            <h4 class="text-sm font-medium text-light">Task Options</h4>
                            
                            <!-- Is Enabled -->
                            <div class="flex items-center space-x-3">
                                <Checkbox
                                    id="is_enabled"
                                    v-model:checked="form.is_enabled"
                                />
                                <InputLabel for="is_enabled" value="Enable this task" class="cursor-pointer" />
                            </div>

                            <!-- Without Overlapping -->
                            <div class="flex items-center space-x-3">
                                <Checkbox
                                    id="without_overlapping"
                                    v-model:checked="form.options.withoutOverlapping"
                                />
                                <div class="flex-1">
                                    <InputLabel for="without_overlapping" value="Prevent overlapping executions" class="cursor-pointer" />
                                    <p class="text-xs text-muted">Prevents the task from running if the previous execution is still running</p>
                                </div>
                            </div>

                            <!-- Run in Background -->
                            <div class="flex items-center space-x-3">
                                <Checkbox
                                    id="run_background"
                                    v-model:checked="form.options.runInBackground"
                                />
                                <div class="flex-1">
                                    <InputLabel for="run_background" value="Run in background" class="cursor-pointer" />
                                    <p class="text-xs text-muted">Run the task in the background without blocking other tasks</p>
                                </div>
                            </div>

                            <!-- Output Log File -->
                            <div>
                                <InputLabel for="output_log" value="Output Log File (Optional)" />
                                <TextInput
                                    id="output_log"
                                    v-model="form.options.appendOutputTo"
                                    type="text"
                                    class="mt-1 block w-full font-mono"
                                    placeholder="task.log"
                                />
                                <p class="text-xs text-muted mt-1">File name in storage/logs to append task output to, e.g. monitor.log</p>
                            </div>
                        </div>

                            <!-- Submit Button -->
                            <div class="flex items-center justify-end space-x-4 pt-6 border-t border-white/10">
                                <Link :href="route('scheduled-tasks.index')">
                                    <SecondaryButton type="button">Cancel</SecondaryButton>
                                </Link>
                                <PrimaryButton type="submit" :disabled="form.processing">
                                    <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    {{ form.processing ? 'Creating...' : 'Create Task' }}
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>

                    <!-- Help Section -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <h3 class="text-lg font-medium text-light mb-4">Task Information</h3>
                        <div class="space-y-4 text-sm text-muted">
                            <div>
                                <h4 class="font-medium text-light mb-2">Scheduled Task Monitoring</h4>
                                <p>Scheduled tasks run automated commands at specific intervals. They help maintain your application by performing routine operations like monitoring, cleanup, and data processing.</p>
                            </div>
                            <div>
                                <h4 class="font-medium text-light mb-2">Cron Expression Format</h4>
                                <p class="mb-2">Cron expressions use 5 fields: minute, hour, day of month, month, day of week.</p>
                                <ul class="list-disc list-inside space-y-1">
                                    <li><code class="text-accent">*</code> - Any value</li>
                                    <li><code class="text-accent">*/5</code> - Every 5 units</li>
                                    <li><code class="text-accent">1,3,5</code> - Specific values</li>
                                    <li><code class="text-accent">1-5</code> - Range of values</li>
                                </ul>
                            </div>
                            <div>
                                <h4 class="font-medium text-light mb-2">Task Options</h4>
                                <ul class="list-disc list-inside space-y-1">
                                    <li><strong>Without Overlapping:</strong> Prevents multiple instances running simultaneously</li>
                                    <li><strong>Run in Background:</strong> Allows other tasks to run concurrently</li>
                                    <li><strong>Output Logging:</strong> Saves command output to a log file</li>
                                </ul>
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