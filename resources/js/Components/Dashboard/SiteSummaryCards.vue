<template>
    <div class="summary-cards">
        <!-- Status Card -->
        <div class="summary-card">
            <div class="sum-title">Status</div>
            <div class="sum-value">
                <!-- Only a known Offline is red; Unknown (no data yet) is neutral. -->
                <span :class="{ Online: 'status-up', Offline: 'status-down' }[data.siteStatus] ?? 'status-unknown'">
                    {{ data.siteStatus }}
                </span>
            </div>
            <div class="sum-delta">
                Last checked: {{ formatDate(props.data.lastChecked) }}
            </div>
        </div>

        <!-- Uptime / Missed Beacons Card -->
        <div class="summary-card">
            <div class="sum-title">
                <span>{{ data.isBeaconOnly ? 'Missed Beacons (30 days)' : 'Uptime (30 days)' }}</span>
                <button
                    class="info-icon"
                    type="button"
                    :title="uptimeHelp"
                    :aria-label="uptimeHelp"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </button>
            </div>
            <div class="sum-value">{{ data.siteUptime }}</div>
            <div class="sum-delta">
                {{ data.totalAlerts }} total alerts
            </div>
        </div>

        <!-- Current Uptime Card -->
        <div v-if="!data.isBeaconOnly" class="summary-card">
            <div class="sum-title">
                <span>Current Uptime (Today)</span>
                <button
                    class="info-icon"
                    type="button"
                    :title="CURRENT_UPTIME_HELP"
                    :aria-label="CURRENT_UPTIME_HELP"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                    </svg>
                </button>
            </div>
            <div class="sum-value">{{ data.currentUptime }}</div>
            <div class="sum-delta">
                Real-time status
            </div>
        </div>

        <!-- Response Time Card -->
        <div v-if="data.responseTimeAvg !== 'N/A'" class="summary-card">
            <div class="sum-title">Avg Response Time</div>
            <div class="sum-value">{{ data.responseTimeAvg }}</div>
            <div class="sum-delta">
                ISP: {{ data.ispName }}
            </div>
        </div>

        <!-- Errors Card -->
        <div class="summary-card">
            <div class="sum-title">Incidents (24h)</div>
            <div class="sum-value">{{ data.errors24h }}</div>
            <div class="sum-delta" :class="{ 'critical': data.errors24h > 0 }">
                {{ data.errors24h > 0 ? 'Incidents detected' : 'All clear' }}
            </div>
        </div>

        <!-- Beacon Status Card -->
        <!-- <div class="summary-card">
            <div class="sum-title">Beacon Status</div>
            <div class="sum-value">
                <span :class="data.latest_health ? 'status-up' : 'status-down'">
                    {{ data.latest_health ? 'Active' : 'Inactive' }}
                </span>
            </div>
            <div class="sum-delta">
                {{ data.latest_health ? 'Monitoring active' : 'No beacon data' }}
            </div>
        </div> -->
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime } = useDateTime();

const props = defineProps({
    data: {
        type: Object,
        default: () => ({
            siteName: 'Unknown Site',
            siteUrl: '',
            siteStatus: 'Unknown',
            isBeaconOnly: false,
            siteUptime: '0%',
            currentUptime: '0%',
            lastChecked: 'Never',
            errors24h: 0,
            totalAlerts: 0,
            ispName: 'Unknown',
            responseTimeAvg: 'N/A',
            consecutiveFailures: 0,
            latest_health: null
        })
    }
});

// The ⓘ buttons' explanations: shown as the tooltip, and used as the button's
// accessible name so screen readers announce the explanation itself.
const CURRENT_UPTIME_HELP = "Current uptime uses known status windows from midnight to now. If no status exists before today's first check, unknown time before that check is excluded.";
const uptimeHelp = computed(() => (props.data.isBeaconOnly
    ? 'This site is monitored only via BeaconX heartbeats, so an uptime% cannot be derived. Shown instead: how many separate times it went silent in the last 30 days.'
    : '30-day uptime is calculated from known status windows only. If there is no status before the range starts, unknown time before the first check is excluded instead of treated as downtime.'));

// Format date helper
const formatDate = (dateString) => {
    if (!dateString || dateString === 'Never' || dateString === null || dateString === undefined) {
        return 'Not checked yet';
    }
    
    // Handle Laravel Carbon date objects
    if (typeof dateString === 'object' && dateString.date) {
        dateString = dateString.date;
    }
    
    return formatDateTime(dateString, { seconds: true }, 'Not checked yet');
};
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

.sum-delta.critical {
    color: var(--status-warning);
}

/* Status styling for monitored sites */
.status-up {
    color: var(--status-success) !important;
    font-weight: 700;
}

.status-down {
    color: var(--status-error) !important;
    font-weight: 700;
}

.status-unknown {
    color: var(--text-secondary) !important;
    font-weight: 700;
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