import { ref, onMounted, onUnmounted } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';

const TICK_MS = 30 * 1000;
const MS_PER_MINUTE = 60 * 1000;
const MINUTES_PER_HOUR = 60;
const MINUTES_PER_DAY = 24 * MINUTES_PER_HOUR;

/**
 * How long a site has been down: "for 18 min", "for 2 h 5 min" or "since 25 Nov 2026".
 * Re-reads the clock every 30 seconds while the component is mounted, so the
 * duration keeps counting without a page refresh.
 */
export function useDownDuration() {
    const { formatDate } = useDateTime();
    const now = ref(Date.now());
    let timer = null;

    onMounted(() => {
        timer = setInterval(() => { now.value = Date.now(); }, TICK_MS);
    });
    onUnmounted(() => clearInterval(timer));

    function downFor(since) {
        if (!since) return null;
        const minutes = Math.max(0, Math.floor((now.value - new Date(since).getTime()) / MS_PER_MINUTE));
        if (minutes < 1) return 'just now';
        if (minutes < MINUTES_PER_HOUR) return `for ${minutes} min`;
        if (minutes < MINUTES_PER_DAY) {
            const rest = minutes % MINUTES_PER_HOUR;

            return `for ${Math.floor(minutes / MINUTES_PER_HOUR)} h${rest ? ` ${rest} min` : ''}`;
        }

        return `since ${formatDate(since)}`;
    }

    return { downFor };
}
