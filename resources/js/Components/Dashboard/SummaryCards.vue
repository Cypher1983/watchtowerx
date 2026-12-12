<template>
    <div class="summary-cards">
        <!-- First, because it is the question an operator opens the dashboard to answer. -->
        <div class="summary-card" :class="{ 'summary-card--alert': data.downNow > 0 }">
            <div class="sum-title">Down Now</div>
            <Link v-if="data.downNow > 0 && links.downNow" :href="links.downNow" class="sum-value sum-value--link sum-value--down">
                {{ data.downNow }}<span class="sr-only"> down: show the sites that are down</span>
            </Link>
            <div v-else class="sum-value" :class="{ 'sum-value--down': data.downNow > 0 }">{{ data.downNow }}</div>
            <div class="sum-delta" :class="data.downNow > 0 ? 'negative' : 'positive'">
                {{ data.downNow > 0 ? `${data.downNow} of ${data.sitesCount} sites down` : 'All sites up' }}
            </div>
            <div class="sum-meta">{{ data.sitesCountDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">
                <span>{{ data.uptimeLabel || 'Uptime (avg)' }}</span>
                <InfoTip :text="HELP.uptime" label="About uptime" />
            </div>
            <div class="sum-value">{{ data.uptimeAvg }}</div>
            <div class="sum-delta">{{ data.uptimeDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">
                <span>Current Uptime (Today)</span>
                <InfoTip :text="HELP.currentUptime" label="About current uptime" />
            </div>
            <div class="sum-value">{{ data.currentUptime }}</div>
            <div class="sum-delta">{{ data.currentUptimeDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">
                <span>Incidents (24h)</span>
                <InfoTip :text="HELP.incidents" label="About incidents" />
            </div>
            <div class="sum-value">{{ data.errors24h }}</div>
            <div class="sum-delta" :class="{ 'critical': data.errors24h > 0 }">
                {{ data.errors24h > 0 ? 'Incidents detected' : 'All clear' }}
            </div>
        </div>
        <div class="summary-card" :class="{ 'summary-card--warn': data.cronNeedingAttention > 0 }">
            <div class="sum-title">
                <span>Cron Jobs</span>
                <InfoTip :text="HELP.cron" label="About cron jobs" />
            </div>
            <a v-if="data.cronNeedingAttention > 0 && links.cron" :href="links.cron" class="sum-value sum-value--link sum-value--warn">
                {{ data.cronNeedingAttention }}<span class="sr-only"> cron jobs need attention: show them in System Health</span>
            </a>
            <div v-else class="sum-value" :class="{ 'sum-value--warn': data.cronNeedingAttention > 0 }">{{ data.cronNeedingAttention }}</div>
            <div class="sum-delta" :class="cronDeltaClass(data)">{{ cronDelta(data) }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">Emails Processed Today</div>
            <div class="sum-value">{{ data.emailsToday }}</div>
            <div class="sum-delta" :class="getEmailDeltaClass(data.emailsDelta)">{{ data.emailsDelta }}</div>
        </div>
    </div>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';
import InfoTip from '@/Components/InfoTip.vue';
// The ⓘ explanations, shown on click/Enter by InfoTip.
const HELP = {
    uptime: 'Uptime over the selected date range, using a coverage-aware method. For each site, uptime is calculated from known status windows in the selected range. If no prior status exists before the range, unknown time before the first check is excluded. Site contributions are coverage-weighted so low-history or newly added sites do not disproportionately affect the overall average.',
    currentUptime: "Current uptime is calculated from the start of today until now. It tracks the time each monitored site has been in 'Up' status today, divided by the total time elapsed since midnight. This gives you real-time insight into today's system performance across all active sites.",
    incidents: "Incidents count the number of times a monitored site transitioned from 'Up' to 'Down' status in the last 24 hours. Each transition from healthy to unhealthy state is counted as one incident. This helps track service disruptions and stability across all monitored sites.",
    cron: "The cron jobs that need attention: their last run failed or was interrupted, or they missed their schedule. Only jobs wrapped with beaconx-cron on an app's server are reported; the System Health table names them.",
};

// "2 of 14 need attention", "All 14 fine", or "None reported" before any job is wrapped.
function cronDelta({ cronNeedingAttention = 0, cronTotal = 0 }) {
    if (cronTotal === 0) return 'None reported';
    if (cronNeedingAttention > 0) return `${cronNeedingAttention} of ${cronTotal} need attention`;
    return `All ${cronTotal} fine`;
}

function cronDeltaClass({ cronNeedingAttention = 0, cronTotal = 0 }) {
    if (cronTotal === 0) return 'neutral';
    return cronNeedingAttention > 0 ? 'critical' : 'positive';
}

defineProps({
    // Where a figure leads when it needs attention: { downNow: url, cron: '#id' }.
    links: {
        type: Object,
        default: () => ({}),
    },
    data: {
        type: Object,
        default: () => ({
            // sitesCount: 12,
            // sitesCountDelta: '+2 this week',
            // emailsToday: '8,420',
            // emailsDelta: '+6% vs yesterday',
            // uptimeAvg: '99.92%',
            // uptimeDelta: 'Stable',
            // activeAlerts: 3,
            // criticalAlerts: 2
        })
    }
});

function getEmailDeltaClass(deltaText) {
    if (deltaText.includes('+') && deltaText.includes('%')) {
        return 'positive';
    } else if (deltaText.includes('-') && deltaText.includes('%')) {
        return 'negative';
    } else if (deltaText.includes('New activity')) {
        return 'positive';
    } else if (deltaText.includes('No data')) {
        return 'neutral';
    }
    return '';
}
</script>

<style scoped>
.summary-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
    width: 100%;
}

.summary-card {
    padding: 14px 16px;
    background: var(--bg-card);
    border-radius: 10px;
    border: 1px solid var(--border-primary);
}

.sum-title {
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--text-secondary);
    display: flex;
    align-items: center;
    justify-content: space-between;
}



/* Fixed-width digits so numbers line up and don't jump on refresh. */
.sum-value {
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 26px;
    font-weight: 500;
    font-variant-numeric: tabular-nums;
    margin-top: 6px;
    color: var(--text-primary);
}

.sum-delta {
    font-size: 12px;
    color: var(--text-accent);
    margin-top: 6px;
}

.summary-card--alert {
    border-color: color-mix(in srgb, var(--status-error) 45%, transparent);
    background: color-mix(in srgb, var(--status-error) 10%, var(--bg-solid));
}

.sum-value--link {
    display: block;
    width: fit-content;
    text-decoration: underline;
    text-decoration-thickness: 1px;
    text-underline-offset: 4px;
}

.sum-value--link:hover {
    text-decoration-thickness: 2px;
}

.sum-value--down {
    color: var(--status-error);
}

.summary-card--warn {
    border-color: color-mix(in srgb, var(--status-warning) 45%, transparent);
    background: color-mix(in srgb, var(--status-warning) 8%, var(--bg-solid));
}

.sum-value--warn {
    color: var(--status-warning);
}

.sum-meta {
    font-size: 11px;
    color: var(--text-secondary);
    margin-top: 2px;
}

.sum-delta.critical {
    color: var(--status-warning);
}

.sum-delta.positive {
    color: var(--status-success);
}

.sum-delta.negative {
    color: var(--status-error);
}

.sum-delta.neutral {
    color: var(--text-secondary);
}

@media (max-width: 768px) {
    .summary-cards {
        gap: 8px;
    }
    
    .summary-card {
        padding: 10px;
    }
    
    .sum-value {
        font-size: 22px;
    }
}

@media (max-width: 480px) {
    .summary-cards {
        gap: 6px;
    }
    
    .summary-card {
        padding: 8px;
    }
    
    .sum-title {
        font-size: 11px;
    }
    
    .sum-value {
        font-size: 16px;
        margin-top: 4px;
    }
    
    .sum-delta {
        font-size: 11px;
        margin-top: 4px;
    }
}
</style>