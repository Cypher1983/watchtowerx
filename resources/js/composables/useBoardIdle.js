import { onMounted, onUnmounted, ref, watch } from 'vue';

const MS_PER_MINUTE = 60 * 1000;
const CHECK_MS = 5000;

/**
 * Whether the board has been quiet long enough to step aside: calm (isCalm)
 * and nothing new (wake) for the given minutes. Off while minutes is empty.
 * It wakes the moment the board stops being calm, and on every wake() call,
 * say for a new timeline event or a click on the screen.
 */
export function useBoardIdle(minutes, isCalm) {
    const idle = ref(false);
    let lastActivity = Date.now();

    const wake = () => {
        lastActivity = Date.now();
        idle.value = false;
    };

    const check = () => {
        const limit = Number(minutes());
        if (!limit || limit <= 0 || !isCalm()) {
            wake();
            return;
        }
        idle.value = Date.now() - lastActivity >= limit * MS_PER_MINUTE;
    };

    // At once on a change, not at the next check: an outage must not wait.
    watch([minutes, isCalm], check);

    let timer = null;
    onMounted(() => { timer = setInterval(check, CHECK_MS); });
    onUnmounted(() => clearInterval(timer));

    return { idle, wake };
}
