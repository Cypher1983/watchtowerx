<script setup>
import { Link } from '@inertiajs/vue3';

/**
 * The page header for AuthenticatedLayout's #header slot: optional
 * breadcrumbs, the page's one h1 with badges beside it, a subtitle,
 * actions on the right, and an optional tab row underneath. It wraps on
 * narrow screens.
 */
defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    // [{ label, href }]; the last item is the current page and is not a link.
    breadcrumbs: { type: Array, default: () => [] },
});
</script>

<template>
    <div class="page-header">
        <nav v-if="breadcrumbs.length" aria-label="Breadcrumb" class="page-header__crumbs">
            <ol>
                <li v-for="(crumb, index) in breadcrumbs" :key="index">
                    <Link
                        v-if="crumb.href && index < breadcrumbs.length - 1"
                        :href="crumb.href"
                        class="page-header__crumb-link"
                    >{{ crumb.label }}</Link>
                    <span v-else aria-current="page">{{ crumb.label }}</span>
                </li>
            </ol>
        </nav>

        <div class="page-header__row">
            <div class="page-header__text">
                <div class="page-header__title-row">
                    <h1 class="page-header__title">
                        <slot name="title">{{ title }}</slot>
                    </h1>
                    <slot name="badges" />
                </div>
                <p v-if="subtitle || $slots.subtitle" class="page-header__subtitle">
                    <slot name="subtitle">{{ subtitle }}</slot>
                </p>
            </div>

            <div v-if="$slots.actions" class="page-header__actions">
                <slot name="actions" />
            </div>
        </div>

        <div v-if="$slots.tabs" class="page-header__tabs">
            <slot name="tabs" />
        </div>
    </div>
</template>

<style scoped>
.page-header__crumbs ol {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.375rem;
    margin-bottom: 0.25rem;
    font-size: var(--text-xs);
    color: var(--text-muted);
}

.page-header__crumbs li + li::before {
    content: '/';
    margin-right: 0.375rem;
    color: var(--text-muted);
}

.page-header__crumb-link {
    color: var(--text-secondary);
    text-decoration: none;
}

.page-header__crumb-link:hover {
    color: var(--text-primary);
    text-decoration: underline;
}

.page-header__row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
}

.page-header__text {
    min-width: 0;
}

.page-header__title-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.75rem;
}

.page-header__title {
    font-size: var(--text-xl);
    font-weight: 600;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.page-header__subtitle {
    margin-top: 0.25rem;
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.page-header__actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.page-header__tabs {
    margin-top: 0.75rem;
}
</style>
