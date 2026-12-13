<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { useDialogFocus } from '@/composables/useDialogFocus.js';
import { debounce } from '@/utils/debounce.js';

// Ctrl K (⌘K on a Mac): sites, servers, ISPs and repos that match what is
// typed, problems first, plus the pages the user may open. Before anything is
// typed it lists the sites down right now. Arrow keys move, Enter opens.
const SEARCH_DELAY_MS = 200;

const page = usePage();
const open = ref(false);
const term = ref('');
const groups = ref([]);
const loading = ref(false);
const failed = ref(false);
const active = ref(0);
const panel = ref(null);
const titleId = useId();
const listId = useId();

const close = () => { open.value = false; };
useDialogFocus(panel, () => open.value, close);

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);
const shortcut = isMac ? '⌘K' : 'Ctrl K';

// The pages of the nav, each only for those who may open it.
const pages = computed(() => {
    const can = page.props.auth?.user?.can ?? {};
    return [
        { title: 'Overview', href: route('dashboard'), show: true },
        { title: 'Sites', href: route('monitored-sites.index'), show: can.viewMonitoredSites },
        { title: 'Add a site', href: route('monitored-sites.create'), show: can.manageMonitoredSites },
        { title: 'Servers', href: route('servers.index'), show: can.viewServers },
        { title: 'ISPs', href: route('isps.index'), show: can.viewIsps },
        { title: 'Ops Board', href: route('ops-board.index'), show: can.viewOpsBoard },
        { title: 'Repos', href: route('repos.index'), show: can.viewRepos },
        { title: 'Alerts', href: route('recent-alerts'), show: can.viewAlerts },
        { title: 'Telegram activity', href: route('telegram-activity'), show: can.viewTelegramActivities },
        { title: 'Errors', href: route('errors.index'), show: can.manageErrors },
        { title: 'Settings', href: route('settings.index'), show: can.viewSystemSettings },
        { title: 'Users', href: route('users.index'), show: can.manageUsers },
        { title: 'Roles', href: route('roles.index'), show: can.manageRoles },
        { title: 'Audit log', href: route('audit-log.index'), show: can.viewAuditLog },
        { title: 'Profile', href: route('profile.edit'), show: true },
    ].filter((p) => p.show);
});

const matchingPages = computed(() => {
    const words = term.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
    return pages.value
        .filter((p) => words.every((word) => p.title.toLowerCase().includes(word)))
        .map((p) => ({ key: `page-${p.title}`, title: p.title, detail: null, status: null, url: p.href }));
});

// Records first (problems first within each), then pages; one flat list for the keys.
const sections = computed(() => {
    const records = groups.value.map((group) => ({
        key: group.key,
        label: group.label,
        items: group.items.map((item) => ({ ...item, key: `${group.key}-${item.id}` })),
    }));
    const pageSection = matchingPages.value.length ? [{ key: 'pages', label: 'Pages', items: matchingPages.value }] : [];

    return [...records, ...pageSection];
});
const flat = computed(() => sections.value.flatMap((section) => section.items));
const optionId = (item) => `${listId}-${item.key}`;
const activeItem = computed(() => flat.value[active.value] ?? null);

// Only the answer for what is typed now is shown: an older request still on
// its way is cancelled as soon as the term changes.
let controller = null;
const fetchResults = async () => {
    const asked = term.value.trim();
    controller?.abort();
    controller = new AbortController();
    loading.value = true;
    failed.value = false;
    try {
        const { data } = await axios.get(route('search'), { params: { q: asked }, signal: controller.signal });
        if (asked !== term.value.trim()) return;
        groups.value = data.groups ?? [];
        active.value = 0;
    } catch (error) {
        if (!axios.isCancel(error)) {
            groups.value = [];
            failed.value = true;
        }
    } finally {
        if (asked === term.value.trim()) loading.value = false;
    }
};
const fetchSoon = debounce(fetchResults, SEARCH_DELAY_MS);

watch(term, (now, before) => {
    if (now.trim() === before.trim()) return;
    controller?.abort();
    loading.value = true;
    active.value = 0;
    fetchSoon();
});

watch(open, (isOpen) => {
    if (isOpen) {
        term.value = '';
        groups.value = [];
        fetchResults();
    } else {
        controller?.abort();
    }
});

const go = (item) => {
    if (!item) return;
    close();
    router.visit(item.url);
};

const move = (step) => {
    if (!flat.value.length) return;
    active.value = (active.value + step + flat.value.length) % flat.value.length;
    nextTick(() => document.getElementById(optionId(flat.value[active.value]))?.scrollIntoView({ block: 'nearest' }));
};

const onInputKeydown = (event) => {
    if (event.key === 'ArrowDown') { event.preventDefault(); move(1); }
    else if (event.key === 'ArrowUp') { event.preventDefault(); move(-1); }
    else if (event.key === 'Enter') { event.preventDefault(); go(activeItem.value); }
};

const onGlobalKeydown = (event) => {
    if ((event.ctrlKey || event.metaKey) && !event.altKey && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = !open.value;
    }
};
onMounted(() => window.addEventListener('keydown', onGlobalKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onGlobalKeydown));

const KIND = { sites: 'Site', attention: 'Site', servers: 'Server', isps: 'ISP', repos: 'Repo', pages: 'Page' };

defineExpose({ open: () => { open.value = true; } });
</script>

<template>
    <button type="button" class="search-trigger" :aria-keyshortcuts="isMac ? 'Meta+K' : 'Control+K'" @click="open = true">
        <svg class="search-trigger__icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
            <circle cx="9" cy="9" r="5.5" />
            <path stroke-linecap="round" d="m13.5 13.5 3.5 3.5" />
        </svg>
        <span class="search-trigger__label">Search</span>
        <kbd class="search-trigger__kbd">{{ shortcut }}</kbd>
    </button>

    <Teleport to="body">
        <div v-if="open" class="search-backdrop" @click.self="close">
            <div ref="panel" class="search-panel" role="dialog" aria-modal="true" :aria-labelledby="titleId">
                <h2 :id="titleId" class="sr-only">Search</h2>
                <div class="search-panel__field">
                    <svg class="search-panel__icon" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <circle cx="9" cy="9" r="5.5" />
                        <path stroke-linecap="round" d="m13.5 13.5 3.5 3.5" />
                    </svg>
                    <input
                        v-model="term"
                        type="text"
                        class="search-panel__input"
                        placeholder="Search sites, servers, ISPs, repos and pages…"
                        role="combobox"
                        aria-autocomplete="list"
                        :aria-expanded="flat.length > 0"
                        :aria-controls="listId"
                        :aria-activedescendant="activeItem ? optionId(activeItem) : undefined"
                        autocomplete="off"
                        spellcheck="false"
                        maxlength="100"
                        @keydown="onInputKeydown"
                    >
                    <kbd class="search-panel__esc">Esc</kbd>
                </div>

                <div :id="listId" role="listbox" class="search-panel__results" :class="{ 'search-panel__results--loading': loading }" :aria-busy="loading" aria-label="Results">
                    <div v-for="section in sections" :key="section.key" role="group" :aria-label="section.label">
                        <p class="search-panel__section" aria-hidden="true">{{ section.label }}</p>
                        <div
                            v-for="item in section.items"
                            :id="optionId(item)"
                            :key="item.key"
                            role="option"
                            class="search-option"
                            :class="{ 'search-option--active': activeItem?.key === item.key }"
                            :aria-selected="activeItem?.key === item.key"
                            @click="go(item)"
                            @mousemove="active = flat.indexOf(item)"
                        >
                            <span class="search-option__dot" :class="item.status && `search-option__dot--${item.status}`" aria-hidden="true" />
                            <span class="search-option__text">
                                <span class="search-option__title">{{ item.title }}</span>
                                <span v-if="item.detail" class="search-option__detail">{{ item.detail }}</span>
                            </span>
                            <span v-if="item.status === 'down'" class="search-option__status">Down</span>
                            <span v-else-if="item.status === 'paused'" class="search-option__status search-option__status--muted">Paused</span>
                            <span class="search-option__kind">{{ KIND[section.key] }}</span>
                        </div>
                    </div>

                    <p v-if="failed" class="search-panel__note" role="status">Search failed. Try again.</p>
                    <p v-else-if="!loading && term.trim() && !flat.length" class="search-panel__note" role="status">Nothing matches “{{ term.trim() }}”.</p>
                </div>

                <p class="search-panel__hint" aria-hidden="true">↑ ↓ to move · Enter to open · Esc to close</p>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.search-trigger {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.5rem;
    padding: 0 0.625rem 0 0.75rem;
    border-radius: 8px;
    border: 1px solid var(--border-primary);
    background: var(--bg-card);
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.search-trigger:hover {
    color: var(--text-primary);
}

.search-trigger:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

.search-trigger__icon {
    width: 1rem;
    height: 1rem;
}

.search-trigger__kbd,
.search-panel__esc {
    padding: 1px 6px;
    border-radius: 4px;
    border: 1px solid var(--border-primary);
    color: var(--text-muted);
    font-family: inherit;
    font-size: 0.6875rem;
}

.search-backdrop {
    position: fixed;
    inset: 0;
    z-index: 70;
    display: flex;
    justify-content: center;
    align-items: flex-start;
    padding: 12vh 1rem 1rem;
    background: rgb(0 0 0 / 0.55);
    backdrop-filter: blur(2px);
}

.search-panel {
    display: flex;
    flex-direction: column;
    width: min(100%, 40rem);
    max-height: 70vh;
    border-radius: 12px;
    border: 1px solid var(--border-primary);
    /* The card tint over the page's opaque gradient: solid in every theme. */
    background: linear-gradient(var(--bg-card), var(--bg-card)), var(--bg-primary);
    box-shadow: 0 24px 48px rgb(0 0 0 / 0.35);
    overflow: hidden;
}

.search-panel__field {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    padding: 0.875rem 1rem;
    border-bottom: 1px solid var(--border-primary);
}

.search-panel__icon {
    flex: none;
    width: 1.125rem;
    height: 1.125rem;
    color: var(--text-muted);
}

.search-panel__input {
    flex: 1;
    min-width: 0;
    border: 0;
    background: transparent;
    color: var(--text-primary);
    font-size: 1rem;
}

.search-panel__input:focus {
    outline: none;
    box-shadow: none;
}

.search-panel__results {
    overflow-y: auto;
    padding: 0.375rem 0.5rem 0.5rem;
}

.search-panel__results--loading {
    opacity: 0.6;
}

.search-panel__section {
    margin: 0.625rem 0.5rem 0.25rem;
    color: var(--text-muted);
    font-size: 0.6875rem;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.search-option {
    display: flex;
    align-items: center;
    gap: 0.625rem;
    padding: 0.5rem 0.625rem;
    border-radius: 8px;
    cursor: pointer;
}

.search-option--active {
    background: color-mix(in srgb, var(--text-accent) 14%, transparent);
}

.search-option__dot {
    flex: none;
    width: 8px;
    height: 8px;
    border-radius: 50%;
}

.search-option__dot--up { background: var(--status-success); }
.search-option__dot--down { background: var(--status-error); }
.search-option__dot--paused { background: var(--text-muted); }

.search-option__text {
    display: flex;
    flex-direction: column;
    flex: 1;
    min-width: 0;
}

.search-option__title {
    color: var(--text-primary);
    font-size: 0.875rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.search-option__detail {
    color: var(--text-muted);
    font-size: 0.75rem;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.search-option__status {
    flex: none;
    color: var(--status-error);
    font-size: 0.75rem;
    font-weight: 600;
}

.search-option__status--muted {
    color: var(--text-muted);
}

.search-option__kind {
    flex: none;
    min-width: 3rem;
    color: var(--text-muted);
    font-size: 0.75rem;
    text-align: right;
}

.search-panel__note {
    margin: 0.75rem 0.5rem;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.search-panel__hint {
    margin: 0;
    padding: 0.5rem 1rem;
    border-top: 1px solid var(--border-primary);
    color: var(--text-muted);
    font-size: 0.75rem;
}

@media (max-width: 639px) {
    .search-trigger__label,
    .search-trigger__kbd {
        display: none;
    }
}
</style>
