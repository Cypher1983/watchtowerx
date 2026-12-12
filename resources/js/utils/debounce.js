/**
 * Wait until calls stop for `wait` milliseconds, then run `func` once with
 * the last call's arguments (e.g. search as you type without a request per key).
 *
 * @template {(...args: any[]) => void} F
 * @param {F} func
 * @param {number} wait milliseconds
 * @returns {(...args: Parameters<F>) => void}
 */
export function debounce(func, wait) {
    let timeout;

    return (...args) => {
        clearTimeout(timeout);
        timeout = setTimeout(() => func(...args), wait);
    };
}
