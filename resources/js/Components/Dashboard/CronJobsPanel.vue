<script setup>
import { ref } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';
import CronJobSettings from '@/Components/Site/CronJobSettings.vue';

defineProps({
    jobs: { type: Array, default: () => [] },
    // With both, each job gets a Settings button (CronJobSettings).
    siteId: { type: Number, default: null },
    canEdit: { type: Boolean, default: false },
});

const editing = ref(null);

const { formatDateTime, formatRelative } = useDateTime();

const STATUS_LABELS = {
    failed: 'Failed',
    interrupted: 'Interrupted',
    overdue: 'Overdue',
    running: 'Running',
    success: 'OK',
};

// The problem outranks the last run's status: an overdue job's last run may have succeeded.
const badge = (job) => {
    const key = job.problem ?? job.status;

    return {
        label: STATUS_LABELS[key] ?? 'Never run',
        tone: job.problem ? 'error' : (job.status === 'running' ? 'info' : (job.status ? 'success' : 'muted')),
    };
};

const duration = (ms) => {
    if (ms == null) return '—';
    const seconds = Math.round(ms / 1000);
    if (seconds < 60) return `${seconds}s`;
    const minutes = Math.floor(seconds / 60);
    if (minutes < 60) return `${minutes}m ${seconds % 60}s`;

    return `${Math.floor(minutes / 60)}h ${minutes % 60}m`;
};

// One square per day of the job's recorded runs (CronJobHistoryService): red with any
// failure, green with only successes, empty without a recorded run.
const dayTone = (day) => (day.failures > 0 ? 'error' : (day.successes > 0 ? 'success' : 'none'));
const dayTitle = (day) => {
    const runs = day.successes + day.failures;
    if (runs === 0) return `${day.date}: no recorded runs`;

    return `${day.date}: ${day.successes} succeeded${day.failures ? `, ${day.failures} failed` : ''}`;
};
const rate = (value) => (value == null ? '—' : `${value}%`);
</script>

<template>
    <section v-if="jobs.length" class="cron-jobs">
        <h3 class="section-title">
            Cron Jobs
            <span class="section-hint">reported by beaconx-cron</span>
        </h3>

        <div class="table-wrap">
            <table class="cron-table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Status</th>
                        <th>Last run</th>
                        <th>Duration</th>
                        <th title="The job's exit code: 0 is success, 128 + n killed by signal n, 127 could not start">Exit</th>
                        <th>Last success</th>
                        <th title="Recorded runs per day, oldest first">Last 14 days</th>
                        <th title="The share of recorded runs that succeeded over 7 and 30 days">Success 7 d / 30 d</th>
                        <th>Schedule</th>
                        <th v-if="canEdit && siteId"><span class="sr-only">Settings</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="job in jobs" :key="job.name" :class="{ 'is-stale': !job.still_reported }">
                        <td class="job-name">
                            {{ job.display_name || job.name }}
                            <span v-if="job.criticality === 'high' || job.criticality === 'critical'" class="job-flag" :class="`job-flag--${job.criticality}`">{{ job.criticality }}</span>
                            <span v-if="job.muted" class="job-flag job-flag--muted" title="This job's alerts are muted">muted</span>
                            <span v-if="job.display_name" class="job-host">{{ job.name }}</span>
                            <span v-if="job.owner" class="job-host">Owner: {{ job.owner }}</span>
                            <span v-if="job.hostname" class="job-host">{{ job.hostname }}</span>
                            <span
                                v-if="!job.still_reported"
                                class="job-stale"
                                :title="`Not in the latest beacon; last reported ${formatDateTime(job.last_reported_at)}`"
                            >no longer reported</span>
                        </td>
                        <td>
                            <span class="status-badge" :class="`tone--${badge(job).tone}`">{{ badge(job).label }}</span>
                        </td>
                        <td :title="job.started_at ? formatDateTime(job.started_at) : ''">
                            {{ job.started_at ? formatRelative(job.started_at) : '—' }}
                        </td>
                        <td>{{ duration(job.duration_ms) }}</td>
                        <td :class="{ 'tone-text--error': job.exit_code != null && job.exit_code !== 0 }">
                            {{ job.exit_code ?? '—' }}
                        </td>
                        <td :title="job.last_success_at ? formatDateTime(job.last_success_at) : ''">
                            {{ job.last_success_at ? formatRelative(job.last_success_at) : 'never' }}
                        </td>
                        <td>
                            <span v-if="job.history" class="run-strip" role="img" :aria-label="`Runs over the last 14 days for ${job.name}`">
                                <span
                                    v-for="day in job.history.days"
                                    :key="day.date"
                                    class="run-day"
                                    :class="`run-day--${dayTone(day)}`"
                                    :title="dayTitle(day)"
                                ></span>
                            </span>
                            <span v-else class="muted" title="Runs are recorded from now on">no history yet</span>
                        </td>
                        <td>
                            <template v-if="job.history">{{ rate(job.history.rates[7]) }} / {{ rate(job.history.rates[30]) }}</template>
                            <span v-else class="muted">—</span>
                        </td>
                        <td>
                            <code v-if="job.schedule" class="job-schedule">{{ job.schedule }}</code>
                            <span v-else class="muted" title="Set cron_jobs in the client's config/beacon.php to catch missed runs">not set</span>
                        </td>
                        <td v-if="canEdit && siteId">
                            <button type="button" class="job-settings" @click="editing = job">Settings</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <CronJobSettings v-if="canEdit && siteId" :job="editing" :site-id="siteId" @close="editing = null" />
    </section>
</template>

<style scoped>
.cron-jobs {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
}

.section-title {
    margin: 0 0 12px;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.section-hint {
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--text-secondary);
}

.table-wrap {
    overflow-x: auto;
}

.cron-table {
    width: 100%;
    border-collapse: collapse;
    font-size: var(--text-sm);
}

.cron-table th {
    text-align: left;
    font-size: var(--text-xs);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-secondary);
    padding: 8px 10px;
    border-bottom: 1px solid var(--border-secondary);
    white-space: nowrap;
}

.cron-table td {
    padding: 8px 10px;
    color: var(--text-primary);
    border-bottom: 1px solid var(--border-secondary);
    white-space: nowrap;
}

.cron-table tbody tr:last-child td {
    border-bottom: none;
}

.is-stale td {
    opacity: 0.55;
}

.job-name {
    font-weight: 600;
}

.job-host,
.job-stale {
    display: block;
    font-size: var(--text-xs);
    font-weight: 400;
    color: var(--text-secondary);
}

.job-stale {
    color: var(--status-warning);
}

.job-schedule {
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.muted {
    color: var(--text-secondary);
}

.status-badge {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: var(--radius-xs);
    border: 1px solid transparent;
}

.tone--success { color: var(--status-success); background: color-mix(in srgb, var(--status-success) 12%, transparent); border-color: color-mix(in srgb, var(--status-success) 25%, transparent); }
.tone--error   { color: var(--status-error);   background: color-mix(in srgb, var(--status-error) 12%, transparent);   border-color: color-mix(in srgb, var(--status-error) 25%, transparent); }
.tone--info    { color: var(--text-accent);    background: color-mix(in srgb, var(--text-accent) 12%, transparent);    border-color: color-mix(in srgb, var(--text-accent) 25%, transparent); }
.tone--muted   { color: var(--text-secondary); background: color-mix(in srgb, var(--text-secondary) 12%, transparent); border-color: color-mix(in srgb, var(--text-secondary) 25%, transparent); }

.run-strip {
    display: inline-flex;
    gap: 2px;
    vertical-align: middle;
}

.run-day {
    width: 8px;
    height: 16px;
    border-radius: 2px;
    background: color-mix(in srgb, var(--text-secondary) 18%, transparent);
}

.run-day--success { background: var(--status-success); }
.run-day--error   { background: var(--status-error); }

.job-flag {
    display: inline-block;
    margin-left: 6px;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    padding: 0 5px;
    border-radius: var(--radius-xs);
    color: var(--text-secondary);
    border: 1px solid var(--border-secondary);
}

.job-flag--high { color: var(--status-warning); border-color: var(--status-warning); }
.job-flag--critical { color: var(--status-error); border-color: var(--status-error); }

.job-settings {
    font-size: var(--text-xs);
    color: var(--text-accent);
    background: none;
    border: none;
    cursor: pointer;
}

.job-settings:hover {
    text-decoration: underline;
}

/* Qualified by the cell, or .cron-table td's colour wins */
.cron-table td.tone-text--error {
    color: var(--status-error);
    font-weight: 600;
}
</style>
