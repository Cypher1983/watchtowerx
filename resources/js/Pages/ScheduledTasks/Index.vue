<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Inertia } from '@inertiajs/inertia';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import TextInput from '@/Components/TextInput.vue';

const props = defineProps({
    tasks: {
        type: Array,
        default: () => []
    }
});

const search = ref('');
const showDeleteModal = ref(false);
const taskToDelete = ref(null);

const filteredTasks = computed(() => {
    if (!search.value) return props.tasks;
    
    return props.tasks.filter(task =>
        task.task_name.toLowerCase().includes(search.value.toLowerCase()) ||
        task.command.toLowerCase().includes(search.value.toLowerCase())
    );
});

const openDeleteModal = (task) => {
    taskToDelete.value = task;
    showDeleteModal.value = true;
};

const closeDeleteModal = () => {
    showDeleteModal.value = false;
    taskToDelete.value = null;
};

const deleteTask = () => {
    if (taskToDelete.value) {
        router.delete(route('scheduled-tasks.destroy', taskToDelete.value.id), {
            onSuccess: () => closeDeleteModal(),
        });
    }
};

const toggleEnabled = (task) => {
    router.patch(route('scheduled-tasks.toggle-enabled', task.id));
};

const getStatusBadgeColor = (isEnabled) => {
    return isEnabled 
        ? 'bg-green-400/10 text-green-400 border-green-400/20' 
        : 'bg-red-400/10 text-red-400 border-red-400/20';
};

const getStatusText = (isEnabled) => {
    return isEnabled ? 'Enabled' : 'Disabled';
};

const showExecuteModal = ref(false);
const executeLoading = ref(false);
const executeOutput = ref(null);
const executeTaskName = ref('');

async function executeTask(task) {
    showExecuteModal.value = true;
    executeLoading.value = true;
    executeOutput.value = null;
    executeTaskName.value = task.task_name;
    try {
        const response = await fetch(route('scheduled-tasks.execute', task.id), {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.getAttribute('content'),
                'Accept': 'application/json',
            },
        });
        const data = await response.json();
        executeOutput.value = data.output || (data.success ? 'Task executed successfully.' : 'No output.');
    } catch (e) {
        executeOutput.value = 'An error occurred while executing the task.';
    } finally {
        executeLoading.value = false;
    }
}

function closeExecuteModal() {
    showExecuteModal.value = false;
    executeOutput.value = null;
    executeTaskName.value = '';
}
</script>

<template>
    <Head title="Scheduled Tasks" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Scheduled Tasks</h2>
                    <p class="text-sm text-muted mt-1">Manage your automated background tasks</p>
                </div>
                <Link :href="route('scheduled-tasks.create')">
                    <PrimaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                        </svg>
                        Create Task
                    </PrimaryButton>
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <!-- Search and filters -->
                <div class="mb-6">
                    <div class="bg-dark-card rounded-lg p-4 border border-white/10">
                        <div class="flex flex-col sm:flex-row gap-4">
                            <div class="flex-1">
                                <TextInput
                                    v-model="search"
                                    placeholder="Search tasks..."
                                    class="w-full"
                                />
                            </div>
                            <div class="flex items-center text-sm text-muted">
                                {{ filteredTasks.length }} of {{ tasks.length }} tasks
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tasks table -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Task
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Schedule
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Status
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Last Updated
                                    </th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">
                                        Enabled
                                    </th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">
                                        Actions
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="task in filteredTasks" :key="task.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-6 py-4">
                                        <div>
                                            <div class="text-sm font-medium text-light">{{ task.task_name }}</div>
                                            <div class="text-sm text-muted font-mono">{{ task.command }}</div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-light font-mono">{{ task.cron_expression }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span 
                                            class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                            :class="getStatusBadgeColor(task.is_enabled)"
                                        >
                                            {{ getStatusText(task.is_enabled) }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <span class="text-sm text-muted">{{ task.updated_at ? new Date(task.updated_at).toLocaleString() : 'Never' }}</span>
                                    </td>
                                    <td class="px-6 py-4">
                                        <button
                                            @click="toggleEnabled(task)"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 focus:ring-offset-dark"
                                            :class="task.is_enabled ? 'bg-primary' : 'bg-gray-600'"
                                        >
                                            <span
                                                class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform"
                                                :class="task.is_enabled ? 'translate-x-6' : 'translate-x-1'"
                                            />
                                        </button>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex items-center justify-end space-x-2">
                                            <!-- Play/Execute button -->
                                            <button
                                                class="p-2 rounded bg-primary/10 border border-primary/20 text-primary hover:bg-primary/20 transition"
                                                :title="'Execute Task'"
                                                @click="executeTask(task)"
                                            >
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 3v18l15-9-15-9z" />
                                                </svg>
                                            </button>
                                            <!-- View button styled like execute -->
                                            <Link :href="route('scheduled-tasks.show', task.id)">
                                                <button
                                                    class="p-2 rounded bg-blue-400/10 border border-blue-400/20 text-blue-400 hover:bg-blue-400/20 transition"
                                                    :title="'View Task'"
                                                >
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                    </svg>
                                                </button>
                                            </Link>
                                            <!-- Edit button styled like execute -->
                                            <Link :href="route('scheduled-tasks.edit', task.id)">
                                                <button
                                                    class="p-2 rounded bg-yellow-400/10 border border-yellow-400/20 text-yellow-400 hover:bg-yellow-400/20 transition"
                                                    :title="'Edit Task'"
                                                >
                                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                    </svg>
                                                </button>
                                            </Link>
                                            <!-- Delete button styled like execute -->
                                            <button
                                                class="p-2 rounded bg-red-400/10 border border-red-400/20 text-red-400 hover:bg-red-400/20 transition"
                                                :title="'Delete Task'"
                                                @click="openDeleteModal(task)"
                                            >
                                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="filteredTasks.length === 0">
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <div class="text-muted">
                                            <svg class="mx-auto h-12 w-12 mb-4 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            <p class="text-lg font-medium mb-2">No tasks found</p>
                                            <p class="text-sm">
                                                {{ search ? 'No tasks match your search criteria.' : 'Get started by creating your first scheduled task.' }}
                                            </p>
                                            <Link v-if="!search" :href="route('scheduled-tasks.create')" class="mt-4 inline-block">
                                                <PrimaryButton>Create Your First Task</PrimaryButton>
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

        <!-- Execute Task Modal -->
        <Modal :show="showExecuteModal" @close="closeExecuteModal">
            <div class="p-6 min-w-[320px] max-w-[90vw]">
                <div class="flex items-center mb-4">
                    <svg v-if="executeLoading" class="animate-spin h-6 w-6 text-primary mr-3" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                    <h3 class="text-base font-semibold leading-6 text-light">
                        {{ executeLoading ? 'Executing' : 'Task Output' }}: <span class="font-normal">{{ executeTaskName }}</span>
                    </h3>
                </div>
                <div v-if="executeLoading" class="text-muted text-center py-8">
                    Running task, please wait...
                </div>
                <div v-else class="bg-dark-card border border-white/10 rounded p-4 max-h-72 overflow-auto text-xs font-mono text-light whitespace-pre-wrap">
                    {{ executeOutput }}
                </div>
                <div class="mt-6 flex justify-end">
                    <PrimaryButton @click="closeExecuteModal">Close</PrimaryButton>
                </div>
            </div>
        </Modal>

        <!-- Delete Confirmation Modal -->
        <Modal :show="showDeleteModal" @close="closeDeleteModal">
            <div class="p-6">
                <div class="flex items-center">
                    <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
                        <svg class="h-6 w-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L3.732 16.5c-.77.833.192 2.5 1.732 2.5z"></path>
                        </svg>
                    </div>
                    <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
                        <h3 class="text-base font-semibold leading-6 text-light">Delete Scheduled Task</h3>
                        <div class="mt-2">
                            <p class="text-sm text-muted">
                                Are you sure you want to delete "<span class="font-medium">{{ taskToDelete?.task_name }}</span>"?
                                This action cannot be undone and the task will no longer run automatically.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="mt-5 sm:mt-4 sm:flex sm:flex-row-reverse">
                    <DangerButton @click="deleteTask" class="w-full sm:ml-3 sm:w-auto">
                        Delete Task
                    </DangerButton>
                    <SecondaryButton @click="closeDeleteModal" class="mt-3 w-full sm:mt-0 sm:w-auto">
                        Cancel
                    </SecondaryButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>

<style scoped>
.text-light {
    color: #e6eef6;
}

.text-muted {
    color: #9aa4b2;
}

.bg-dark-card {
    background: #0b1220;
}
</style>