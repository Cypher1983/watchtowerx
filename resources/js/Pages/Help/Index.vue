<script setup>
import { computed, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const page = usePage();
const can = computed(() => page.props.auth?.user?.can ?? {});

// `can` names a flag shared by SharePermissions; a section shows only when the
// user holds it. `images` are files under public/images/help (made by scripts/help-screenshots.cjs).
const allSections = [
    {
        id: 'getting-started',
        title: 'Getting started',
        intro: 'WatchTowerX watches your websites and servers and tells you when something is wrong.',
        images: [
            { file: 'dashboard.png', caption: 'The dashboard shows what is down now and how the sites have done lately.' },
            { file: 'search.png', caption: 'Ctrl K opens search from any page.' },
        ],
        steps: [
            { title: 'Dashboard', text: 'The home page summarises what is up, what is down and what needs attention, and refreshes by itself.' },
            { title: 'Search anywhere', text: 'Press Ctrl K (⌘K on a Mac) or use the Search button to jump to a site, server, ISP or repository.' },
            { title: 'Theme and profile', text: 'Open the menu under your name to reach your profile, where you can choose a theme.' },
        ],
    },
    {
        id: 'sites',
        title: 'Sites',
        can: 'viewMonitoredSites',
        intro: 'A site is a web address that is checked regularly. Each site has its own page.',
        images: [
            { file: 'sites.png', caption: 'The Sites list.' },
            { file: 'site-page.png', caption: 'A site page: status, Acknowledge and the tabs for history, cron jobs, security and details.' },
        ],
        steps: [
            { title: 'Add a site', text: 'Use Add site on the Sites list, enter the name and URL, and choose its server, ISP and environment.', can: 'manageMonitoredSites' },
            { title: 'Read the site page', text: 'Tabs separate the overview, check history, outage tickets, cron jobs, packages, contacts and details.' },
            { title: 'Acknowledge an outage', text: 'When a site is down, press Acknowledge so the team knows someone is on it.', can: 'acknowledgeOutages' },
            { title: 'Maintenance windows', text: 'On the Details tab, set a one-off or recurring window to silence alerts during planned work.', can: 'manageMonitoredSites' },
        ],
    },
    {
        id: 'servers',
        title: 'Servers and agents',
        can: 'viewServers',
        intro: 'Servers are monitored by the BeaconX agent, which reports CPU, memory, disk, jobs and updates.',
        images: [{ file: 'server-page.png', caption: 'A server page with its specs, latest resources and tabs for its sites, alerts and security.' }],
        steps: [
            { title: 'Server page', text: 'Shows the latest health, the sites on the server, pending operating system updates and package advisories.' },
            { title: 'Add a server', text: 'Create the server, link its sites and install BeaconX with the token it gives you.', can: 'manageServers' },
        ],
    },
    {
        id: 'alerts',
        title: 'Alerts and Telegram',
        intro: 'Alerts reach you through Telegram and email, depending on your environment and settings.',
        images: [
            { file: 'recent-alerts.png', caption: 'Recent alerts, grouped by day.' },
            { file: 'profile.png', caption: 'On your profile: link Telegram, go on call and turn on the daily digest.' },
        ],
        steps: [
            { title: 'Recent alerts', text: 'Lists every alert, grouped by day. Click one to open its details.', can: 'viewAlerts' },
            { title: 'Link your Telegram', text: 'On your profile press the Telegram button and follow the link so the bot knows who you are.' },
            { title: 'Act from Telegram', text: 'A down alert has Acknowledge and Mute 1 h buttons. Send /status, /down or /help to the bot for a quick overview.' },
            { title: 'On call and daily digest', text: 'On your profile, switch on call to be paged when an outage is not acknowledged, or turn on the daily digest email.' },
            { title: 'Telegram activity', text: 'Shows every message sent and lets you resend one that failed.', can: 'viewTelegramActivities' },
        ],
    },
    {
        id: 'ops-board',
        title: 'Ops Board',
        can: 'viewOpsBoard',
        intro: 'A wall view of every system and the open support tickets.',
        steps: [
            { title: 'Tiles and tickets', text: 'Tiles show the state of each environment; the Tickets tab lists Resolv tickets.' },
            { title: 'TV mode', text: 'Add ?tv=1 to the address for a full-screen board for a wall display.' },
            { title: 'Manage tickets', text: 'Assign, change status or priority from the ticket panel.', can: 'manageResolvTickets' },
        ],
    },
    {
        id: 'security',
        title: 'Security',
        can: 'viewSecurity',
        intro: 'WatchTowerX checks for known weaknesses and grades each site and server from A to F.',
        images: [{ file: 'security.png', caption: 'Open findings across the fleet, worst first.' }],
        steps: [
            { title: 'Findings', text: 'The Security page lists open findings, worst first. Filter by severity, source or environment.' },
            { title: 'Certificates and domains', text: 'Expiry warnings appear on the Sites list and by Telegram at 30, 14 and 7 days.' },
        ],
    },
    {
        id: 'repos',
        title: 'Repositories',
        can: 'viewRepos',
        intro: 'Linked GitHub repositories show dependency and code scanning alerts next to the site they belong to.',
        steps: [],
    },
    {
        id: 'settings',
        title: 'Settings and access',
        can: 'viewSystemSettings',
        intro: 'Administrators configure alerts, channels, users and roles here.',
        images: [{ file: 'settings.png', caption: 'The settings hub.' }],
        steps: [
            { title: 'Settings hub', text: 'General switches, Telegram channels, alerts by environment, quiet hours and escalation.' },
            { title: 'Users and roles', text: 'Invite people and decide what each role may see and change.', can: 'manageUsers' },
            { title: 'Audit log', text: 'A permanent record of who changed what.', can: 'viewAuditLog' },
        ],
    },
];

// Suggested setup guides: ordered checklists, each shown only to people who can do them.
const allGuides = [
    {
        id: 'guide-first-setup',
        title: 'First-time setup',
        can: 'updateSystemSettings',
        intro: 'The order that gets alerts flowing with the least rework.',
        steps: [
            'In Settings › Telegram, add a channel with the bot token and chat id, make it active, then press the link button so the bot can take button presses and commands (the site address must be https).',
            'In Settings › General, pick the monitoring alerts channel and switch on the Telegram and email notification flags you want.',
            'In Settings › Alerts by environment, choose a channel, quiet hours and escalation time for each environment. Quiet hours make alerts arrive without a sound; they never hold one back.',
            'Add your first site (Sites › Add site), choose its environment and run a check from its page.',
            'Link your own Telegram account from your profile, then send /status to the bot to confirm it answers.',
        ],
    },
    {
        id: 'guide-server-agent',
        title: 'Install BeaconX on a server or site',
        can: 'manageServers',
        intro: 'BeaconX is a Laravel package that reports CPU, memory, disk, queues, database health, cron jobs and installed packages to WatchTowerX every minute. It needs PHP 8.1+ and Laravel 10 to 13.',
        steps: [
            'In WatchTowerX, create the site and, if it has one, its server. The site gets an API token when it is created: copy it now, it is shown once (Regenerate on the site\'s Edit page gives a new one).',
            'In the monitored app, add the repository to composer.json (type vcs, url https://github.com/Cypher1983/beaconx.git), then run: composer require watchtowerx/beaconx',
            'Publish the config: php artisan vendor:publish --tag=beacon-config',
            'Add to the app\'s .env: WATCHTOWER_HUB_URL=https://your-watchtowerx-address/v1/report and WATCHTOWER_API_TOKEN=the site token. The address must be https; BeaconX refuses plain http and does not follow redirects, so use the final address. Run php artisan config:cache if the app caches its config.',
            'Schedule it in routes/console.php: Schedule::command(\'beacon:transmit\')->everyMinute()->runInBackground()->evenInMaintenanceMode(); (older apps use app/Console/Kernel.php). Make sure the Laravel scheduler itself runs from cron every minute.',
            'Test once by hand: php artisan beacon:transmit. It should answer that the signal was received.',
            'Back in WatchTowerX, open the site\'s Agent tab: it shows the last beacon, the BeaconX version and how often it reports. Resources and Packages fill in after a few reports.',
            'Optional: wrap system cron jobs so they appear on the Cron jobs tab, for example 0 2 * * * /var/www/app/vendor/bin/beaconx-cron backup -- /usr/local/bin/backup.sh. The job name comes first, the command after --; its output and exit code pass through unchanged.',
            'Optional: list each job\'s schedule under cron_jobs in config/beacon.php so a job that stops running is reported as overdue. Run it once by hand afterwards.',
            'Optional: set DB_MONITOR_CONNECTION to a read-only monitoring database user for locks and transaction metrics, and WATCHTOWER_CHECK_OS_UPDATES=true on dnf systems to count pending OS updates.',
            'If the agent goes quiet, WatchTowerX alerts once its silence threshold passes. Check storage/logs/laravel.log for lines starting BeaconX: (rejected with 401 means a wrong token; a 3xx means the hub URL is not the final address; certificate errors mean the hub needs a trusted certificate or PHP lacks CA certificates).',
        ],
    },
    {
        id: 'guide-telegram',
        title: 'Telegram for yourself',
        intro: 'Get alerts you can act on from your phone.',
        steps: [
            'On your profile, press Link Telegram and open the link; send the start message the bot offers.',
            'Press Acknowledge on a down alert so the team knows someone is on it; Mute 1 h silences the site for an hour.',
            'Switch on call on your profile if you should be paged when an outage is not acknowledged in time.',
            'Turn on the daily digest to get the morning summary by email.',
        ],
    },
    {
        id: 'guide-deploy',
        title: 'Mute alerts during a deploy',
        can: 'viewMonitoredSites',
        intro: 'Let your deploy pipeline open a maintenance window and close it afterwards.',
        steps: [
            'On your profile, create an API token with only the maintenance:write ability and a lifetime. The secret is shown once; store it in your pipeline.',
            'Before deploying, POST /api/v1/systems/{system}/maintenance with minutes (1 to 120). Add suppress_status_flips if up/down flips should stay quiet too.',
            'After deploying, send DELETE to the same URL. If the pipeline dies, the window ends by itself after at most two hours.',
            'You need the manage maintenance permission on the site for the token to work.',
        ],
    },
    {
        id: 'guide-isp',
        title: 'Outage emails to an ISP',
        can: 'manageIsps',
        intro: 'Email the ISP from the down alert when the cause looks like their network.',
        steps: [
            'On the ISP, add a support or info address and any addresses to copy.',
            'Choose its policy: manual (a link on the alert), ask (an Email button in Telegram) or auto (sent once an outage lasts the wait you set).',
            'To send from WatchTowerX rather than your own mail app, first give the sending domain SPF, DKIM and DMARC, then switch on ISP outage emails in Settings › General.',
            'For auto emails, also switch on the ISP email column for the environment in Settings › Alerts by environment.',
            'The preview says Likely the ISP when HTTP fails and the agent is silent too, and Probably not the ISP when one of them still gets through.',
        ],
    },
    {
        id: 'guide-resolv',
        title: 'Outage tickets in Resolv',
        can: 'manageResolvTickets',
        intro: 'WatchTowerX can open a Resolv ticket for each outage, note acknowledgements and post the recovery.',
        steps: [
            'In Resolv, create an API key for WatchTowerX. Give it the tickets:manage scope if people should assign tickets or change their status and priority from WatchTowerX; without it, opening tickets still works but those actions are refused.',
            'An administrator opens Settings, switches on Resolv integration, enters the Resolv address (for example https://resolv.example.com) and pastes the key. A saved key is kept when the field is left blank.',
            'On each site\'s form, fill in the Resolv application slug so its tickets land in the right application. Sites without a slug are not linked.',
            'When a linked site goes down and the first alert is sent, a ticket opens. Sites on one server that go down within a few minutes share a single ticket instead of opening one each.',
            'Acknowledging the outage (site page or Telegram) adds an internal note naming who did it. When the site is back up, the recovery is posted to the ticket.',
            'The site page\'s Outage tickets tab lists each ticket as opening, open, joined another site\'s ticket or failed, with the reason. Retry queues the failed step again; pressing it twice does not open two tickets.',
            'An outage that began while the integration was off, or before the site was linked, has no ticket: press Open ticket in the site header (HTTP outages that were alerted only).',
            'While the site is down, Manage ticket in its header lets people with the permission assign, change status or priority. Closing a ticket stays in Resolv, because it emails the requester.',
            'If a ticket step fails, read the reason on the Outage tickets tab: a missing Resolv agent for your email, a key without the scope, or a Resolv that is too old are the usual causes.',
        ],
    },
];

const sections = computed(() =>
    allSections
        .filter((section) => !section.can || can.value[section.can])
        .map((section) => ({
            ...section,
            steps: section.steps.filter((step) => !step.can || can.value[step.can]),
        })),
);

const guides = computed(() => allGuides.filter((guide) => !guide.can || can.value[guide.can]));

const active = ref('getting-started');
</script>

<template>
    <Head title="Help" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-light">Help and user manual</h1>
        </template>

        <div class="mx-auto flex max-w-6xl gap-8 px-4 py-8 sm:px-6 lg:px-8">
            <nav class="hidden w-52 shrink-0 lg:block" aria-label="Help sections">
                <ul class="sticky top-24 space-y-1">
                    <li v-for="section in sections" :key="section.id">
                        <a
                            :href="`#${section.id}`"
                            class="block rounded px-3 py-1.5 text-sm text-muted hover:text-light"
                            :class="{ 'font-semibold text-light': active === section.id }"
                            @click="active = section.id"
                        >
                            {{ section.title }}
                        </a>
                    </li>
                    <li v-if="guides.length">
                        <a
                            href="#setup-guides"
                            class="block rounded px-3 py-1.5 text-sm text-muted hover:text-light"
                            :class="{ 'font-semibold text-light': active === 'setup-guides' }"
                            @click="active = 'setup-guides'"
                        >
                            Setup guides
                        </a>
                    </li>
                </ul>
            </nav>

            <main id="help-content" class="min-w-0 flex-1 space-y-12">
                <section
                    v-for="section in sections"
                    :id="section.id"
                    :key="section.id"
                    class="scroll-mt-24"
                >
                    <h2 class="text-lg font-semibold text-light">{{ section.title }}</h2>
                    <p class="mt-1 text-muted">{{ section.intro }}</p>

                    <figure v-for="image in section.images ?? []" :key="image.file" class="mt-4">
                        <img
                            :src="`/images/help/${image.file}`"
                            :alt="image.caption"
                            class="w-full rounded border border-theme-primary"
                            loading="lazy"
                        />
                        <figcaption class="mt-1 text-sm text-muted">{{ image.caption }}</figcaption>
                    </figure>

                    <ol v-if="section.steps.length" class="mt-4 space-y-3">
                        <li v-for="step in section.steps" :key="step.title">
                            <span class="font-medium text-light">{{ step.title }}.</span>
                            <span class="text-muted"> {{ step.text }}</span>
                        </li>
                    </ol>
                </section>

                <section v-if="guides.length" id="setup-guides" class="scroll-mt-24">
                    <h2 class="text-lg font-semibold text-light">Setup guides</h2>
                    <p class="mt-1 text-muted">Suggested checklists, in the order that works best.</p>

                    <article v-for="guide in guides" :id="guide.id" :key="guide.id" class="mt-6 scroll-mt-24">
                        <h3 class="font-medium text-light">{{ guide.title }}</h3>
                        <p class="text-sm text-muted">{{ guide.intro }}</p>
                        <ol class="mt-2 list-decimal space-y-2 pl-5 text-muted">
                            <li v-for="step in guide.steps" :key="step">{{ step }}</li>
                        </ol>
                    </article>
                </section>
            </main>
        </div>
    </AuthenticatedLayout>
</template>
