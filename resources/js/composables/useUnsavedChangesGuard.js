import { onMounted, onUnmounted, watch } from 'vue';
import { router } from '@inertiajs/vue3';

const MESSAGE = 'You have unsaved changes. Leave this page and lose them?';

/**
 * Ask before leaving a form with unsaved changes: in-app links, Cancel, and
 * closing or reloading the tab. (The browser's back button cannot be stopped
 * reliably on Inertia pages.) The form's own submission is never blocked, and
 * after a successful save the saved values become the new baseline.
 *
 * A page with several forms (one per settings card) passes them all, so
 * leaving asks once, whichever of them has changes.
 *
 * @param {...import('@inertiajs/vue3').InertiaForm} forms Inertia useForm() forms
 */
export function useUnsavedChangesGuard(...forms) {
    const hasUnsavedChanges = () => forms.some((form) => form.isDirty && !form.processing);

    // A save that stays on the page (e.g. back()) leaves the form "dirty"
    // against its old defaults; make what was just saved the baseline.
    forms.forEach((form) => {
        watch(() => form.wasSuccessful, (saved) => {
            if (saved) form.defaults();
        });
    });

    const onBeforeUnload = (event) => {
        if (!hasUnsavedChanges()) return;
        event.preventDefault();
        event.returnValue = '';
    };

    let removeBeforeListener = null;

    onMounted(() => {
        window.addEventListener('beforeunload', onBeforeUnload);
        removeBeforeListener = router.on('before', (event) => {
            const visit = event.detail.visit;
            // Submissions (this form's or any other non-GET) and partial reloads are not leaving.
            if (visit.method !== 'get' || visit.only?.length || visit.prefetch) return;
            if (hasUnsavedChanges() && !window.confirm(MESSAGE)) {
                event.preventDefault();
            }
        });
    });

    onUnmounted(() => {
        window.removeEventListener('beforeunload', onBeforeUnload);
        removeBeforeListener?.();
    });
}
