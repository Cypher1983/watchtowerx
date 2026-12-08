import { onMounted, onUnmounted } from 'vue';

// How often the alarm repeats while a system stays down unattended, and how
// often that is checked.
export const REPEAT_MS = 5 * 60 * 1000;
const CHECK_MS = 30 * 1000;

// Systems down with nobody on them: no one has acknowledged the outage.
export const unattended = (systems) => systems.filter((system) => system.is_online === false && !system.acknowledged_by);

// Whether the alarm is due: something is down unattended and the alarm last
// sounded REPEAT_MS ago or more (or not at all).
export const reminderDue = (systems, lastAt, now) => unattended(systems).length > 0 && (lastAt === null || now - lastAt >= REPEAT_MS);

/**
 * Sounds the outage alarm again every 5 minutes while a system is down and
 * nobody has acknowledged it. onRemind returns whether it made a sound
 * (false while sound is off), so a muted screen sounds as soon as it is on.
 * Call sounded() when the alarm plays for another reason, so the repeat
 * counts from then.
 */
export function useOutageReminder(systems, onRemind) {
    let lastAt = null;
    const sounded = () => { lastAt = Date.now(); };

    let timer = null;
    onMounted(() => {
        timer = setInterval(() => {
            if (unattended(systems()).length === 0) {
                lastAt = null;
            } else if (reminderDue(systems(), lastAt, Date.now()) && onRemind()) {
                sounded();
            }
        }, CHECK_MS);
    });
    onUnmounted(() => clearInterval(timer));

    return { sounded };
}
