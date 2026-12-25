<script setup>
import { computed, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TelegramMockup from '@/Components/Help/TelegramMockup.vue';
import { telegramIntro, telegramMockups } from './content/telegram.js';
import { allGuides } from './content/guides.js';
import { apiAbilities, apiEndpoints, apiErrors, apiIntro, apiPipeline, beaconNote } from './content/api.js';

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
            { title: 'Telegram channels', text: 'Settings, Telegram, Channels by alert type: send each type of message to a channel of its own, per environment if you like, or turn it off. A site with its own channel keeps using it, unless the type is off.' },
            { title: 'Settings hub', text: 'General switches, Telegram channels, alerts by environment, quiet hours and escalation.' },
            { title: 'Users and roles', text: 'Invite people and decide what each role may see and change.', can: 'manageUsers' },
            { title: 'Audit log', text: 'A permanent record of who changed what.', can: 'viewAuditLog' },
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
                    <li v-if="can.viewMonitoredSites">
                        <a
                            href="#api"
                            class="block rounded px-3 py-1.5 text-sm text-muted hover:text-light"
                            :class="{ 'font-semibold text-light': active === 'api' }"
                            @click="active = 'api'"
                        >
                            API reference
                        </a>
                    </li>
                    <li>
                        <a
                            href="#telegram-messages"
                            class="block rounded px-3 py-1.5 text-sm text-muted hover:text-light"
                            :class="{ 'font-semibold text-light': active === 'telegram-messages' }"
                            @click="active = 'telegram-messages'"
                        >
                            Telegram messages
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

                <section v-if="can.viewMonitoredSites" id="api" class="scroll-mt-24">
                    <h2 class="text-lg font-semibold text-light">API reference</h2>
                    <p v-for="line in apiIntro" :key="line" class="mt-1 text-muted">{{ line }}</p>

                    <h3 class="mt-6 font-medium text-light">Token abilities</h3>
                    <ul class="mt-1 list-disc space-y-1 pl-5 text-muted">
                        <li v-for="ability in apiAbilities" :key="ability.name">
                            <code class="text-light">{{ ability.name }}</code>: {{ ability.text }}
                        </li>
                    </ul>

                    <article v-for="endpoint in apiEndpoints" :key="endpoint.method + endpoint.path" class="mt-6">
                        <h3 class="font-medium text-light">
                            <span class="rounded bg-theme-primary px-1.5 py-0.5 text-xs">{{ endpoint.method }}</span>
                            <code class="ml-1">{{ endpoint.path }}</code>
                        </h3>
                        <p class="text-sm text-muted">Needs: {{ endpoint.ability }}</p>
                        <p class="mt-1 text-muted">{{ endpoint.text }}</p>
                        <pre v-if="endpoint.example" class="mt-2 overflow-x-auto rounded border border-theme-primary p-3 text-xs text-light">{{ endpoint.example }}</pre>
                        <pre v-if="endpoint.response" class="mt-2 overflow-x-auto rounded border border-theme-primary p-3 text-xs text-muted">{{ endpoint.response }}</pre>
                        <p v-if="endpoint.notes" class="mt-1 text-sm text-muted">{{ endpoint.notes }}</p>
                    </article>

                    <h3 class="mt-6 font-medium text-light">Errors</h3>
                    <ul class="mt-1 space-y-1 text-muted">
                        <li v-for="error in apiErrors" :key="error.code"><code class="text-light">{{ error.code }}</code> {{ error.text }}</li>
                    </ul>

                    <h3 class="mt-6 font-medium text-light">Example: mute alerts around a deploy</h3>
                    <pre class="mt-2 overflow-x-auto rounded border border-theme-primary p-3 text-xs text-light">{{ apiPipeline }}</pre>

                    <p class="mt-4 text-sm text-muted">{{ beaconNote }}</p>
                </section>
                <section id="telegram-messages" class="scroll-mt-24">
                    <h2 class="text-lg font-semibold text-light">Telegram messages</h2>
                    <p class="mt-1 text-muted">{{ telegramIntro }}</p>

                    <article v-for="mockup in telegramMockups" :id="mockup.id" :key="mockup.id" class="mt-6 scroll-mt-24">
                        <h3 class="font-medium text-light">{{ mockup.title }}</h3>
                        <p class="text-muted">{{ mockup.text }}</p>
                        <TelegramMockup :title="mockup.title" :messages="mockup.messages" />
                    </article>
                </section>
            </main>
        </div>
    </AuthenticatedLayout>
</template>
