<script setup>
import PageHeader from '@/Components/PageHeader.vue';
import AppTabs from '@/Components/AppTabs.vue';
import IspNotificationsPanel from '@/Components/Isp/IspNotificationsPanel.vue';
import { computed, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import DailyStatusStrip from '@/Components/Dashboard/DailyStatusStrip.vue';
import DailyStatusLegend from '@/Components/Dashboard/DailyStatusLegend.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime } = useDateTime();

const props = defineProps({
    isp: {
        type: Object,
        required: true
    },
    // Whether the user may note an ISP reference on its outage emails.
    canEditNotifications: { type: Boolean, default: false },
    // Outage emails to this ISP (IspNotificationHistoryService).
    notifications: {
        type: Object,
        default: () => ({ items: [], total: 0, this_month: 0 }),
    },
    // Sites this ISP carries, down first.
    sites: {
        type: Array,
        default: () => []
    },
    // { [siteId]: [{ date, state, uptime }] }; arrives after the page.
    dailyStatus: {
        type: Object,
        default: null
    }
});

const siteStatus = (site) => {
    if (!site.is_active) return { label: 'Paused', tone: 'muted' };
    return site.is_online === false ? { label: 'Down', tone: 'down' } : { label: 'Up', tone: 'up' };
};

// "Who to call": support first, since that is who you ring during an outage.
const departments = computed(() => [
    { key: 'support', label: 'Support', email: props.isp.support_email, phone: props.isp.support_phone, first: true },
    { key: 'sales', label: 'Sales', email: props.isp.sales_email, phone: props.isp.sales_phone },
    { key: 'info', label: 'Info', email: props.isp.info_email, phone: props.isp.info_phone },
].filter((dept) => dept.email || dept.phone));

// Who to call first, since that is why this page is opened during an outage;
// Sites counts the down ones in red when there are any.
const downSites = computed(() => props.sites.filter((site) => site.is_active && site.is_online === false).length);
const tabs = computed(() => [
    ...(departments.value.length ? [{ key: 'contacts', label: 'Who to call' }] : []),
    downSites.value
        ? { key: 'sites', label: 'Sites', count: downSites.value, countTone: 'error', countLabel: 'down' }
        : { key: 'sites', label: 'Sites', count: props.sites.length },
    { key: 'notifications', label: 'Outage emails', count: props.notifications.total },
    { key: 'details', label: 'Details' },
]);
const tab = ref(departments.value.length ? 'contacts' : 'sites');

// tel: links should not carry spaces or brackets.
const telHref = (phone) => `tel:${String(phone).replace(/[^\d+]/g, '')}`;
</script>

<template>
    <Head :title="`${isp.name} Details`" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader subtitle="Internet Service Provider Details">
                <template #title>{{ isp.name }}</template>
                <template #actions>
                    <SecondaryButton :href="route('isps.edit', isp.id)">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                        </svg>
                        Edit ISP
                    </SecondaryButton>
                    <SecondaryButton :href="route('isps.index')">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        Back to ISPs
                    </SecondaryButton>
                </template>
            </PageHeader>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Main Information -->
                    <div class="lg:col-span-2">
                        <AppTabs v-model="tab" :tabs="tabs" label="ISP" sync-hash>
                            <template #contacts>
                                <!-- Who to call: the reason this page is opened during an outage -->
                                <section v-if="departments.length" aria-labelledby="isp-who-to-call" class="space-y-3">
                                    <h2 id="isp-who-to-call" class="text-lg font-medium text-light">Who to call</h2>
                                    <ul class="who-to-call">
                                        <li v-for="dept in departments" :key="dept.key" class="who-card" :class="{ 'who-card--first': dept.first }">
                                            <div class="who-card__head">
                                                <h3 class="who-card__name">{{ dept.label }}</h3>
                                                <span v-if="dept.first" class="who-card__tag">Call first</span>
                                            </div>
                                            <a v-if="dept.phone" :href="telHref(dept.phone)" class="who-card__link who-card__phone">
                                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z" /></svg>
                                                <span><span class="sr-only">Call {{ dept.label }}: </span>{{ dept.phone }}</span>
                                            </a>
                                            <a v-if="dept.email" :href="`mailto:${dept.email}`" class="who-card__link">
                                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" /></svg>
                                                <span><span class="sr-only">Email {{ dept.label }}: </span>{{ dept.email }}</span>
                                            </a>
                                        </li>
                                    </ul>
                                    <p v-if="isp.cc_emails?.length" class="text-sm text-muted">
                                        CC on outage emails:
                                        <template v-for="(email, index) in isp.cc_emails" :key="email">
                                            <a :href="`mailto:${email}`" class="text-light hover:underline">{{ email }}</a><span v-if="index < isp.cc_emails.length - 1">, </span>
                                        </template>
                                    </p>
                                </section>
                            </template>
                            <template #sites>
                                <!-- Sites on this ISP: is it one site, or the network? -->
                                <section aria-labelledby="isp-sites" class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                                    <h2 id="isp-sites" class="text-lg font-medium text-light mb-4">Sites on this ISP ({{ sites.length }})</h2>
                                    <p v-if="!sites.length" class="text-sm text-muted">No monitored sites use this ISP.</p>
                                    <ul v-else class="isp-sites">
                                        <li v-for="site in sites" :key="site.id" class="isp-site">
                                            <span class="isp-site__status" :class="`isp-site__status--${siteStatus(site).tone}`">{{ siteStatus(site).label }}</span>
                                            <span class="isp-site__name">
                                                <Link :href="route('monitored-sites.show', site.id)">{{ site.name }}</Link>
                                                <span class="isp-site__env">{{ site.env_type ?? '' }}</span>
                                            </span>
                                            <DailyStatusStrip :days="dailyStatus ? (dailyStatus[site.id] ?? []) : null" />
                                        </li>
                                    </ul>
                                    <DailyStatusLegend v-if="sites.length" />
                                </section>
                            </template>
                            <template #notifications>
                                <IspNotificationsPanel :notifications="notifications" :isp-id="isp.id" :can-edit="canEditNotifications" />
                            </template>
                            <template #details>
                                <div class="space-y-6">
                                    <!-- Basic Information Card -->
                                    <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                                        <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                            </svg>
                                            Basic Information
                                        </h3>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                            <div class="space-y-4">
                                                <div>
                                                    <p class="block text-sm font-medium text-muted">ISP Name</p>
                                                    <p class="text-light text-lg font-medium">{{ isp.name }}</p>
                                                </div>
                                                <div>
                                                    <p class="block text-sm font-medium text-muted">Code</p>
                                                    <p class="text-light">{{ isp.code }}</p>
                                                </div>
                                                <div>
                                                    <p class="block text-sm font-medium text-muted">Country</p>
                                                    <p class="text-light">{{ isp.country_display }}</p>
                                                </div>
                                                <div>
                                                    <p class="block text-sm font-medium text-muted">Status</p>
                                                    <span
                                                        class="inline-flex px-3 py-1 text-sm font-medium rounded-full border"
                                                        :class="isp.is_active ? 'bg-green-400/10 text-green-400 border-green-400/20' : 'bg-red-400/10 text-red-400 border-red-400/20'"
                                                    >
                                                        {{ isp.is_active ? 'Active' : 'Inactive' }}
                                                    </span>
                                                </div>
                                            </div>
                                            <div class="space-y-4">
                                                <div v-if="isp.website">
                                                    <p class="block text-sm font-medium text-muted">Website</p>
                                                    <p class="text-light">
                                                        <a :href="isp.website" target="_blank" rel="noopener noreferrer" class="text-primary hover:text-primary-light underline">
                                                            {{ isp.website.replace(/^https?:\/\//, '') }}
                                                        </a>
                                                    </p>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div v-if="isp.notes" class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                                        <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                            </svg>
                                            Notes
                                        </h3>
                                        <p class="text-light whitespace-pre-wrap">{{ isp.notes }}</p>
                                    </div>
                                </div>
                            </template>
                        </AppTabs>
                    </div>

                    <!-- Sidebar -->
                    <div class="space-y-6">
                        <!-- Quick Actions Card -->
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                            <h3 class="text-lg font-medium text-light mb-4">Quick Actions</h3>
                            <div class="space-y-3">
                                <SecondaryButton :href="route('isps.edit', isp.id)" class="w-full justify-start">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                    </svg>
                                    Edit ISP
                                </SecondaryButton>

                                <SecondaryButton v-if="!isp.deleted_at" class="w-full justify-start" @click="toggleActive">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="isp.is_active ? 'M13 10V3L4 14h7v7l9-11h-7z' : 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'"></path>
                                    </svg>
                                    {{ isp.is_active ? 'Deactivate' : 'Activate' }} ISP
                                </SecondaryButton>
                            </div>
                        </div>

                        <!-- Contact Information Card -->
                        <div v-if="isp.website" class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                            <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                                Contact Information
                            </h3>
                            <div class="space-y-3">
                                <div v-if="isp.website" class="flex items-center">
                                    <svg class="w-4 h-4 mr-3 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                                    </svg>
                                    <div>
                                        <p class="text-xs text-muted uppercase tracking-wide">Website</p>
                                        <a :href="isp.website" target="_blank" rel="noopener noreferrer" class="text-light hover:text-primary underline">
                                            {{ isp.website.replace(/^https?:\/\//, '') }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Metadata Card -->
                        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                            <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                Metadata
                            </h3>
                            <div class="space-y-3 text-sm">
                                <div class="flex justify-between">
                                    <span class="text-muted">Created</span>
                                    <span class="text-light">{{ formatDateTime(isp.created_at) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-muted">Last Updated</span>
                                    <span class="text-light">{{ formatDateTime(isp.updated_at) }}</span>
                                </div>
                                <div v-if="isp.deleted_at" class="flex justify-between">
                                    <span class="text-muted">Deleted</span>
                                    <span class="text-red-400">{{ formatDateTime(isp.deleted_at) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script>
import { router } from '@inertiajs/vue3';

export default {
    methods: {
        toggleActive() {
            router.patch(route('isps.toggle-active', this.isp.id));
        }
    }
}
</script>

<style scoped>
.isp-sites {
    margin: 0;
    padding: 0;
    list-style: none;
}

.isp-site {
    display: grid;
    grid-template-columns: 4.5rem minmax(0, 1fr) minmax(9rem, 1.2fr);
    gap: 0.75rem 1rem;
    align-items: center;
    padding: 0.625rem 0;
    border-top: 1px solid var(--border-primary);
}

.isp-site:first-child {
    border-top: 0;
}

.isp-site__status {
    justify-self: start;
    padding: 1px 8px;
    border-radius: 999px;
    border: 1px solid currentColor;
    font-size: 0.6875rem;
    font-weight: 700;
    text-transform: uppercase;
}

.isp-site__status--up { color: var(--status-success); }
.isp-site__status--down { color: var(--status-error); }
.isp-site__status--muted { color: var(--text-secondary); }

.isp-site__name {
    display: flex;
    flex-direction: column;
    min-width: 0;
    font-size: 0.875rem;
}

.isp-site__name a {
    color: var(--text-primary);
    font-weight: 600;
    overflow-wrap: anywhere;
}

.isp-site__name a:hover {
    text-decoration: underline;
}

.isp-site__env {
    color: var(--text-muted);
    font-size: 0.75rem;
}

@media (max-width: 640px) {
    .isp-site {
        grid-template-columns: 4.5rem minmax(0, 1fr);
    }

    .isp-site :deep(.status-strip) {
        grid-column: 1 / -1;
    }
}
.who-to-call {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr));
    gap: 0.75rem;
    margin: 0;
    padding: 0;
    list-style: none;
}

.who-card {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    padding: 1rem 1.125rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.who-card--first {
    border-color: color-mix(in srgb, var(--text-accent) 55%, transparent);
}

.who-card__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.who-card__name {
    margin: 0;
    font-size: 0.9375rem;
    font-weight: 600;
    color: var(--text-primary);
}

.who-card__tag {
    color: var(--text-accent);
    font-size: 0.75rem;
    font-weight: 600;
}

/* Big enough to tap on a phone. */
.who-card__link {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.25rem;
    color: var(--text-primary);
    font-size: 0.875rem;
    overflow-wrap: anywhere;
}

.who-card__link:hover,
.who-card__link:focus-visible {
    color: var(--text-accent);
    text-decoration: underline;
}

.who-card__phone {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 0.9375rem;
}

</style>
