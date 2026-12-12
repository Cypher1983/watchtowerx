<script setup>
import { Link } from '@inertiajs/vue3';

// Who gets this site's alert emails, besides the global contacts. Read-only:
// they are managed on Edit site, and only its editors see the addresses.
defineProps({
    contacts: { type: Array, default: () => [] },
    siteId: { type: Number, required: true },
    canEdit: { type: Boolean, default: false },
});
</script>

<template>
    <div>
        <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
            <div>
                <h2 class="text-sm font-semibold text-light">Alert contacts</h2>
                <p class="text-sm text-muted mt-1">
                    They receive this site's alert emails, in addition to the global contacts.
                </p>
            </div>
            <Link v-if="canEdit" :href="route('monitored-sites.edit', siteId)" class="site-contacts__manage">
                Manage on Edit site
            </Link>
        </div>

        <ul v-if="contacts.length" class="divide-y divide-(--border-primary)">
            <li v-for="contact in contacts" :key="contact.id" class="flex flex-wrap items-center justify-between gap-2 py-3">
                <div class="min-w-0">
                    <p class="text-sm font-medium text-light">{{ contact.name }}</p>
                    <p v-if="contact.email" class="text-sm text-muted break-all">{{ contact.email }}</p>
                </div>
                <span
                    class="px-2 py-0.5 text-xs rounded-sm border"
                    :class="contact.is_active
                        ? 'bg-green-500/20 text-green-400 border-green-500/30'
                        : 'bg-gray-500/20 text-gray-400 border-gray-500/30'"
                >
                    {{ contact.is_active ? 'Active' : 'Paused' }}
                </span>
            </li>
        </ul>
        <p v-else class="text-sm text-muted">No contacts of its own: only the global contacts get its alerts.</p>
    </div>
</template>

<style scoped>
.site-contacts__manage {
    font-size: 0.875rem;
    color: var(--link-color);
    text-decoration: underline;
    text-underline-offset: 2px;
}

.site-contacts__manage:hover {
    color: var(--link-hover);
}
</style>
