<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import SignalBadges from '@/Components/SignalBadges.vue';
import OutageTicketActions from '@/Components/Resolv/OutageTicketActions.vue';
import { useMonitoringFormatters } from '@/composables/useMonitoringFormatters.js';
import { useDateTime } from '@/composables/useDateTime.js';
import { useDownDuration } from '@/composables/useDownDuration.js';
import { useOutageAcknowledge } from '@/composables/useOutageAcknowledge.js';
import { useRunSiteCheck } from '@/composables/useRunSiteCheck.js';

// The site page's header: where you are, what state the site is in, the
// outage with its Acknowledge button, and links to what the site hangs off:
// its server, ISP, open outage ticket and repository.
const props = defineProps({
    site: { type: Object, required: true },
});

// Asks the page to open its Outage tickets tab, from a ticket that failed.
const emit = defineEmits(['show-tickets']);

const page = usePage();
const { getEnvBadgeColor } = useMonitoringFormatters();
const { formatDateTime, formatTime } = useDateTime();
const { downFor } = useDownDuration();
const { canAcknowledge, acknowledging, acknowledge } = useOutageAcknowledge();

const canEdit = computed(() => page.props.auth?.user?.can?.manageMonitoredSites === true);

// "Run check now": only for sites checked over HTTP, and people allowed to.
const { canRunChecks, checking: checkingSites, runCheck: runSiteCheck } = useRunSiteCheck();
const canRunCheck = computed(() => canRunChecks.value
    && props.site.is_active && props.site.http_checks_enabled && props.site.type === 'Website');
const checking = computed(() => checkingSites.value.has(props.site.id));
const runCheck = () => runSiteCheck(props.site);

// Paused (monitoring off) wins over Up/Down, which may be stale then.
const status = computed(() => {
    if (!props.site.is_active) return { label: 'Paused', tone: 'muted' };
    if (props.site.is_online === false) return { label: 'Down', tone: 'down' };

    return { label: 'Up', tone: 'up' };
});
const isDown = computed(() => status.value.tone === 'down');

// The outage's Resolv ticket, to assign or re-prioritise, for those who may
// change tickets. Resolv is only asked once the section is opened.
const managingTicket = ref(false);
const canManageTicket = computed(() => isDown.value
    && page.props.auth?.user?.can?.manageResolvTickets === true
    && !!props.site.open_ticket?.reference_id);

// Open ticket: for an alerted outage with no Resolv ticket (site.can_open_ticket).
// The server queues it; the page reloads with the ticket "Opening…".
const openingTicket = ref(false);
const openTicket = () => {
    if (openingTicket.value) return;
    openingTicket.value = true;
    router.post(route('monitored-sites.resolv-ticket.open', props.site.id), {}, {
        preserveScroll: true,
        onFinish: () => { openingTicket.value = false; },
    });
};

// Notify ISP: the outage email WatchTowerX sends itself (site.isp_email, only
// for those who may edit the site, while it is down and sending is on).
const ISP_EMAIL_STATES = {
    queued: 'being sent',
    sending: 'being sent',
    sent: 'sent',
};
const notifyingIsp = ref(false);
const sendingIspEmail = ref(false);
const ispEmailSent = computed(() => props.site.isp_email?.sent ?? null);
const sendIspEmail = () => {
    if (sendingIspEmail.value) return;
    sendingIspEmail.value = true;
    router.post(route('monitored-sites.isp-email.send', props.site.id), {}, {
        preserveScroll: true,
        onSuccess: () => { notifyingIsp.value = false; },
        onFinish: () => { sendingIspEmail.value = false; },
    });
};

// Each only when the site has one and the user may open where it leads.
const can = computed(() => page.props.auth?.user?.can ?? {});
const related = computed(() => {
    const links = [];
    if (props.site.server && can.value.viewServers) {
        links.push({ key: 'server', label: 'Server', text: props.site.server.name, href: route('servers.show', props.site.server.id) });
    }
    if (props.site.isp && can.value.viewIsps) {
        links.push({ key: 'isp', label: 'ISP', text: props.site.isp.name, href: route('isps.show', props.site.isp.id) });
    }
    const ticket = props.site.open_ticket;
    if (ticket?.ticket_url) {
        links.push({ key: 'ticket', label: 'Ticket', text: ticket.reference_id ?? 'Open in Resolv', href: ticket.ticket_url, external: true });
    } else if (ticket?.status === 'failed') {
        links.push({ key: 'ticket', label: 'Ticket', text: 'Failed to open', action: () => emit('show-tickets'), tone: 'error' });
    } else if (ticket?.status === 'pending' || openingTicket.value) {
        links.push({ key: 'ticket', label: 'Ticket', text: 'Opening…' });
    } else if (!ticket && props.site.can_open_ticket) {
        links.push({ key: 'ticket', label: 'Ticket', text: 'Open ticket', action: openTicket });
    }
    if (props.site.github_repository && can.value.viewRepos) {
        links.push({ key: 'repo', label: 'Repo', text: props.site.github_repository.full_name, href: route('repos.index', { site: props.site.id }) });
    }
    return links;
});
</script>

<template>
    <div class="site-header">
        <nav aria-label="Breadcrumb" class="site-header__crumbs">
            <Link :href="route('monitored-sites.index')">Sites</Link>
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ site.name }}</span>
        </nav>

        <div class="site-header__row">
            <div class="site-header__main">
                <div class="site-header__title-row">
                    <h1 class="site-header__title">{{ site.name }}</h1>
                    <span class="site-header__status" :class="`site-header__status--${status.tone}`">{{ status.label }}</span>
                    <SignalBadges :down-sources="site.down_sources || []" :beacon-pending="site.beacon_pending" />
                </div>
                <div class="site-header__meta">
                    <span
                        class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                        :class="getEnvBadgeColor(site.env_type ?? 'Unknown')"
                    >{{ site.env_type ?? 'Unknown' }}</span>
                    <a v-if="site.url" :href="site.url" target="_blank" rel="noopener noreferrer" class="site-header__url">{{ site.url }}</a>
                </div>

                <ul v-if="related.length" class="site-header__related" aria-label="Related">
                    <li v-for="link in related" :key="link.key">
                        <span class="site-header__related-label">{{ link.label }}</span>
                        <a v-if="link.external" :href="link.href" target="_blank" rel="noopener noreferrer">{{ link.text }}<span class="sr-only"> (opens in a new tab)</span></a>
                        <button v-else-if="link.action" type="button" class="site-header__related-action" :class="`site-header__related-action--${link.tone}`" @click="link.action">{{ link.text }}</button>
                        <Link v-else-if="link.href" :href="link.href">{{ link.text }}</Link>
                        <span v-else class="site-header__related-text">{{ link.text }}</span>
                    </li>
                </ul>

                <!-- The outage, and who is on it. -->
                <div v-if="isDown" class="site-header__outage">
                    <span v-if="site.last_downtime_at" :title="`Down since ${formatDateTime(site.last_downtime_at)}`">Down {{ downFor(site.last_downtime_at) }}</span>
                    <span v-if="site.outage_acknowledged" class="site-header__acked">
                        Acknowledged{{ site.outage_acknowledged_by_name ? ` by ${site.outage_acknowledged_by_name}` : '' }} · {{ formatTime(site.outage_acknowledged_at) }}
                    </span>
                    <button
                        v-else-if="canAcknowledge"
                        type="button"
                        class="site-header__ack"
                        :disabled="acknowledging.has(site.id)"
                        @click="acknowledge(site)"
                    >
                        {{ acknowledging.has(site.id) ? 'Acknowledging…' : 'Acknowledge' }}
                    </button>
                    <button
                        v-if="canManageTicket"
                        type="button"
                        class="site-header__ticket-toggle"
                        :aria-expanded="managingTicket"
                        aria-controls="site-header-ticket"
                        @click="managingTicket = !managingTicket"
                    >
                        {{ managingTicket ? 'Hide ticket' : 'Manage ticket' }}
                    </button>
                    <span v-if="ispEmailSent" class="site-header__acked">
                        ISP email {{ ISP_EMAIL_STATES[ispEmailSent.status] ?? ispEmailSent.status }} · {{ formatTime(ispEmailSent.at) }}
                    </span>
                    <button
                        v-else-if="site.isp_email"
                        type="button"
                        class="site-header__ticket-toggle"
                        :aria-expanded="notifyingIsp"
                        aria-controls="site-header-isp-email"
                        @click="notifyingIsp = !notifyingIsp"
                    >
                        {{ notifyingIsp ? 'Cancel' : 'Notify ISP' }}
                    </button>
                </div>
                <section
                    v-if="site.isp_email && !ispEmailSent && notifyingIsp"
                    id="site-header-isp-email"
                    class="site-header__isp-email"
                    aria-label="Outage email to the ISP"
                >
                    <p
                        v-if="site.isp_email.hint"
                        class="site-header__isp-hint"
                        :class="`site-header__isp-hint--${site.isp_email.hint.kind}`"
                    >
                        {{ site.isp_email.hint.text }}
                    </p>
                    <dl>
                        <dt>To</dt><dd>{{ site.isp_email.to }}</dd>
                        <template v-if="site.isp_email.cc.length"><dt>CC</dt><dd>{{ site.isp_email.cc.join(', ') }}</dd></template>
                        <dt>Subject</dt><dd>{{ site.isp_email.subject }}</dd>
                    </dl>
                    <pre>{{ site.isp_email.body }}</pre>
                    <button type="button" class="site-header__ack" :disabled="sendingIspEmail" @click="sendIspEmail">
                        {{ sendingIspEmail ? 'Sending…' : 'Send email' }}
                    </button>
                </section>
                <div v-if="canManageTicket && managingTicket" id="site-header-ticket" class="site-header__ticket">
                    <OutageTicketActions :reference="site.open_ticket.reference_id" :url="site.open_ticket.ticket_url" />
                </div>
            </div>

            <div class="site-header__side">
                <slot name="meta" />
                <button v-if="canRunCheck" type="button" class="site-header__check" :disabled="checking" @click="runCheck">
                    {{ checking ? 'Checking…' : 'Run check now' }}
                </button>
                <Link v-if="canEdit" :href="route('monitored-sites.edit', site.id)" class="site-header__edit">Edit site</Link>
            </div>
        </div>
    </div>
</template>

<style scoped>
.site-header {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.site-header__crumbs {
    display: flex;
    gap: 0.5rem;
    color: var(--text-secondary);
    font-size: 0.8125rem;
}

.site-header__crumbs a {
    color: var(--text-accent);
}

.site-header__row {
    display: flex;
    flex-wrap: wrap;
    justify-content: space-between;
    align-items: flex-start;
    gap: 1rem;
}

.site-header__main {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
    min-width: 0;
}

.site-header__title-row,
.site-header__meta,
.site-header__outage {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.75rem;
}

.site-header__title {
    margin: 0;
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.site-header__status {
    padding: 2px 10px;
    border: 1px solid currentColor;
    border-radius: 9999px;
    font-size: 0.75rem;
    font-weight: 700;
    text-transform: uppercase;
}

.site-header__status--up {
    color: var(--status-success);
}

.site-header__status--down {
    color: var(--status-error);
}

.site-header__status--muted {
    color: var(--text-secondary);
}

.site-header__meta {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.site-header__url {
    overflow-wrap: anywhere;
}

.site-header__url:hover {
    text-decoration: underline;
}

.site-header__related {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem 1.25rem;
    margin: 0;
    padding: 0;
    list-style: none;
    font-size: 0.875rem;
}

.site-header__related li {
    display: flex;
    gap: 0.375rem;
    min-width: 0;
}

.site-header__related-label {
    color: var(--text-secondary);
}

.site-header__related a {
    color: var(--text-accent);
    overflow-wrap: anywhere;
}

.site-header__related a:hover {
    text-decoration: underline;
}

.site-header__related-text {
    color: var(--text-primary);
}

.site-header__related-action {
    padding: 0;
    border: 0;
    background: none;
    color: var(--text-accent);
    font: inherit;
    cursor: pointer;
}

.site-header__related-action--error {
    color: var(--status-error);
}

.site-header__related-action:hover {
    text-decoration: underline;
}

.site-header__related-action:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.site-header__outage {
    color: var(--status-error);
    font-size: 0.875rem;
    font-weight: 600;
}

.site-header__acked {
    color: var(--text-secondary);
    font-weight: 400;
    font-style: italic;
}

/* White on the darker danger shade passes AA in every theme. */
.site-header__ack {
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border: 0;
    border-radius: 8px;
    background: var(--btn-danger-hover);
    color: #ffffff;
    font: inherit;
    font-size: 0.8125rem;
    font-weight: 600;
}

.site-header__ticket-toggle {
    min-height: 2.25rem;
    padding: 0 0.875rem;
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    background: var(--bg-card);
    color: var(--text-primary);
    font: inherit;
    font-size: 0.8125rem;
    font-weight: 600;
    cursor: pointer;
}

.site-header__ticket-toggle:hover {
    border-color: var(--text-accent);
}

.site-header__ticket-toggle:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.site-header__ticket {
    max-width: 36rem;
}

.site-header__isp-email {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
    max-width: 36rem;
    padding: 0.75rem;
    border: 1px solid var(--border-secondary);
    border-radius: 8px;
    font-size: 0.875rem;
}

.site-header__isp-hint {
    margin: 0;
    padding: 0.5rem 0.75rem;
    border-left: 3px solid var(--border-primary);
    background: var(--bg-secondary);
    border-radius: 4px;
}

.site-header__isp-hint--connectivity {
    border-left-color: var(--status-warning, #f59e0b);
}

.site-header__isp-hint--not_isp {
    border-left-color: var(--text-accent);
}

.site-header__isp-email dl {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: 0.25rem 0.75rem;
    margin: 0;
}

.site-header__isp-email dt {
    color: var(--text-secondary);
}

.site-header__isp-email dd {
    margin: 0;
    overflow-wrap: anywhere;
}

.site-header__isp-email pre {
    margin: 0;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    font-family: inherit;
    color: var(--text-secondary);
}

.site-header__isp-email button {
    align-self: flex-start;
}

.site-header__ack:disabled {
    opacity: 0.7;
    cursor: wait;
}

.site-header__ack:focus-visible,
.site-header__edit:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.site-header__side {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem;
}

.site-header__check {
    display: inline-flex;
    align-items: center;
    min-height: 2.5rem;
    padding: 0 1rem;
    border: 0;
    border-radius: 8px;
    background: var(--btn-primary-bg);
    color: var(--btn-primary-text);
    font: inherit;
    font-size: 0.875rem;
    font-weight: 600;
}

.site-header__check:disabled {
    opacity: 0.7;
    cursor: wait;
}

.site-header__check:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.site-header__edit {
    display: inline-flex;
    align-items: center;
    min-height: 2.5rem;
    padding: 0 1rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background: var(--btn-default-bg);
    color: var(--text-primary);
    font-size: 0.875rem;
    font-weight: 500;
    text-decoration: none;
}
</style>
