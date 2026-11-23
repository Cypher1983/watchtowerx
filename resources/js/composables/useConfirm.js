import { reactive, readonly } from 'vue';

const DEFAULTS = { title: 'Are you sure?', message: '', confirmText: 'Confirm', cancelText: 'Cancel', type: 'danger' };

// One dialog for the whole app, rendered by ConfirmDialog in AuthenticatedLayout.
const state = reactive({ ...DEFAULTS, show: false });
let resolvePending = null;

const settle = (answer) => {
    state.show = false;
    resolvePending?.(answer);
    resolvePending = null;
};

/**
 * Drop-in replacement for window.confirm() that uses the app's styled dialog:
 *
 *     const { confirm } = useConfirm();
 *     if (!(await confirm({ title: 'Delete site', message: '…', confirmText: 'Delete' }))) return;
 *
 * Resolves true when confirmed, false when cancelled or dismissed.
 * Options: title, message, confirmText, cancelText, type ('danger' | 'warning' | 'info').
 */
export function useConfirm() {
    const confirm = (options = {}) => {
        // A new question cancels one still waiting for an answer.
        resolvePending?.(false);

        Object.assign(state, DEFAULTS, options, { show: true });

        return new Promise((resolve) => {
            resolvePending = resolve;
        });
    };

    return { confirm };
}

/** For ConfirmDialog only: the dialog's state and how to answer it. */
export function useConfirmDialog() {
    return {
        state: readonly(state),
        accept: () => settle(true),
        cancel: () => settle(false),
    };
}
