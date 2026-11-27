<script setup>
import SettingsNav from '@/Components/SettingsNav.vue';
</script>

<template>
    <!-- Admin pages under Settings (users, roles, email monitors): the Settings
         menu beside the page body. -->
    <div class="settings-shell">
        <div class="settings-shell__nav">
            <SettingsNav />
        </div>
        <div class="settings-shell__main">
            <slot />
        </div>
    </div>
</template>

<style scoped>
.settings-shell {
    display: flex;
    flex-direction: column;
    gap: 1.5rem;
    max-width: 1600px;
    margin: 0 auto;
    padding: 3rem 0;
}

.settings-shell__main {
    flex: 1;
    min-width: 0;
}

@media (min-width: 640px) {
    .settings-shell {
        padding-inline: 1.5rem;
    }
}

@media (min-width: 1024px) {
    .settings-shell {
        flex-direction: row;
        align-items: flex-start;
        padding-inline: 2rem;
    }

    .settings-shell__nav {
        flex: 0 0 15rem;
    }
}
</style>
