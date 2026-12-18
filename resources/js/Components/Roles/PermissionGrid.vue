<script setup>
import { computed, ref } from 'vue';

// Permissions as a grid of areas (rows) against actions (columns), with a
// select-all for each row and column. Names that don't fit a column are listed
// under the grid, so every permission stays reachable.
const props = defineProps({
    // { Group: [{ name: 'view isps', formatted_name: 'View Isps' }, ...], ... } as the role pages receive it.
    permissions: { type: Object, required: true },
    // { areas: { 'isps': '…' }, permissions: { 'toggle isps': '…' } } from PermissionCatalog.
    help: { type: Object, default: () => ({ areas: {}, permissions: {} }) },
});

// The permission names that are ticked.
const selected = defineModel({ type: Array, required: true });

const ACTIONS = ['view', 'create', 'update', 'delete', 'export', 'toggle'];
const ACTION_LABELS = { view: 'View', create: 'Create', update: 'Edit', delete: 'Delete', export: 'Export', toggle: 'Toggle' };

const all = computed(() => Object.values(props.permissions).flat());

// Area names that title case gets wrong.
const AREA_LABELS = { isps: 'ISPs' };

const capitalise = (text) => text.replace(/\b\w/g, (c) => c.toUpperCase());

// "view monitored systems" -> action "view", area "monitored systems".
// "force delete …" is its own action, not "force" plus a delete.
const parsed = computed(() => all.value.map((permission) => {
    const [first, ...rest] = permission.name.split(' ');
    const inGrid = ACTIONS.includes(first) && rest.length > 0;
    return { ...permission, action: inGrid ? first : null, area: inGrid ? rest.join(' ') : null };
}));

// Filters areas and other permissions by their name or description.
const search = ref('');
const term = computed(() => search.value.trim().toLowerCase());
const areaHelp = (area) => props.help.areas?.[area] ?? '';
const permissionHelp = (name) => props.help.permissions?.[name] ?? '';

const allRows = computed(() => {
    const byArea = new Map();
    for (const permission of parsed.value.filter((p) => p.action)) {
        if (!byArea.has(permission.area)) byArea.set(permission.area, { area: permission.area, label: AREA_LABELS[permission.area] ?? capitalise(permission.area), cells: {} });
        byArea.get(permission.area).cells[permission.action] = permission.name;
    }
    return [...byArea.values()];
});

const rows = computed(() => (term.value === ''
    ? allRows.value
    : allRows.value.filter((row) => [row.label, row.area, areaHelp(row.area), ...Object.values(row.cells).map(permissionHelp)]
        .some((text) => text.toLowerCase().includes(term.value)))));

// Columns come from every area, so filtering never shifts them.
const columns = computed(() => ACTIONS.filter((action) => allRows.value.some((row) => row.cells[action])));

const others = computed(() => parsed.value
    .filter((p) => !p.action)
    .filter((p) => term.value === '' || `${p.name} ${permissionHelp(p.name)}`.toLowerCase().includes(term.value)));

const isOn = (name) => selected.value.includes(name);

function setMany(names, on) {
    const current = new Set(selected.value);
    names.forEach((name) => (on ? current.add(name) : current.delete(name)));
    selected.value = [...current];
}

const toggle = (name) => setMany([name], !isOn(name));

// Select-all state for a set of names: all, some (indeterminate) or none.
const stateOf = (names) => {
    const on = names.filter(isOn).length;
    return { checked: names.length > 0 && on === names.length, indeterminate: on > 0 && on < names.length };
};

const rowNames = (row) => Object.values(row.cells);
const columnNames = (action) => rows.value.map((row) => row.cells[action]).filter(Boolean);
</script>

<template>
    <div class="permission-grid">
        <input
            v-model="search"
            type="search"
            class="permission-grid__search"
            placeholder="Find a permission"
            aria-label="Find a permission"
        />
        <p v-if="term && !rows.length && !others.length" class="permission-grid__empty">No permission matches “{{ search }}”.</p>

        <div v-show="rows.length" class="permission-grid__scroll">
            <table class="permission-grid__table">
                <thead>
                    <tr>
                        <th scope="col" class="permission-grid__area-head">Area</th>
                        <th v-for="action in columns" :key="action" scope="col">
                            <label class="permission-grid__col-label">
                                <input
                                    type="checkbox"
                                    :checked="stateOf(columnNames(action)).checked"
                                    :indeterminate="stateOf(columnNames(action)).indeterminate"
                                    :aria-label="`${ACTION_LABELS[action]}: all areas`"
                                    @change="setMany(columnNames(action), $event.target.checked)"
                                />
                                {{ ACTION_LABELS[action] }}
                            </label>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.area">
                        <th scope="row" class="permission-grid__area">
                            <label class="permission-grid__row-label">
                                <input
                                    type="checkbox"
                                    :checked="stateOf(rowNames(row)).checked"
                                    :indeterminate="stateOf(rowNames(row)).indeterminate"
                                    :aria-label="`${row.label}: all actions`"
                                    @change="setMany(rowNames(row), $event.target.checked)"
                                />
                                {{ row.label }}
                            </label>
                            <span v-if="areaHelp(row.area)" class="permission-grid__help">{{ areaHelp(row.area) }}</span>
                        </th>
                        <td v-for="action in columns" :key="action">
                            <input
                                v-if="row.cells[action]"
                                type="checkbox"
                                :checked="isOn(row.cells[action])"
                                :aria-label="`${ACTION_LABELS[action]} ${row.label.toLowerCase()}`"
                                :title="permissionHelp(row.cells[action]) || undefined"
                                @change="toggle(row.cells[action])"
                            />
                            <span v-else class="permission-grid__none" aria-hidden="true">—</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <fieldset v-if="others.length" class="permission-grid__others">
            <legend>Other permissions</legend>
            <label v-for="permission in others" :key="permission.name" class="permission-grid__other">
                <input type="checkbox" :checked="isOn(permission.name)" @change="toggle(permission.name)" />
                <span>
                    {{ capitalise(permission.name) }}
                    <span v-if="permissionHelp(permission.name)" class="permission-grid__help">{{ permissionHelp(permission.name) }}</span>
                </span>
            </label>
        </fieldset>
    </div>
</template>

<style scoped>
.permission-grid {
    display: flex;
    flex-direction: column;
    gap: 1.25rem;
}

.permission-grid__scroll {
    overflow-x: auto;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
}

.permission-grid__table {
    width: 100%;
    min-width: 36rem;
    border-collapse: collapse;
    font-size: 0.875rem;
}

.permission-grid__table th,
.permission-grid__table td {
    padding: 0.625rem 0.75rem;
    border-top: 1px solid var(--border-primary);
    text-align: center;
}

.permission-grid__table thead th {
    border-top: 0;
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.permission-grid__area-head,
.permission-grid__area {
    text-align: left !important;
}

.permission-grid__area {
    color: var(--text-primary);
    font-weight: 500;
}

.permission-grid__col-label,
.permission-grid__row-label,
.permission-grid__other {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}

.permission-grid__table input[type='checkbox'],
.permission-grid__others input[type='checkbox'] {
    width: 1.125rem;
    height: 1.125rem;
    accent-color: var(--btn-primary-bg);
    cursor: pointer;
}

.permission-grid__search {
    max-width: 20rem;
    font-size: 0.875rem;
    padding: 0.5rem 0.75rem;
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    background: var(--surface-subtle);
    color: var(--text-primary);
}

.permission-grid__empty {
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.permission-grid__help {
    display: block;
    margin-top: 0.125rem;
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 400;
    line-height: 1.35;
}

.permission-grid__none {
    color: var(--text-muted);
}

.permission-grid__table tbody tr:hover {
    background: var(--bg-hover);
}

.permission-grid__others {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 16rem), 1fr));
    gap: 0.5rem 1rem;
    margin: 0;
    padding: 0.875rem 1rem;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
}

.permission-grid__others legend {
    padding: 0 0.375rem;
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

.permission-grid__other {
    color: var(--text-primary);
    font-size: 0.875rem;
}
</style>
