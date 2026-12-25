<script setup>
import { reactive, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import Pagination from '@/Components/Pagination.vue';
import { useDateTime } from '@/composables/useDateTime.js';

// Who changed what, newest first. Each row opens its changes, old → new.
const props = defineProps({
    entries: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    types: { type: Array, default: () => [] },
    people: { type: Array, default: () => [] },
});

const { formatDateTime } = useDateTime();

const form = reactive({
    q: props.filters.q ?? '',
    type: props.filters.type ?? '',
    user: props.filters.user ?? '',
    // One record's entries, set by the History tab's link; cleared by changing the kind.
    subject: props.filters.subject ?? '',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});

const apply = () => {
    const query = Object.fromEntries(Object.entries(form).filter(([, value]) => value !== '' && value !== null));
    router.get(route('audit-log.index'), query, { preserveState: true, preserveScroll: true });
};

const reset = () => {
    Object.keys(form).forEach((key) => { form[key] = ''; });
    apply();
};

const open = ref(null);
const toggle = (id) => { open.value = open.value === id ? null : id; };

// Readable names for the kinds of record.
const TYPE_LABELS = {
    MonitoredSystem: 'Site',
    Server: 'Server',
    Isp: 'ISP',
    User: 'User',
    Role: 'Role',
    EnvironmentAlertPolicy: 'Alert policy',
    TelegramAlertRoute: 'Alert channel',
    TelegramConfig: 'Telegram channel',
    AlertContact: 'Alert contact',
    ScheduledTask: 'Scheduled task',
    Config: 'Settings',
    EmailMailbox: 'Email monitor',
    EmailRoutingRule: 'Email rule',
    AlertSound: 'Alert sound',
    PersonalAccessToken: 'API token',
    MonitoredSystemCronJob: 'Cron job',
};
const typeLabel = (type) => TYPE_LABELS[type] ?? type;

// Pages a record can be opened on.
const SUBJECT_ROUTES = {
    MonitoredSystem: 'monitored-sites.show',
    Server: 'servers.show',
    Isp: 'isps.show',
    User: 'users.show',
    Role: 'roles.show',
};
const subjectHref = (entry) => {
    const name = SUBJECT_ROUTES[entry.subject_type];
    return name && entry.subject_id && entry.event !== 'force deleted' ? route(name, entry.subject_id) : null;
};

const show = (value) => {
    if (value === null || value === undefined || value === '') return '—';
    if (Array.isArray(value)) return value.length ? value.join(', ') : '(none)';
    if (typeof value === 'object') return JSON.stringify(value);
    if (typeof value === 'boolean') return value ? 'Yes' : 'No';
    return String(value);
};

const changeCount = (entry) => Object.keys(entry.changes ?? {}).length;

const EVENT_TONES = {
    created: 'text-green-400 bg-green-400/10 border-green-400/20',
    updated: 'text-blue-400 bg-blue-400/10 border-blue-400/20',
    deleted: 'text-red-400 bg-red-400/10 border-red-400/20',
    'force deleted': 'text-red-400 bg-red-400/10 border-red-400/20',
    restored: 'text-yellow-400 bg-yellow-400/10 border-yellow-400/20',
};
</script>

<template>
    <Head title="Audit log" />

    <AuthenticatedLayout>
        <template #header>
            <h1 class="text-xl font-semibold text-light">Audit log</h1>
            <p class="text-sm text-muted mt-1">Who changed sites, servers, users, roles and settings, and what changed</p>
        </template>

        <SettingsShell>
            <div class="flex flex-col gap-4">
                <form class="audit-filters" @submit.prevent="apply">
                    <label class="audit-filter audit-filter--grow">
                        <span>Search</span>
                        <input v-model="form.q" type="search" placeholder="Record or person" class="audit-input">
                    </label>
                    <label class="audit-filter">
                        <span>Kind</span>
                        <select v-model="form.type" class="audit-input" @change="form.subject = ''">
                            <option value="">All</option>
                            <option v-for="type in types" :key="type" :value="type">{{ typeLabel(type) }}</option>
                        </select>
                    </label>
                    <label class="audit-filter">
                        <span>Person</span>
                        <select v-model="form.user" class="audit-input">
                            <option value="">Anyone</option>
                            <option v-for="person in people" :key="person.id" :value="person.id">{{ person.name }}</option>
                        </select>
                    </label>
                    <label class="audit-filter">
                        <span>From</span>
                        <input v-model="form.from" type="date" class="audit-input">
                    </label>
                    <label class="audit-filter">
                        <span>To</span>
                        <input v-model="form.to" type="date" class="audit-input">
                    </label>
                    <div class="flex items-end gap-2">
                        <button type="submit" class="audit-button audit-button--primary">Filter</button>
                        <button type="button" class="audit-button" @click="reset">Clear</button>
                    </div>
                </form>

                <p v-if="form.subject && form.type" class="text-sm text-muted">
                    Showing one {{ typeLabel(form.type).toLowerCase() }}'s entries.
                    <button type="button" class="text-(--text-accent) hover:underline" @click="form.subject = ''; apply()">Show every {{ typeLabel(form.type).toLowerCase() }}</button>
                </p>

                <div class="bg-dark-card rounded-lg border border-(--border-primary) overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-(--surface-subtle) border-b border-(--border-primary)">
                                <tr>
                                    <th scope="col" class="audit-th">When</th>
                                    <th scope="col" class="audit-th">Who</th>
                                    <th scope="col" class="audit-th">Action</th>
                                    <th scope="col" class="audit-th">Record</th>
                                    <th scope="col" class="audit-th">Changes</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-(--border-primary)">
                                <tr v-if="!entries.data.length">
                                    <td colspan="5" class="px-4 py-8 text-center text-muted">No changes recorded{{ Object.keys(filters).length ? ' for these filters' : ' yet' }}.</td>
                                </tr>
                                <template v-for="entry in entries.data" :key="entry.id">
                                    <tr class="align-top">
                                        <td class="audit-td whitespace-nowrap text-muted">{{ formatDateTime(entry.created_at) }}</td>
                                        <td class="audit-td text-light">
                                            {{ entry.user_name ?? 'Unknown' }}
                                            <div v-if="entry.ip_address" class="text-xs text-muted">{{ entry.ip_address }}</div>
                                        </td>
                                        <td class="audit-td">
                                            <span class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full border capitalize" :class="EVENT_TONES[entry.event] ?? EVENT_TONES.updated">{{ entry.event }}</span>
                                        </td>
                                        <td class="audit-td">
                                            <span class="text-xs text-muted">{{ typeLabel(entry.subject_type) }}</span>
                                            <div class="text-light">
                                                <Link v-if="subjectHref(entry)" :href="subjectHref(entry)" class="hover:underline">{{ entry.subject_label ?? `#${entry.subject_id}` }}</Link>
                                                <span v-else>{{ entry.subject_label ?? (entry.subject_id ? `#${entry.subject_id}` : '—') }}</span>
                                            </div>
                                        </td>
                                        <td class="audit-td">
                                            <button
                                                v-if="changeCount(entry)"
                                                type="button"
                                                class="text-blue-400 hover:text-blue-300 text-xs"
                                                :aria-expanded="open === entry.id"
                                                @click="toggle(entry.id)"
                                            >
                                                {{ changeCount(entry) }} {{ changeCount(entry) === 1 ? 'field' : 'fields' }}: {{ Object.keys(entry.changes).join(', ') }}
                                            </button>
                                            <span v-else class="text-xs text-muted">—</span>
                                        </td>
                                    </tr>
                                    <tr v-if="open === entry.id">
                                        <td colspan="5" class="px-4 pb-4">
                                            <table class="audit-changes">
                                                <thead>
                                                    <tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr>
                                                </thead>
                                                <tbody>
                                                    <tr v-for="(change, field) in entry.changes" :key="field">
                                                        <th scope="row">{{ field }}</th>
                                                        <td class="text-red-300 break-all">{{ show(change.old) }}</td>
                                                        <td class="text-green-300 break-all">{{ show(change.new) }}</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <Pagination :links="entries.links" :from="entries.from ?? 0" :to="entries.to ?? 0" :total="entries.total" />
                </div>
            </div>
        </SettingsShell>
    </AuthenticatedLayout>
</template>

<style scoped>
.audit-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 0.75rem;
    padding: 1rem;
    border-radius: 12px;
    background: var(--bg-card);
    border: 1px solid var(--border-primary);
}

.audit-filter {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    font-size: 0.75rem;
    color: var(--text-secondary);
}

.audit-filter--grow {
    flex: 1 1 14rem;
}

.audit-input {
    padding: 0.4rem 0.5rem;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    background: var(--bg-card);
    color: var(--text-primary);
    font-size: 0.8125rem;
}

.audit-button {
    padding: 0.45rem 0.9rem;
    border-radius: 6px;
    border: 1px solid var(--btn-default-border);
    color: var(--text-primary);
    font-size: 0.8125rem;
}

.audit-button--primary {
    background: var(--accent-primary, #238636);
    border-color: transparent;
    color: #fff;
}

.audit-th {
    padding: 0.75rem 1rem;
    text-align: left;
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.audit-td {
    padding: 0.75rem 1rem;
}

.audit-changes {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.8125rem;
}

.audit-changes th,
.audit-changes td {
    padding: 0.4rem 0.5rem;
    border-bottom: 1px solid var(--border-secondary);
    text-align: left;
}

.audit-changes thead th {
    color: var(--text-muted);
    font-weight: 500;
    font-size: 0.75rem;
}
</style>
