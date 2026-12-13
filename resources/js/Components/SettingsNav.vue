<script setup>
import { computed, useId } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

// The Settings side menu: the Settings page's sections plus the admin pages
// (email monitors, users, roles) that used to hide in the account menu.
const props = defineProps({
    // Settings page section shown now; set only on the Settings page itself.
    activeTab: { type: String, default: null },
});

// On the Settings page a section link switches sections in place, without a visit.
const emit = defineEmits(['select']);

const page = usePage();
const idPrefix = useId();

const groups = computed(() => {
    const can = page.props.auth?.user?.can ?? {};
    const onHub = props.activeTab !== null;
    const section = (tab, label) => ({
        key: tab,
        label,
        tab,
        href: route('settings.index', { tab }),
        current: onHub && props.activeTab === tab,
        allowed: can.viewSystemSettings,
    });

    return [
        {
            name: 'Monitoring',
            items: [
                section('general', 'General'),
                section('scheduled-tasks', 'Scheduled tasks'),
                {
                    key: 'email-mailboxes',
                    label: 'Email monitors',
                    href: route('settings.email-mailboxes.index'),
                    current: route().current('settings.email-mailboxes.*'),
                    allowed: can.viewSystemSettings,
                },
                {
                    key: 'alert-sounds',
                    label: 'Alert sounds',
                    href: route('settings.alert-sounds.index'),
                    current: route().current('settings.alert-sounds.*'),
                    allowed: can.manageAlertSounds,
                },
            ],
        },
        {
            name: 'Notifications',
            items: [
                section('email', 'Email'),
                section('telegram', 'Telegram'),
            ],
        },
        {
            name: 'Ops Board',
            items: [section('ops-board', 'TV screens')],
        },
        {
            name: 'Connections',
            items: [section('connections', 'Resolv & GitHub')],
        },
        {
            name: 'Access',
            items: [
                { key: 'users', label: 'Users', href: route('users.index'), current: route().current('users.*'), allowed: can.manageUsers },
                { key: 'roles', label: 'Roles', href: route('roles.index'), current: route().current('roles.*'), allowed: can.manageRoles },
                { key: 'audit-log', label: 'Audit log', href: route('audit-log.index'), current: route().current('audit-log.*'), allowed: can.viewAuditLog },
            ],
        },
    ]
        .map((group) => ({ ...group, items: group.items.filter((item) => item.allowed) }))
        .filter((group) => group.items.length > 0);
});

function open(item, event) {
    if (item.tab && props.activeTab !== null) {
        event.preventDefault();
        emit('select', item.tab);
    }
}
</script>

<template>
    <nav aria-label="Settings" class="settings-nav">
        <div
            v-for="group in groups"
            :key="group.name"
            role="group"
            :aria-labelledby="`${idPrefix}-${group.name}`"
            class="settings-nav__group"
        >
            <span :id="`${idPrefix}-${group.name}`" class="settings-nav__heading">{{ group.name }}</span>
            <Link
                v-for="item in group.items"
                :key="item.key"
                :href="item.href"
                :aria-current="item.current ? 'page' : undefined"
                class="settings-nav__link"
                :class="{ 'settings-nav__link--current': item.current }"
                @click="open(item, $event)"
            >
                {{ item.label }}
            </Link>
        </div>
    </nav>
</template>

<style scoped>
.settings-nav {
    /* Containing block for the visually hidden group names on narrow screens,
       so they stay inside the scrolling row instead of widening the page. */
    position: relative;
    display: flex;
    flex-direction: column;
    gap: 1.125rem;
    padding: 1rem 0.75rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.settings-nav__group {
    display: flex;
    flex-direction: column;
    gap: 0.125rem;
}

.settings-nav__heading {
    padding: 0 0.625rem 0.375rem;
    color: var(--text-muted);
    font-size: 0.6875rem;
    font-weight: 600;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.settings-nav__link {
    display: flex;
    align-items: center;
    min-height: 2.5rem;
    padding: 0 0.625rem;
    border-radius: 8px;
    color: var(--text-secondary);
    font-size: 0.875rem;
    font-weight: 500;
    text-decoration: none;
}

.settings-nav__link:hover {
    background: var(--bg-hover);
    color: var(--text-primary);
}

.settings-nav__link:focus-visible {
    outline: 2px solid var(--text-accent);
    outline-offset: -2px;
}

.settings-nav__link--current {
    background: color-mix(in srgb, var(--text-accent) 15%, transparent);
    color: var(--text-accent);
    font-weight: 600;
}

/* Narrow screens: one scrolling row of links, so the menu never pushes the
   page content out of reach. Group names stay for screen readers. */
@media (max-width: 1023px) {
    .settings-nav {
        flex-direction: row;
        gap: 0.5rem;
        padding: 0.5rem;
        overflow-x: auto;
    }

    .settings-nav__group {
        flex-direction: row;
        gap: 0.25rem;
    }

    .settings-nav__heading {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
    }

    .settings-nav__link {
        white-space: nowrap;
    }
}
</style>
