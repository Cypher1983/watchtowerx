<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import SidePanel from '@/Components/SidePanel.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import AlertsTabs from '@/Components/AlertsTabs.vue';
import IndexToolbar from '@/Components/Index/IndexToolbar.vue';
import EmptyState from '@/Components/Index/EmptyState.vue';
import Pagination from '@/Components/Pagination.vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { debounce } from '@/utils/debounce.js';
import { groupByDay } from '@/utils/groupByDay.js';
import { plainTelegramText } from '@/utils/telegramText.js';

const { formatDate, formatDateTime, formatRelative, formatTime } = useDateTime();

const props = defineProps({
    telegram: {
        type: Object,
        default: () => ({})
    },
    filters: {
        type: Object,
        default: () => ({})
    }
});

const filters = ref({
    search: props.filters.search || '',
    per_page: props.filters.per_page || 15
});

const clearSearch = () => {
    filters.value.search = '';
    updateFilters();
};

const updateFilters = debounce(() => {
    router.get(route('telegram-activity'), filters.value, {
        preserveState: true,
        preserveScroll: true
    });
}, 300);

// This page's messages, newest first, one list per day in the app timezone.
const days = computed(() => groupByDay(props.telegram.data ?? [], (activity) => activity.sent_at, formatDate));

// Messages are stored as sent (MarkdownV2); the list shows them as plain text, the
// first non-empty line as a headline and the rest clipped.
const lines = (activity) => plainTelegramText(activity.message_text).split('\n').map((line) => line.trim()).filter(Boolean);
const headline = (activity) => lines(activity)[0] ?? '(empty message)';
// Bullets dropped; a line ending in ":" runs on into the next with a space.
const rest = (activity) => lines(activity).slice(1)
    .map((line) => line.replace(/^[•*-]\s*/u, ''))
    .reduce((text, line) => (text === '' ? line : `${text}${text.endsWith(':') ? ' ' : ' · '}${line}`), '');

// ── Message panel ────────────────────────────────────────────────────────────

const COPIED_FOR_MS = 2000;

const selected = ref(null);
const copied = ref(false);

const openMessage = (activity) => {
    selected.value = activity;
    copied.value = false;
};
const closeMessage = () => { selected.value = null; };

const copyText = async () => {
    await navigator.clipboard.writeText(plainTelegramText(selected.value.message_text));
    copied.value = true;
    setTimeout(() => { copied.value = false; }, COPIED_FOR_MS);
};
</script>

<template>
    <Head title="Telegram Activity" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">Telegram Activity</h1>
                    <p class="text-sm text-muted mt-1">Recent Telegram notifications and activity</p>
                </div>
            </div>
            <AlertsTabs />
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <!-- Search and filters -->
                <IndexToolbar
                    v-model:search="filters.search"
                    search-placeholder="Search Telegram messages…"
                    search-label="Search Telegram messages"
                    :shown="telegram.data?.length ?? 0"
                    :total="telegram.total ?? 0"
                    noun="messages"
                    @update:search="updateFilters"
                >
                    <template #filters>
                        <select v-model="filters.per_page" aria-label="Messages per page" class="select-style" @change="updateFilters">
                            <option value="15">15 per page</option>
                            <option value="25">25 per page</option>
                            <option value="50">50 per page</option>
                            <option value="100">100 per page</option>
                        </select>
                    </template>
                </IndexToolbar>

                <!-- Messages, one list per day, newest first -->
                <div class="bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">
                    <div v-if="days.length" class="telegram-days">
                        <section v-for="day in days" :key="day.key" class="telegram-day" :aria-labelledby="`telegram-day-${day.key}`">
                            <h3 :id="`telegram-day-${day.key}`" class="telegram-day__title">{{ day.label }}</h3>
                            <ol class="telegram-day__list">
                                <li v-for="activity in day.items" :key="activity.id" class="telegram-item">
                                    <button
                                        type="button"
                                        class="telegram-row"
                                        :class="{ 'telegram-row--selected': selected?.id === activity.id }"
                                        @click="openMessage(activity)"
                                    >
                                        <time class="telegram-row__time" :datetime="activity.sent_at">{{ formatTime(activity.sent_at) }}</time>
                                        <span class="telegram-row__body">
                                            <span class="telegram-row__headline">{{ headline(activity) }}</span>
                                            <span v-if="rest(activity)" class="telegram-row__rest">{{ rest(activity) }}</span>
                                        </span>
                                    </button>
                                </li>
                            </ol>
                        </section>
                    </div>
                    <EmptyState
                        v-else
                        title="No Telegram activity found"
                        message="Telegram messages will appear here once notifications are sent."
                        :filtered="!!filters.search"
                        filtered-message="No messages match your search."
                        @clear="clearSearch"
                    >
                        <template #icon>
                            <svg class="h-12 w-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                            </svg>
                        </template>
                    </EmptyState>

                    <!-- Pagination -->
                    <Pagination
                        :links="telegram.links"
                        :from="telegram.from"
                        :to="telegram.to"
                        :total="telegram.total"
                    />
                </div>
            </div>
        </div>
        <SidePanel
            :open="selected !== null"
            :title="selected ? headline(selected) : ''"
            eyebrow="Telegram message"
            close-label="Close message"
            @close="closeMessage"
        >
            <template v-if="selected">
                <dl class="side-panel-facts">
                    <dt>Sent</dt>
                    <dd>
                        <time :datetime="selected.sent_at">{{ formatDateTime(selected.sent_at) }}</time>
                        <span class="telegram-panel__muted"> · {{ formatRelative(selected.sent_at) }}</span>
                    </dd>
                    <dt>Message</dt>
                    <dd>#{{ selected.id }}</dd>
                </dl>

                <section aria-labelledby="telegram-panel-text">
                    <h3 id="telegram-panel-text" class="side-panel-section">Message</h3>
                    <p class="telegram-panel__text">{{ plainTelegramText(selected.message_text) }}</p>
                </section>

                <details class="telegram-panel__raw">
                    <summary>As sent to Telegram (MarkdownV2)</summary>
                    <pre>{{ selected.message_text }}</pre>
                </details>
            </template>

            <template v-if="selected" #footer>
                <SecondaryButton @click="copyText">{{ copied ? 'Copied' : 'Copy text' }}</SecondaryButton>
                <SecondaryButton :href="route('telegram-activity.show', selected.id)">Open on its own page</SecondaryButton>
            </template>
        </SidePanel>
    </AuthenticatedLayout>
</template>

<style scoped>
.telegram-days {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
    padding: 1.25rem;
}

.telegram-day__title {
    margin: 0 0 0.5rem;
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.telegram-day__list {
    margin: 0;
    padding: 0;
    list-style: none;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
    overflow: hidden;
}

.telegram-item + .telegram-item {
    border-top: 1px solid var(--border-primary);
}

.telegram-row {
    display: grid;
    grid-template-columns: 4rem minmax(0, 1fr);
    gap: 0.5rem 1rem;
    align-items: baseline;
    width: 100%;
    padding: 0.75rem 1rem;
    background: none;
    border: 0;
    color: inherit;
    font: inherit;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
}

.telegram-row:hover,
.telegram-row--selected {
    background: var(--surface-subtle);
}

.telegram-row:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
}

.telegram-row__time {
    color: var(--text-muted);
    font-size: 0.8125rem;
    font-variant-numeric: tabular-nums;
}

.telegram-row__body {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
    min-width: 0;
    font-size: 0.875rem;
}

.telegram-row__headline {
    color: var(--text-primary);
    font-weight: 600;
    overflow-wrap: anywhere;
}

/* The rest of the message, cut to two lines; the full text is one click away. */
.telegram-row__rest {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    color: var(--text-secondary);
    overflow-wrap: anywhere;
}

.telegram-panel__muted {
    color: var(--text-muted);
}

.telegram-panel__text {
    margin: 0;
    color: var(--text-primary);
    font-size: 0.875rem;
    line-height: 1.6;
    white-space: pre-line;
    overflow-wrap: anywhere;
}

.telegram-panel__raw summary {
    color: var(--text-secondary);
    font-size: 0.8125rem;
    cursor: pointer;
}

.telegram-panel__raw pre {
    margin: 0.5rem 0 0;
    padding: 0.75rem;
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    background: var(--surface-subtle);
    color: var(--text-secondary);
    font-size: 0.75rem;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
}

.select-style {
    background: var(--bg-card);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 6px;
    padding: 6px 10px;
    color: var(--text-primary);
    font-size: 0.875rem;
    cursor: pointer;
    transition: border-color 0.2s ease;
    min-width: 120px;
}

.select-style:hover {
    border-color: rgba(255, 255, 255, 0.2);
}

.select-style:focus {
    outline: none;
    border-color: var(--text-accent);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--text-accent) 10%, transparent);
}
</style>
