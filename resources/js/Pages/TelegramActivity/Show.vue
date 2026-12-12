<script setup>
import { ref } from 'vue';
import PageHeader from '@/Components/PageHeader.vue';
import AppBadge from '@/Components/AppBadge.vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { telegramStatus } from '@/utils/telegramStatus.js';

const { formatDateTime } = useDateTime();

const props = defineProps({
    activity: Object,
    // May this user send a failed or held message again.
    canResend: { type: Boolean, default: false },
});

const resending = ref(false);

// Queued; the new send shows in the log once it has gone, and the toast says so.
const resend = () => {
    router.post(route('telegram-activity.resend', props.activity.id), {}, {
        preserveScroll: true,
        onStart: () => { resending.value = true; },
        onFinish: () => { resending.value = false; },
    });
};

const formatDate = (dateString) => formatDateTime(dateString, {}, 'Never');
</script>

<template>
    <Head title="Telegram Activity Details" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Telegram Activity Details" subtitle="View detailed information about this Telegram notification">
                <template #actions>
                    <SecondaryButton v-if="canResend && activity.can_resend" :disabled="resending" @click="resend">
                        {{ resending ? 'Queuing…' : 'Resend' }}
                    </SecondaryButton>
                    <SecondaryButton :href="route('telegram-activity')">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        Back
                    </SecondaryButton>
                </template>
            </PageHeader>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Activity Details Card -->
                <div class="bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">
                    <div class="px-6 py-5 border-b border-(--border-primary)">
                        <h3 class="text-lg font-medium text-light">Telegram Message Details</h3>
                        <p class="text-sm text-muted mt-1">Information about this Telegram notification</p>
                    </div>

                    <div class="px-6 py-5">
                        <dl class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Message ID -->
                            <div>
                                <dt class="text-sm font-medium text-muted mb-2">Message ID</dt>
                                <dd class="text-sm text-light font-mono bg-gray-800/50 px-3 py-2 rounded-sm border border-(--border-primary)">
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

                            <div>
                                <dt class="text-sm font-medium text-muted mb-2">Status</dt>
                                <dd class="text-sm text-light flex flex-wrap items-center gap-2">
                                    <AppBadge :tone="telegramStatus(activity.status).tone">{{ telegramStatus(activity.status).label }}</AppBadge>
                                    <span class="text-xs text-muted">{{ telegramStatus(activity.status).hint }}</span>
                                    <AppBadge v-if="activity.kind === 'photo'">Screenshot</AppBadge>
                                </dd>
                            </div>

                            <div>
                                <dt class="text-sm font-medium text-muted mb-2">Channel</dt>
                                <dd class="text-sm text-light">
                                    {{ activity.channel ?? 'None named' }}
                                    <span v-if="activity.telegram_message_id" class="text-xs text-muted"> · Telegram ID {{ activity.telegram_message_id }}</span>
                                    <span v-if="activity.resend_of_id" class="text-xs text-muted">
                                        · Resend of <a :href="route('telegram-activity.show', activity.resend_of_id)" class="text-(--text-accent)">#{{ activity.resend_of_id }}</a>
                                    </span>
                                </dd>
                            </div>

                            <div v-if="activity.error" class="md:col-span-2">
                                <dt class="text-sm font-medium text-muted mb-2">{{ activity.status === 'held' ? 'Why it was held' : 'Why it failed' }}</dt>
                                <dd
                                    class="text-sm whitespace-pre-wrap wrap-break-word"
                                    :class="activity.status === 'held' ? 'text-(--status-warning)' : 'text-(--status-error)'"
                                >{{ activity.error }}</dd>
                            </div>

                            <!-- Message Content -->
                            <div class="md:col-span-2">
                                <dt class="text-sm font-medium text-muted mb-2">Message Content</dt>
                                <dd class="text-sm text-light">
                                    <div class="bg-gray-800/50 border border-(--border-primary) rounded-lg p-4">
                                        <div class="whitespace-pre-wrap wrap-break-word leading-relaxed">{{ activity.message_text }}</div>
                                    </div>
                                </dd>
                            </div>

                            <!-- Raw Timestamp -->
                            <div class="md:col-span-2">
                                <dt class="text-sm font-medium text-muted mb-2">Raw Timestamp</dt>
                                <dd class="text-sm text-light font-mono bg-gray-800/50 px-3 py-2 rounded-sm border border-(--border-primary)">
                                    {{ activity.sent_at }}
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>

                <!-- Message Statistics Card -->
                <div class="mt-6 bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">
                    <div class="px-6 py-5 border-b border-(--border-primary)">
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

