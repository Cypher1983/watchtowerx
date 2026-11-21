<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime } = useDateTime();

const props = defineProps({
    activity: Object,
});

const formatDate = (dateString) => formatDateTime(dateString, {}, 'Never');
</script>

<template>
    <Head title="Telegram Activity Details" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Telegram Activity Details</h2>
                    <p class="text-sm text-muted mt-1">View detailed information about this Telegram notification</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('telegram-activity')">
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
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Activity Details Card -->
                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="px-6 py-5 border-b border-white/10">
                        <h3 class="text-lg font-medium text-light">Telegram Message Details</h3>
                        <p class="text-sm text-muted mt-1">Information about this Telegram notification</p>
                    </div>

                    <div class="px-6 py-5">
                        <dl class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Message ID -->
                            <div>
                                <dt class="text-sm font-medium text-muted mb-2">Message ID</dt>
                                <dd class="text-sm text-light font-mono bg-gray-800/50 px-3 py-2 rounded-sm border border-white/10">
                                    #{{ activity.id }}
                                </dd>
                            </div>

                            <!-- Sent At -->
                            <div>
                                <dt class="text-sm font-medium text-muted mb-2">Sent At</dt>
                                <dd class="text-sm text-light">
                                    <div class="space-y-1">
                                        <div>{{ activity.formatted_sent_at }}</div>
                                        <div class="text-xs text-muted">({{ activity.time_ago }})</div>
                                    </div>
                                </dd>
                            </div>

                            <!-- Message Content -->
                            <div class="md:col-span-2">
                                <dt class="text-sm font-medium text-muted mb-2">Message Content</dt>
                                <dd class="text-sm text-light">
                                    <div class="bg-gray-800/50 border border-white/10 rounded-lg p-4">
                                        <div class="whitespace-pre-wrap wrap-break-word leading-relaxed">{{ activity.message_text }}</div>
                                    </div>
                                </dd>
                            </div>

                            <!-- Raw Timestamp -->
                            <div class="md:col-span-2">
                                <dt class="text-sm font-medium text-muted mb-2">Raw Timestamp</dt>
                                <dd class="text-sm text-light font-mono bg-gray-800/50 px-3 py-2 rounded-sm border border-white/10">
                                    {{ activity.sent_at }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <!-- Message Statistics Card -->
                <div class="mt-6 bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="px-6 py-5 border-b border-white/10">
                        <h3 class="text-lg font-medium text-light">Message Statistics</h3>
                        <p class="text-sm text-muted mt-1">Basic information about this message</p>
                    </div>

                    <div class="px-6 py-5">
                        <dl class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <!-- Character Count -->
                            <div class="text-center">
                                <dt class="text-sm font-medium text-muted mb-2">Character Count</dt>
                                <dd class="text-2xl font-bold text-blue-400">
                                    {{ activity.message_text.length }}
                                </dd>
                            </div>

                            <!-- Word Count -->
                            <div class="text-center">
                                <dt class="text-sm font-medium text-muted mb-2">Word Count</dt>
                                <dd class="text-2xl font-bold text-green-400">
                                    {{ activity.message_text.split(/\s+/).filter(word => word.length > 0).length }}
                                </dd>
                            </div>

                            <!-- Line Count -->
                            <div class="text-center">
                                <dt class="text-sm font-medium text-muted mb-2">Line Count</dt>
                                <dd class="text-2xl font-bold text-yellow-400">
                                    {{ activity.message_text.split('\n').length }}
                                </dd>
                            </div>
                        </dl>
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

.bg-dark-card {
    background: var(--bg-card);
}
</style>