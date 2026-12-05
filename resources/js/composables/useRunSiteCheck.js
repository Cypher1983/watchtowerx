import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

/**
 * "Run check now" for a site checked over HTTP: whether the user may run
 * checks, which sites are being checked right now, and the request itself.
 * Whether a given site can be checked is the caller's to say.
 */
export function useRunSiteCheck() {
    const page = usePage();
    const canRunChecks = computed(() => page.props.auth?.user?.can?.runSiteChecks === true);
    const checking = ref(new Set());

    function runCheck(site) {
        checking.value = new Set(checking.value).add(site.id);
        router.post(route('monitored-sites.check', site.id), {}, {
            preserveScroll: true,
            onFinish: () => {
                const next = new Set(checking.value);
                next.delete(site.id);
                checking.value = next;
            },
        });
    }

    return { canRunChecks, checking, runCheck };
}
