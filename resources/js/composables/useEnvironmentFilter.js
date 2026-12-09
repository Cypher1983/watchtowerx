import { onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

// The environments a page can show; values are the ?env= values the server reads
// (App\Enums\Environment::fromQuery).
export const ENVIRONMENTS = [
    { value: 'all', label: 'All environments' },
    { value: 'production', label: 'Production' },
    { value: 'staging', label: 'Staging' },
    { value: 'development', label: 'Development' },
];
export const DEFAULT_ENV = 'production';

const VALUES = ENVIRONMENTS.map((env) => env.value);
// One choice for every page, remembered in this browser.
const STORAGE_KEY = 'watchtowerx.env';

const fromAddress = () => {
    const value = new URLSearchParams(window.location.search).get('env');
    return VALUES.includes(value) ? value : null;
};

const stored = () => {
    try {
        const value = window.localStorage.getItem(STORAGE_KEY);
        return VALUES.includes(value) ? value : null;
    } catch {
        return null;
    }
};

const remember = (value) => {
    try {
        window.localStorage.setItem(STORAGE_KEY, value);
    } catch {
        // Private mode or storage off: the address still carries the choice.
    }
};

// Through Inertia, which keeps its own copy of the address and would put back
// one changed behind its back.
const writeAddress = (value) => {
    const url = new URL(window.location.href);
    value === DEFAULT_ENV ? url.searchParams.delete('env') : url.searchParams.set('env', value);
    router.replace({ url: `${url.pathname}${url.search}${url.hash}`, preserveState: true, preserveScroll: true });
};

// The environment the page should show: the address, else the last choice, else production.
export const currentEnvironment = () => fromAddress() ?? stored() ?? DEFAULT_ENV;

// Whether an env_type (any case, may be null) belongs to the chosen environment.
export const matchesEnvironment = (envType, env) => env === 'all' || (envType ?? '').toLowerCase() === env;

/**
 * The page's environment filter. It starts from the address or the last
 * choice, keeps the address in step (?env=, left out for production) and
 * remembers each change for every page. A page whose data the server filters
 * passes onChange to reload; it is also called once at the start when the
 * remembered choice differs from what the server was asked for.
 */
export function useEnvironmentFilter({ onChange } = {}) {
    const asked = fromAddress() ?? DEFAULT_ENV;
    const env = ref(currentEnvironment());

    watch(env, (value) => {
        remember(value);
        writeAddress(value);
        onChange?.(value);
    });

    // After mounting: Inertia sets the address itself while the page starts.
    if (env.value !== asked) {
        onMounted(() => {
            writeAddress(env.value);
            onChange?.(env.value);
        });
    }

    return {
        env,
        matches: (envType) => matchesEnvironment(envType, env.value),
    };
}
