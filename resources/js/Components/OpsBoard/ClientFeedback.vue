<script setup>
import { useDateTime } from '@/composables/useDateTime.js';

defineProps({
    // { items, fetched_at, error }; undefined while the deferred prop loads.
    feedback: { type: Object, default: null },
    application: { type: String, default: '' },
});

const MAX_RATING = 5;
const LOW_RATING = 2;

const { formatRelative, formatDateTime } = useDateTime();

const tone = (rating) => (rating <= LOW_RATING ? 'low' : rating >= 4 ? 'high' : 'mid');
</script>

<template>
    <section class="ops-feedback" aria-labelledby="ops-feedback-heading">
        <h2 id="ops-feedback-heading" class="ops-feedback__heading">
            Latest client feedback
            <span class="text-muted">· {{ application || 'all systems' }}</span>
        </h2>

        <p v-if="!feedback" class="text-sm text-muted" role="status">Loading feedback from Resolv…</p>

        <template v-else>
            <p v-if="feedback.error" class="ops-feedback__error" role="status">
                Feedback could not be loaded: {{ feedback.error }}
                <template v-if="feedback.fetched_at">Showing what Resolv returned {{ formatRelative(feedback.fetched_at) }}.</template>
            </p>

            <ul v-if="feedback.items.length" class="ops-feedback__list">
                <li
                    v-for="item in feedback.items"
                    :key="item.reference_id"
                    class="ops-feedback__item"
                    :class="`ops-feedback__item--${tone(item.rating)}`"
                >
                    <p class="ops-feedback__head">
                        <span
                            class="ops-feedback__stars"
                            :class="`ops-feedback__stars--${tone(item.rating)}`"
                            role="img"
                            :aria-label="`Rated ${item.rating} out of ${MAX_RATING}`"
                        >
                            <span v-for="star in MAX_RATING" :key="star" aria-hidden="true">{{ star <= item.rating ? '★' : '☆' }}</span>
                        </span>
                        <time
                            :datetime="item.submitted_at"
                            :title="formatDateTime(item.submitted_at)"
                            class="text-muted"
                        >{{ formatRelative(item.submitted_at) }}</time>
                    </p>

                    <p v-if="item.comment" class="ops-feedback__comment">“{{ item.comment }}”</p>
                    <p v-else class="ops-feedback__comment text-muted">No comment left.</p>

                    <p class="ops-feedback__meta">
                        <a
                            v-if="item.url"
                            :href="item.url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="ops-feedback__ticket"
                        >{{ item.reference_id }}<span class="sr-only"> (opens in Resolv)</span></a>
                        <span v-else>{{ item.reference_id }}</span>
                        <span class="ops-feedback__subject" :title="item.subject">{{ item.subject }}</span>
                    </p>
                    <p class="ops-feedback__meta text-muted">
                        {{ [item.customer?.name, item.application?.name].filter(Boolean).join(' · ') || '—' }}
                    </p>
                </li>
            </ul>
            <p v-else-if="!feedback.error" class="text-sm text-muted">No client feedback yet.</p>
        </template>
    </section>
</template>

<style scoped>
.ops-feedback {
    padding: 1rem;
    border-radius: 10px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.ops-feedback__heading { margin: 0 0 0.75rem; color: var(--text-primary); font-size: 0.9375rem; font-weight: 600; }

.ops-feedback__error {
    margin: 0 0 0.75rem;
    padding: 0.5rem 0.75rem;
    border-radius: 8px;
    border: 1px solid color-mix(in srgb, var(--status-warning) 55%, transparent);
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--text-primary);
    font-size: 0.8125rem;
}

.ops-feedback__list {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 18rem), 1fr));
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.ops-feedback__item {
    display: flex;
    flex-direction: column;
    gap: 0.375rem;
    min-width: 0;
    padding: 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--border-secondary);
}

.ops-feedback__item--low {
    border-color: color-mix(in srgb, var(--status-error) 55%, transparent);
    background: color-mix(in srgb, var(--status-error) 6%, transparent);
}

.ops-feedback__head {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    gap: 0.5rem;
    margin: 0;
    font-size: 0.8125rem;
}

.ops-feedback__stars { font-size: 1rem; letter-spacing: 0.05em; line-height: 1; }
.ops-feedback__stars--high { color: var(--status-success); }
.ops-feedback__stars--mid { color: var(--status-warning); }
.ops-feedback__stars--low { color: var(--status-error); }

.ops-feedback__comment {
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    margin: 0;
    overflow: hidden;
    color: var(--text-primary);
    font-size: 0.875rem;
    overflow-wrap: anywhere;
}

.ops-feedback__meta {
    display: flex;
    gap: 0.5rem;
    min-width: 0;
    margin: 0;
    color: var(--text-secondary);
    font-size: 0.75rem;
}

.ops-feedback__ticket {
    flex: none;
    color: var(--text-accent);
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
}

.ops-feedback__ticket:hover { text-decoration: underline; }
.ops-feedback__subject { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.text-muted { color: var(--text-muted); }
</style>
