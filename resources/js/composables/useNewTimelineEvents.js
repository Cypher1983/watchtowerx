import { watch } from 'vue';

// GitHub syncs every 5 minutes and Resolv's events are cached, so an event can
// reach the board minutes after it happened; anything older is not news.
const MAX_AGE_MS = 15 * 60 * 1000;

const keyOf = (event) => `${event.type}|${event.at}|${event.title}`;
const isRecent = (at) => Date.now() - new Date(at).getTime() <= MAX_AGE_MS;

/**
 * Calls onNew with the timeline events that arrived since the last reload.
 * The first timeline only marks what is already there, so opening the board
 * announces nothing; and an event older than 15 minutes never counts, as
 * older events can come back into the list (say when Resolv's drop out).
 */
export function useNewTimelineEvents(timeline, onNew) {
    // Seen events (key => when it happened); null until the first timeline.
    let seen = null;

    watch(timeline, (current) => {
        if (!current?.events) return;
        const fresh = seen === null
            ? []
            : current.events.filter((event) => isRecent(event.at) && !seen.has(keyOf(event)));

        seen ??= new Map();
        current.events.forEach((event) => seen.set(keyOf(event), event.at));
        // Too old to count again, so no need to remember.
        seen.forEach((at, key) => { if (!isRecent(at)) seen.delete(key); });

        if (fresh.length) onNew(fresh);
    }, { immediate: true });
}
