<template>
    <Head title="Compare roles" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Compare roles" subtitle="Roles side by side, permission by permission. Nothing here changes a role.">
                <template #actions>
                    <SecondaryButton :href="route('roles.index')">Back to Roles</SecondaryButton>
                </template>
            </PageHeader>
        </template>

        <SettingsShell>
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-4">
                <div class="compare-pickers">
                    <span v-for="role in comparison.roles" :key="role.id" class="compare-chip">
                        <Link :href="route('roles.show', role.id)" class="compare-chip__name">{{ role.name }}</Link>
                        <button type="button" class="compare-chip__remove" :aria-label="`Remove ${role.name}`" @click="remove(role.id)">×</button>
                    </span>
                    <label v-if="comparison.roles.length < maxRoles && addable.length" class="compare-add">
                        <span class="sr-only">Add a role</span>
                        <select class="compare-add__select" :value="''" @change="add($event.target.value)">
                            <option value="" disabled>Add a role…</option>
                            <option v-for="role in addable" :key="role.id" :value="role.id">{{ role.name }}</option>
                        </select>
                    </label>
                    <label v-if="comparison.roles.length > 1" class="compare-toggle">
                        <input v-model="onlyDifferences" type="checkbox">
                        Only differences
                    </label>
                </div>

                <p v-if="comparison.roles.length < 2" class="compare-empty">
                    Pick {{ comparison.roles.length ? 'another role' : 'two roles' }} to compare (up to {{ maxRoles }}).
                </p>

                <div v-else class="compare-card">
                    <p v-if="!rows.length" class="compare-empty">These roles have the same permissions.</p>
                    <div v-else class="overflow-x-auto">
                        <table class="compare-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="compare-table__permission">Permission</th>
                                    <th v-for="role in comparison.roles" :key="role.id" scope="col" class="compare-table__role">
                                        <span class="compare-table__role-name">{{ role.name }}</span>
                                        <span class="compare-table__role-meta">
                                            {{ role.is_admin ? 'all permissions' : `${role.permissions_count} permissions` }}<template v-if="role.only_here">, {{ role.only_here }} only here</template>
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <template v-for="group in groups" :key="group.area">
                                    <tr class="compare-table__area-row">
                                        <th :colspan="comparison.roles.length + 1" scope="colgroup">{{ areaLabel(group.area) }}</th>
                                    </tr>
                                    <tr v-for="row in group.rows" :key="row.name" :class="{ 'compare-table__row--differs': !row.same }">
                                        <th scope="row" class="compare-table__permission">
                                            {{ row.name }}
                                            <span v-if="permissionHelp.permissions?.[row.name]" class="compare-table__help">{{ permissionHelp.permissions[row.name] }}</span>
                                        </th>
                                        <td v-for="(granted, index) in row.granted" :key="index" class="compare-table__cell">
                                            <span v-if="granted" class="compare-table__yes" aria-label="Has it">✓</span>
                                            <span v-else class="compare-table__no" aria-label="Does not have it">–</span>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </SettingsShell>
    </AuthenticatedLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import PageHeader from '@/Components/PageHeader.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

const props = defineProps({
    // { roles: [{ id, name, is_admin, permissions_count, only_here }], rows: [{ name, area, granted: [bool], same }] }
    comparison: { type: Object, required: true },
    permissionHelp: { type: Object, default: () => ({ areas: {}, permissions: {} }) },
    allRoles: { type: Array, default: () => [] },
    maxRoles: { type: Number, default: 4 },
});

const onlyDifferences = ref(true);

const selectedIds = computed(() => props.comparison.roles.map((role) => role.id));
const addable = computed(() => props.allRoles.filter((role) => !selectedIds.value.includes(role.id)));

const visit = (ids) => router.get(route('roles.compare'), { roles: ids }, { preserveScroll: true });
const add = (id) => visit([...selectedIds.value, Number(id)]);
const remove = (id) => visit(selectedIds.value.filter((selected) => selected !== id));

const rows = computed(() => props.comparison.rows.filter((row) => !onlyDifferences.value || !row.same));

// Consecutive rows of one area under its heading; rows come sorted by area.
const groups = computed(() => rows.value.reduce((list, row) => {
    const last = list[list.length - 1];
    if (last && last.area === row.area) {
        last.rows.push(row);
    } else {
        list.push({ area: row.area, rows: [row] });
    }
    return list;
}, []));

const AREA_LABELS = { isps: 'ISPs' };
const areaLabel = (area) => AREA_LABELS[area] ?? area.replace(/\b\w/g, (c) => c.toUpperCase());
</script>

<style scoped>
.compare-pickers {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.compare-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.25rem 0.25rem 0.25rem 0.75rem;
    border: 1px solid var(--border-primary);
    border-radius: 999px;
    background: var(--bg-card);
    font-size: 0.875rem;
}

.compare-chip__name {
    color: var(--text-primary);
}

.compare-chip__remove {
    width: 1.5rem;
    height: 1.5rem;
    border-radius: 999px;
    color: var(--text-secondary);
}

.compare-chip__remove:hover {
    background: var(--bg-hover);
    color: var(--text-primary);
}

.compare-add__select {
    padding: 0.3rem 2rem 0.3rem 0.75rem;
    border-radius: 999px;
    border: 1px dashed var(--border-primary);
    background-color: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.875rem;
}

.compare-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    margin-left: auto;
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.compare-empty {
    font-size: 0.875rem;
    color: var(--text-secondary);
}

.compare-card {
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    background: var(--bg-card);
    padding: 0.5rem 0;
}

.compare-card > .compare-empty {
    padding: 1rem 1.25rem;
}

.compare-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.compare-table th,
.compare-table td {
    padding: 0.5rem 1rem;
    text-align: left;
}

.compare-table thead th {
    position: sticky;
    top: 0;
    background: var(--bg-card);
    border-bottom: 1px solid var(--border-primary);
    vertical-align: bottom;
}

.compare-table__role,
.compare-table__cell {
    text-align: center !important;
    min-width: 8rem;
}

.compare-table__role-name {
    display: block;
    color: var(--text-primary);
    font-weight: 600;
}

.compare-table__role-meta,
.compare-table__help {
    display: block;
    font-size: 0.75rem;
    font-weight: 400;
    color: var(--text-secondary);
}

.compare-table__area-row th {
    padding-top: 1rem;
    font-size: 0.75rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-secondary);
}

.compare-table__permission {
    font-weight: 400;
    color: var(--text-primary);
}

.compare-table__row--differs {
    background: var(--bg-hover);
}

.compare-table__yes {
    color: var(--status-success);
    font-weight: 600;
}

.compare-table__no {
    color: var(--text-secondary);
}
</style>
