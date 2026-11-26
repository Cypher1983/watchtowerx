<template>
    <div class="summary-cards">
        <!-- First, because it is the question an operator opens the dashboard to answer. -->
        <div class="summary-card" :class="{ 'summary-card--alert': data.downNow > 0 }">
            <div class="sum-title">Down Now</div>
            <div class="sum-value" :class="{ 'sum-value--down': data.downNow > 0 }">{{ data.downNow }}</div>
            <div class="sum-delta" :class="data.downNow > 0 ? 'negative' : 'positive'">
                {{ data.downNow > 0 ? `${data.downNow} of ${data.sitesCount} sites down` : 'All sites up' }}
            </div>
            <div class="sum-meta">{{ data.sitesCountDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">
                <span>{{ data.uptimeLabel || 'Uptime (avg)' }}</span>
                <button
                    class="info-icon"
                    type="button"
                    :title="HELP.uptime"
                    :aria-label="HELP.uptime"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </button>
            </div>
            <div class="sum-value">{{ data.uptimeAvg }}</div>
            <div class="sum-delta">{{ data.uptimeDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">
                <span>Current Uptime (Today)</span>
                <button 
                    class="info-icon" 
                    type="button"
                    :title="HELP.currentUptime"
                    :aria-label="HELP.currentUptime"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </button>
            </div>
            <div class="sum-value">{{ data.currentUptime }}</div>
            <div class="sum-delta">{{ data.currentUptimeDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">
                <span>Incidents (24h)</span>
                <button 
                    class="info-icon" 
                    type="button"
                    :title="HELP.incidents"
                    :aria-label="HELP.incidents"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </button>
            </div>
            <div class="sum-value">{{ data.errors24h }}</div>
            <div class="sum-delta" :class="{ 'critical': data.errors24h > 0 }">
                {{ data.errors24h > 0 ? 'Incidents detected' : 'All clear' }}
            </div>
        </div>
        <div class="summary-card">
            <div class="sum-title">Emails Processed Today</div>
            <div class="sum-value">{{ data.emailsToday }}</div>
            <div class="sum-delta" :class="getEmailDeltaClass(data.emailsDelta)">{{ data.emailsDelta }}</div>
        </div>
    </div>
</template>

<script setup>
// The ⓘ buttons' explanations: shown as the tooltip, and used as the button's
// accessible name so screen readers announce the explanation itself.
const HELP = {
    uptime: 'Uptime over the selected date range, using a coverage-aware method. For each site, uptime is calculated from known status windows in the selected range. If no prior status exists before the range, unknown time before the first check is excluded. Site contributions are coverage-weighted so low-history or newly added sites do not disproportionately affect the overall average.',
    currentUptime: "Current uptime is calculated from the start of today until now. It tracks the time each monitored site has been in 'Up' status today, divided by the total time elapsed since midnight. This gives you real-time insight into today's system performance across all active sites.",
    incidents: "Incidents count the number of times a monitored site transitioned from 'Up' to 'Down' status in the last 24 hours. Each transition from healthy to unhealthy state is counted as one incident. This helps track service disruptions and stability across all monitored sites.",
};

defineProps({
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
    display: flex;
    gap: 12px;
    width: 100%;
}

.summary-card {
    flex: 1;
    padding: 12px;
    background: var(--bg-card);
    border-radius: 10px;
    border: 1px solid var(--border-primary);
}

.sum-title {
    font-size: 12px;
    color: var(--text-secondary);
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.info-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--text-secondary);
    opacity: 0.6;
    transition: opacity 0.2s ease, color 0.2s ease;
    cursor: help;
    background: none;
    border: none;
    padding: 0;
}

.info-icon:hover {
    opacity: 1;
    color: var(--text-accent);
}

.sum-value {
    font-size: 20px;
    font-weight: 700;
    margin-top: 6px;
    color: var(--text-primary);
}

.sum-delta {
    font-size: 12px;
    color: var(--text-accent);
    margin-top: 6px;
}

.summary-card--alert {
    border-color: var(--status-error);
    box-shadow: inset 4px 0 0 var(--status-error);
}

.sum-value--down {
    color: var(--status-error);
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
        flex-direction: column;
        gap: 8px;
    }
    
    .summary-card {
        padding: 10px;
    }
    
    .sum-value {
        font-size: 18px;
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