<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppBadge from '@/Components/AppBadge.vue';
import { useDateTime } from '@/composables/useDateTime.js';

// Outage emails to this ISP, newest first (IspNotificationHistoryService).
// Drafts opened in someone's mail app from the Email ISP link (whether they
// were then sent is not known), and emails WatchTowerX sent itself.
const props = defineProps({
    notifications: { type: Object, required: true },
    ispId: { type: Number, required: true },
    // Who may edit the ISP may note its reference (ticket number) on an email.
    canEdit: { type: Boolean, default: false },
});

// The reference being typed per email, and which one is saving.
const references = reactive({});
const saving = reactive({});
const editing = reactive({});
const startEditing = (item) => {
    references[item.id] = item.reference ?? '';
    editing[item.id] = true;
};
const saveReference = (item) => {
    if (saving[item.id]) return;
    saving[item.id] = true;
    router.patch(route('isps.notifications.reference', [props.ispId, item.id]), { reference: references[item.id] || null }, {
        preserveScroll: true,
        onSuccess: () => { editing[item.id] = false; },
        onFinish: () => { saving[item.id] = false; },
    });
};

const { formatDateTime } = useDateTime();

const STATUSES = {
    drafted: { label: 'Draft opened', tone: 'info' },
    queued: { label: 'Queued', tone: 'info' },
    sending: { label: 'Sending', tone: 'info' },
    sent: { label: 'Sent', tone: 'ok' },
    failed: { label: 'Failed', tone: 'error' },
};
const statusOf = (item) => STATUSES[item.status] ?? { label: item.status, tone: 'neutral' };
</script>

<template>
    <section aria-labelledby="isp-notifications" class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
        <h2 id="isp-notifications" class="text-lg font-medium text-light mb-1">Outage emails</h2>
        <p class="text-sm text-muted mb-4">
            {{ notifications.this_month }} this month, {{ notifications.total }} in all.
            <template v-if="notifications.total > notifications.items.length">The newest {{ notifications.items.length }} are shown.</template>
        </p>

        <ol v-if="notifications.items.length" class="notice-list">
            <li v-for="item in notifications.items" :key="item.id" class="notice">
                <div class="notice__head">
                    <AppBadge :tone="statusOf(item).tone" size="sm">{{ statusOf(item).label }}</AppBadge>
                    <span v-if="item.site" class="notice__subject">
                        <Link v-if="!item.site.deleted" :href="route('monitored-sites.show', item.site.id)">{{ item.site.name }}</Link>
                        <span v-else>{{ item.site.name }} (deleted)</span>
                    </span>
                    <span v-else-if="item.sites.length" class="notice__subject">
                        <template v-if="item.server">{{ item.server }}: </template>
                        <template v-for="(site, i) in item.sites" :key="site.id">
                            <template v-if="i">, </template>
                            <Link v-if="!site.deleted" :href="route('monitored-sites.show', site.id)">{{ site.name }}</Link>
                            <span v-else>{{ site.name }} (deleted)</span>
                        </template>
                    </span>
                    <span v-else-if="item.server" class="notice__subject">{{ item.server }}</span>
                    <time class="notice__when" :datetime="item.created_at">{{ formatDateTime(item.created_at) }}</time>
                </div>

                <p class="notice__line">
                    {{ item.channel_label }}<template v-if="item.sent_by"> for {{ item.sent_by }}</template>,
                    to {{ item.to_email }}<template v-if="item.cc.length">, CC {{ item.cc.join(', ') }}</template>.
                </p>
                <p v-if="item.outage_started_at" class="notice__line">
                    About the outage that began <time :datetime="item.outage_started_at">{{ formatDateTime(item.outage_started_at) }}</time>.
                </p>
                <form v-if="editing[item.id]" class="notice__reference" @submit.prevent="saveReference(item)">
                    <label :for="`isp-reference-${item.id}`">ISP reference</label>
                    <input :id="`isp-reference-${item.id}`" v-model="references[item.id]" type="text" maxlength="100" />
                    <button type="submit" :disabled="saving[item.id]">{{ saving[item.id] ? 'Saving…' : 'Save' }}</button>
                    <button type="button" @click="editing[item.id] = false">Cancel</button>
                </form>
                <p v-else-if="item.reference || canEdit" class="notice__line">
                    <template v-if="item.reference">ISP reference: {{ item.reference }}</template>
                    <button v-if="canEdit" type="button" class="notice__link" @click="startEditing(item)">
                        {{ item.reference ? 'Change' : 'Add the ISP reference' }}
                    </button>
                </p>
                <p v-if="item.recovery_sent_at" class="notice__line">Recovery sent {{ formatDateTime(item.recovery_sent_at) }}.</p>
                <p v-if="item.error" class="notice__error">{{ item.error }}</p>

                <details v-if="item.body" class="notice__body">
                    <summary>{{ item.subject }}</summary>
                    <pre>{{ item.body }}</pre>
                </details>
            </li>
        </ol>
        <p v-else class="text-sm text-muted">
            No outage email yet. Down alerts in Telegram carry an Email ISP link for sites on this ISP; opening it is recorded here.
        </p>
    </section>
</template>

<style scoped>
.notice-list {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.notice {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
    padding: 0.75rem;
    border: 1px solid var(--border-secondary);
    border-radius: 8px;
    background: color-mix(in srgb, var(--surface-subtle) 40%, transparent);
    font-size: 0.875rem;
}

.notice__head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.75rem;
}

.notice__subject a {
    color: var(--text-accent);
}

.notice__subject a:hover {
    text-decoration: underline;
}

.notice__when,
.notice__line {
    margin: 0;
    color: var(--text-secondary);
    overflow-wrap: anywhere;
}

.notice__link {
    margin-left: 0.5rem;
    padding: 0;
    border: 0;
    background: none;
    color: var(--text-accent);
    font: inherit;
    cursor: pointer;
}

.notice__link:hover {
    text-decoration: underline;
}

.notice__reference {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
    color: var(--text-secondary);
}

.notice__reference input {
    min-width: 12rem;
    padding: 0.25rem 0.5rem;
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    background: var(--bg-card);
    color: var(--text-primary);
    font: inherit;
}

.notice__reference button {
    padding: 0.25rem 0.75rem;
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    background: var(--bg-card);
    color: var(--text-primary);
    font: inherit;
    cursor: pointer;
}

.notice__error {
    margin: 0;
    color: var(--status-error);
    overflow-wrap: anywhere;
}

.notice__body summary {
    cursor: pointer;
    color: var(--text-secondary);
}

.notice__body pre {
    margin: 0.5rem 0 0;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-family: inherit;
    color: var(--text-secondary);
}
</style>
