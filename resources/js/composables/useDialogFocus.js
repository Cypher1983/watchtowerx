import { nextTick, watch } from 'vue';

const FOCUSABLE = [
    'a[href]',
    'button:not([disabled])',
    'input:not([disabled]):not([type="hidden"])',
    'select:not([disabled])',
    'textarea:not([disabled])',
    '[tabindex]:not([tabindex="-1"])',
].join(', ');

/**
 * Keyboard behaviour for a hand-built dialog or slide-over panel:
 * - on open, focus moves to its first field (else its first control);
 * - Tab and Shift+Tab cycle inside it instead of reaching the page behind;
 * - Escape closes it;
 * - on close, focus returns to whatever opened it.
 *
 * Pair it with role="dialog", aria-modal="true" and aria-labelledby on the panel.
 *
 * @param {import('vue').Ref<HTMLElement|null>} panelRef  the dialog element
 * @param {() => boolean} isOpen                           whether it is open
 * @param {() => void} close                               closes it
 */
export function useDialogFocus(panelRef, isOpen, close) {
    let opener = null;

    const focusables = () => (panelRef.value
        ? [...panelRef.value.querySelectorAll(FOCUSABLE)].filter((el) => el.getClientRects().length > 0)
        : []);

    const onKeydown = (event) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            return;
        }
        if (event.key !== 'Tab') return;

        const items = focusables();
        if (items.length === 0) {
            event.preventDefault();
            return;
        }
        const first = items[0];
        const last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    };

    watch(isOpen, async (open, wasOpen) => {
        if (open && !wasOpen) {
            opener = document.activeElement;
            await nextTick();
            panelRef.value?.addEventListener('keydown', onKeydown);
            const items = focusables();
            (items.find((el) => el.matches('input, select, textarea')) ?? items[0])?.focus();
        } else if (!open && wasOpen) {
            if (opener?.isConnected) opener.focus();
            opener = null;
        }
    });
}
