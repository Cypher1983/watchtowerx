<script setup>
import { computed, ref } from 'vue';
import MonitoringLogo from '@/Components/MonitoringLogo.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import DropdownSeparator from '@/Components/DropdownSeparator.vue';
import NavLink from '@/Components/NavLink.vue';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import ThemeSelector from '@/Components/ThemeSelector.vue';
import FlashToast from '@/Components/FlashToast.vue';
import ConfirmDialog from '@/Components/ConfirmDialog.vue';
import SearchPalette from '@/Components/SearchPalette.vue';
import { Link, usePage } from '@inertiajs/vue3';

const showingNavigationDropdown = ref(false);

const page = usePage();

// Recent alerts, Telegram activity and Errors share one "Alerts" nav item that
// opens the first of them the user may see.
const alertsHref = computed(() => {
    const can = page.props.auth?.user?.can ?? {};
    if (can.viewAlerts) return route('recent-alerts');
    if (can.viewTelegramActivities) return route('telegram-activity');
    if (can.manageErrors) return route('errors.index');

    return null;
});

// Sites down right now; null when the user may not see sites.
const openIncidents = computed(() => page.props.openIncidents ?? 0);

// Settings also holds Users, Roles and Alert sounds; open the first part the user may manage.
const settingsHref = computed(() => {
    const can = page.props.auth?.user?.can ?? {};
    if (can.viewSystemSettings) return route('settings.index');
    if (can.manageUsers) return route('users.index');
    if (can.manageRoles) return route('roles.index');
    if (can.manageAlertSounds) return route('settings.alert-sounds.index');
    if (can.viewAuditLog) return route('audit-log.index');

    return null;
});

const onSettingsPage = () => route().current('settings.*') || route().current('users.*') || route().current('roles.*') || route().current('audit-log.*');

const onAlertsPage = () => route().current('recent-alerts') || route().current('telegram-activity*') || route().current('errors.*');
</script>

<template>
    <div>
        <div class="dashboard-container">
            <!-- First stop for keyboard users: jump past the nav to the page title.
                 Hidden until focused. -->
            <a href="#main-content" class="skip-link">Skip to main content</a>

            <nav class="dashboard-nav sticky top-0 z-50">
                <!-- Primary Navigation Menu -->
                <div class="mx-auto max-w-[1600px] px-4 sm:px-6 lg:px-8">
                    <div class="flex h-20 justify-between">
                        <div class="flex">
                            <!-- Logo -->
                            <div class="flex shrink-0 items-center">
                                <Link :href="route('dashboard')" class="flex items-center space-x-3">
                                    <MonitoringLogo 
                                        size="medium" 
                                        :show-text="false"
                                        class="block h-12 w-auto"
                                    />
                                    <div class="hidden sm:block">
                                        <span class="logo-brand-text">WatchTowerX</span>
                                    </div>
                                </Link>
                            </div>

                            <!-- Navigation Links -->
                            <div
                                class="hidden space-x-8 lg:-my-px lg:ms-10 lg:flex"
                            >
                                <NavLink
                                    :href="route('dashboard')"
                                    :active="route().current('dashboard')"
                                >
                                    Overview
                                </NavLink>
                                <NavLink
                                    v-if="$page.props.auth.user.can?.viewMonitoredSites"
                                    :href="route('monitored-sites.index')"
                                    :active="route().current('monitored-sites.*')"
                                >
                                    Sites
                                </NavLink>
                                <NavLink
                                    v-if="$page.props.auth.user.can?.viewIsps"
                                    :href="route('isps.index')"
                                    :active="route().current('isps.*')"
                                >
                                    ISPs
                                </NavLink>
                                <NavLink
                                    v-if="$page.props.auth.user.can?.viewServers"
                                    :href="route('servers.index')"
                                    :active="route().current('servers.*')"
                                >
                                    Servers
                                </NavLink>
                                <NavLink
                                    v-if="$page.props.auth.user.can?.viewOpsBoard"
                                    :href="route('ops-board.index')"
                                    :active="route().current('ops-board.*')"
                                >
                                    Ops Board
                                </NavLink>
                                <NavLink
                                    v-if="$page.props.auth.user.can?.viewRepos"
                                    :href="route('repos.index')"
                                    :active="route().current('repos.*')"
                                >
                                    Repos
                                </NavLink>
                                <NavLink
                                    v-if="$page.props.auth.user.can?.viewSecurity"
                                    :href="route('security.index')"
                                    :active="route().current('security.*')"
                                >
                                    Security
                                </NavLink>
                                <NavLink
                                    v-if="alertsHref"
                                    :href="alertsHref"
                                    :active="onAlertsPage()"
                                >
                                    Alerts
                                    <span v-if="openIncidents > 0" class="nav-badge">
                                        {{ openIncidents }}<span class="sr-only">{{ openIncidents === 1 ? ' site down' : ' sites down' }}</span>
                                    </span>
                                </NavLink>
                                <NavLink
                                    v-if="settingsHref"
                                    :href="settingsHref"
                                    :active="onSettingsPage()"
                                >
                                    Settings
                                </NavLink>
                            </div>
                        </div>

                        <!-- Ctrl K search, on every screen size. -->
                        <div class="ms-auto flex items-center me-2 lg:me-0 lg:ms-6">
                            <SearchPalette />
                        </div>

                        <div class="hidden lg:ms-3 lg:flex lg:items-center">
                            <!-- Theme Selector -->
                            <div class="relative me-3">
                                <ThemeSelector />
                            </div>
                            
                            <!-- Settings Dropdown -->
                            <div class="relative ms-3">
                                <Dropdown align="right" width="48">
                                    <template #trigger>
                                        <span class="inline-flex rounded-md">
                                            <PrimaryButton>
                                                {{ $page.props.auth.user.name }}

                                                <svg
                                                    class="-me-0.5 ms-2 h-4 w-4"
                                                    xmlns="http://www.w3.org/2000/svg"
                                                    viewBox="0 0 20 20"
                                                    fill="currentColor"
                                                >
                                                    <path
                                                        fill-rule="evenodd"
                                                        d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z"
                                                        clip-rule="evenodd"
                                                    />
                                                </svg>
                                            </PrimaryButton>
                                        </span>
                                    </template>

                                    <template #content>
                                        <DropdownLink
                                            :href="route('profile.edit')"
                                        >
                                            Profile
                                        </DropdownLink>
                                        <DropdownLink :href="route('help.index')">
                                            Help
                                        </DropdownLink>
                                        <DropdownSeparator />
                                        <DropdownLink
                                            :href="route('logout')"
                                            method="post"
                                            as="button"
                                        >
                                            Log Out
                                        </DropdownLink>
                                    </template>
                                </Dropdown>
                            </div>
                        </div>

                        <!-- Hamburger -->
                        <div class="-me-2 flex items-center lg:hidden">
                            <button
                                @click="
                                    showingNavigationDropdown =
                                        !showingNavigationDropdown
                                "
                                class="dashboard-mobile-button"
                                :aria-label="showingNavigationDropdown ? 'Close navigation menu' : 'Open navigation menu'"
                                :aria-expanded="showingNavigationDropdown"
                            >
                                <svg
                                    class="h-6 w-6"
                                    stroke="currentColor"
                                    fill="none"
                                    viewBox="0 0 24 24"
                                >
                                    <path
                                        :class="{
                                            hidden: showingNavigationDropdown,
                                            'inline-flex':
                                                !showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M4 6h16M4 12h16M4 18h16"
                                    />
                                    <path
                                        :class="{
                                            hidden: !showingNavigationDropdown,
                                            'inline-flex':
                                                showingNavigationDropdown,
                                        }"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                        stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12"
                                    />
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Responsive Navigation Menu -->
                <div
                    :class="{
                        block: showingNavigationDropdown,
                        hidden: !showingNavigationDropdown,
                    }"
                    class="lg:hidden bg-theme-secondary backdrop-blur-md border-t border-theme-primary"
                >
                    <div class="space-y-1 pb-3 pt-2">
                        <ResponsiveNavLink
                            :href="route('dashboard')"
                            :active="route().current('dashboard')"
                        >
                            Overview
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth.user.can?.viewMonitoredSites"
                            :href="route('monitored-sites.index')"
                            :active="route().current('monitored-sites.*')"
                        >
                            Sites
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth.user.can?.viewIsps"
                            :href="route('isps.index')"
                            :active="route().current('isps.*')"
                        >
                            ISPs
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth.user.can?.viewServers"
                            :href="route('servers.index')"
                            :active="route().current('servers.*')"
                        >
                            Servers
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth.user.can?.viewOpsBoard"
                            :href="route('ops-board.index')"
                            :active="route().current('ops-board.*')"
                        >
                            Ops Board
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth.user.can?.viewRepos"
                            :href="route('repos.index')"
                            :active="route().current('repos.*')"
                        >
                            Repos
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="$page.props.auth.user.can?.viewSecurity"
                            :href="route('security.index')"
                            :active="route().current('security.*')"
                        >
                            Security
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="alertsHref"
                            :href="alertsHref"
                            :active="onAlertsPage()"
                        >
                            Alerts
                            <span v-if="openIncidents > 0" class="nav-badge">
                                {{ openIncidents }}<span class="sr-only">{{ openIncidents === 1 ? ' site down' : ' sites down' }}</span>
                            </span>
                        </ResponsiveNavLink>
                        <ResponsiveNavLink
                            v-if="settingsHref"
                            :href="settingsHref"
                            :active="onSettingsPage()"
                        >
                            Settings
                        </ResponsiveNavLink>
                    </div>

                    <!-- Responsive Settings Options -->
                    <div class="bg-theme-secondary border-t border-theme-primary pb-1 pt-4">
                        <div class="px-4">
                            <div class="text-base font-medium text-light">
                                {{ $page.props.auth.user.name }}
                            </div>
                            <div class="text-sm font-medium text-muted">
                                {{ $page.props.auth.user.email }}
                            </div>
                        </div>

                        <div class="mt-3 space-y-1">
                            <ResponsiveNavLink :href="route('profile.edit')">
                                Profile
                            </ResponsiveNavLink>
                            <ResponsiveNavLink :href="route('help.index')">
                                Help
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                :href="route('logout')"
                                method="post"
                                as="button"
                            >
                                Log Out
                            </ResponsiveNavLink>
                        </div>
                    </div>
                </div>
            </nav>

            <!-- Page Heading -->
            <header
                id="main-content"
                tabindex="-1"
                class="dashboard-header-section sticky top-20 z-40 focus:outline-none"
                v-if="$slots.header"
            >
                <div class="mx-auto max-w-[1600px] px-4 py-6 sm:px-6 lg:px-8">
                    <slot name="header" />
                </div>
            </header>

            <!-- Page Content -->
            <main :id="$slots.header ? undefined : 'main-content'" :tabindex="$slots.header ? undefined : -1" class="relative focus:outline-none">
                <slot />
            </main>

            <FlashToast />
            <ConfirmDialog />
        </div>
        </div>
</template>

<style scoped>
.dashboard-container {
    min-height: 100vh;
    background: var(--bg-primary);
    color: var(--text-primary);
    font-family: 'Figtree', system-ui, Arial, sans-serif;
    position: relative;
}

/* Count of sites down now, on the Alerts nav item. */
.nav-badge {
    margin-left: 0.5rem;
    min-width: 1.25rem;
    padding: 0.0625rem 0.375rem;
    border-radius: 999px;
    /* The darker danger shade: white on it is ≥ 4.8:1 in every theme (AA). */
    background: var(--btn-danger-hover);
    color: #ffffff;
    font-size: 0.6875rem;
    font-weight: 700;
    line-height: 1.1rem;
    text-align: center;
}

.skip-link {
    position: absolute;
    left: -9999px;
}

.skip-link:focus {
    position: fixed;
    left: 1rem;
    top: 1rem;
    z-index: var(--z-toast);
    padding: 0.5rem 1rem;
    border-radius: 6px;
    background: var(--btn-primary-bg);
    color: var(--btn-primary-text);
    font-weight: 600;
    outline: 2px solid var(--text-accent);
    outline-offset: 2px;
}

/* The sticky nav and page header use --bg-secondary, which is 95% opaque, so
   scrolled content showed faintly through them. Layering it over the page
   background keeps the same colour but makes them solid. */
.dashboard-nav {
    border-bottom: 1px solid var(--border-primary);
    background: linear-gradient(var(--bg-secondary), var(--bg-secondary)), var(--bg-primary);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
}

.logo-brand-text {
    color: var(--text-primary);
    font-size: 1.25rem;
    font-weight: 600;
    margin: 0;
    letter-spacing: -0.025em;
    transition: color 0.2s ease;
}

.logo-brand-text:hover {
    color: var(--text-accent);
}

.dashboard-user-button {
    display: inline-flex;
    align-items: center;
    border-radius: 6px;
    border: 1px solid var(--border-primary);
    background: var(--bg-hover);
    padding: 0.5rem 0.75rem;
    font-size: 0.875rem;
    font-weight: 500;
    line-height: 1.25rem;
    color: var(--text-primary);
    transition: all 150ms ease-in-out;
}

.dashboard-user-button:hover {
    background: color-mix(in srgb, var(--text-accent) 10%, transparent);
    color: var(--text-accent);
}

.dashboard-mobile-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    padding: 0.5rem;
    color: var(--text-secondary);
    transition: all 150ms ease-in-out;
}

.dashboard-mobile-button:hover {
    background: var(--bg-hover);
    color: var(--text-primary);
}

/* Override deep styles for dropdowns and nav links */
:deep(.dropdown-content) {
    background: var(--bg-secondary);
    border: 1px solid var(--border-primary);
    backdrop-filter: blur(10px);
}

:deep(.dropdown-link) {
    color: var(--text-primary);
}

:deep(.dropdown-link:hover) {
    background: var(--bg-hover);
    color: var(--text-accent);
}

/* Page header styling */
.dashboard-header-section {
    background: linear-gradient(var(--bg-secondary), var(--bg-secondary)), var(--bg-primary);
    border-bottom: 1px solid var(--border-primary);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    box-shadow: 0 2px 4px -1px rgba(0, 0, 0, 0.1);
}

:deep(.bg-white.shadow) {
    background: var(--bg-card) !important;
    border-bottom: 1px solid var(--border-primary);
    box-shadow: none;
}

:deep(.text-gray-800) {
    color: var(--text-primary) !important;
}

/* Mobile responsive adjustments for sticky header */
@media (max-width: 640px) {
    .dashboard-nav {
        position: sticky;
        top: 0;
        z-index: 50;
    }
    
    .dashboard-header-section {
        position: sticky;
        top: 5rem;
        z-index: 40;
    }
}
</style>
