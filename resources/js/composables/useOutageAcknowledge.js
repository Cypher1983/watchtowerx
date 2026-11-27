import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

/**
 * "I'm on it" for a site's current outage: whether the user may acknowledge,
 * which sites are being acknowledged right now, and the request itself.
 */
export function useOutageAcknowledge() {
    const page = usePage();
    const canAcknowledge = computed(() => page.props.auth?.user?.can?.acknowledgeOutages === true);
    const acknowledging = ref(new Set());

    function acknowledge(site) {
        acknowledging.value = new Set(acknowledging.value).add(site.id);
        router.post(route('monitored-sites.acknowledge', site.id), {}, {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => {
                const next = new Set(acknowledging.value);
                next.delete(site.id);
                acknowledging.value = next;
            },
        });
    }

    return { canAcknowledge, acknowledging, acknowledge };
}
