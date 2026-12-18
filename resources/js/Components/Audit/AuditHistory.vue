<script setup>
import { Link } from '@inertiajs/vue3';
import AppBadge from '@/Components/AppBadge.vue';
import { useDateTime } from '@/composables/useDateTime.js';

// A record's recent audit entries (AuditHistoryService), newest first. On a
// role's page, entries of users who were given or lost the role are included.
const props = defineProps({
    entries: { type: Array, required: true },
    // The audit log's kind and id for this record, for the "whole log" link.
    subjectType: { type: String, required: true },
    subjectId: { type: Number, required: true },
    // How many entries the page is given at most, to say when there may be more.
    limit: { type: Number, default: 25 },
});

const { formatDateTime, formatRelative } = useDateTime();

const EVENT_TONES = { created: 'ok', deleted: 'error', 'force deleted': 'error', restored: 'info', updated: 'neutral' };

const show = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    if (Array.isArray(value)) return value.length ? value.join(', ') : '(none)';
    if (typeof value === 'object') return JSON.stringify(value);
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    return String(value);
};

// What a list change added and took away, rather than both whole lists.
const listDiff = (change) => {
    if (!Array.isArray(change.old) || !Array.isArray(change.new)) return null;
    return {
        added: change.new.filter((item) => !change.old.includes(item)),
        removed: change.old.filter((item) => !change.new.includes(item)),
    };
};
</script>

<template>
    <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
        <div class="flex flex-wrap items-baseline justify-between gap-2 mb-4">
            <h3 class="text-lg font-medium text-light">History</h3>
            <Link
                :href="route('audit-log.index', { type: subjectType, subject: subjectId })"
                class="text-sm text-(--text-accent) hover:underline"
            >Open in the audit log</Link>
        </div>

        <p v-if="!entries.length" class="text-sm text-muted">No changes recorded yet.</p>

        <ol v-else class="divide-y divide-(--border-primary)">
            <li v-for="entry in entries" :key="entry.id" class="py-3">
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <template v-if="entry.role_change">
                        <AppBadge :tone="entry.role_change === 'granted' ? 'ok' : 'neutral'" size="sm">
                            {{ entry.role_change === 'granted' ? 'Given' : 'Taken away' }}
                        </AppBadge>
                        <span class="text-light">
                            {{ entry.role_change === 'granted' ? 'to' : 'from' }}
                            <Link v-if="entry.subject_id" :href="route('users.show', entry.subject_id)" class="font-medium hover:underline">{{ entry.subject_label ?? 'a user' }}</Link>
                            <span v-else class="font-medium">{{ entry.subject_label ?? 'a user' }}</span>
                        </span>
                    </template>
                    <AppBadge v-else :tone="EVENT_TONES[entry.event] ?? 'neutral'" size="sm">{{ entry.event }}</AppBadge>
                    <span class="text-muted">by {{ entry.user_name ?? 'someone' }}</span>
                    <span class="text-xs text-muted ml-auto" :title="formatDateTime(entry.created_at)">{{ formatRelative(entry.created_at) }}</span>
                </div>

                <dl v-if="!entry.role_change && Object.keys(entry.changes).length" class="mt-2 space-y-1 text-xs">
                    <div v-for="(change, attribute) in entry.changes" :key="attribute" class="flex flex-wrap gap-x-2">
                        <dt class="text-muted">{{ attribute }}</dt>
                        <dd v-if="listDiff(change)" class="text-light">
                            <span v-if="listDiff(change).added.length">+ {{ listDiff(change).added.join(', ') }}</span>
                            <span v-if="listDiff(change).added.length && listDiff(change).removed.length"> · </span>
                            <span v-if="listDiff(change).removed.length">− {{ listDiff(change).removed.join(', ') }}</span>
                        </dd>
                        <dd v-else class="text-light break-all">{{ show(change.old) }} → {{ show(change.new) }}</dd>
                    </div>
                </dl>
            </li>
        </ol>

        <p v-if="entries.length >= limit" class="mt-3 text-xs text-muted">
            The latest {{ limit }} entries; the audit log has every one.
        </p>
    </div>
</template>
