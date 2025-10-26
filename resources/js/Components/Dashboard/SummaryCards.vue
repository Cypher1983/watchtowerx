<template>
    <div class="summary-cards">
        <div class="summary-card">
            <div class="sum-title">Monitored Websites</div>
            <div class="sum-value">{{ data.sitesCount }}</div>
            <div class="sum-delta">{{ data.sitesCountDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">Uptime (30d avg)</div>
            <div class="sum-value">{{ data.uptimeAvg }}</div>
            <div class="sum-delta">{{ data.uptimeDelta }}</div>
        </div>
        <div class="summary-card">
            <div class="sum-title">Active Alerts</div>
            <div class="sum-value">{{ data.activeAlerts }}</div>
            <div class="sum-delta" :class="{ 'critical': data.criticalAlerts > 0 }">
                {{ data.criticalAlerts > 0 ? `${data.criticalAlerts} critical` : 'All clear' }}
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
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.02), transparent);
    border-radius: 10px;
}

.sum-title {
    font-size: 12px;
    color: #9aa4b2;
}

.sum-value {
    font-size: 20px;
    font-weight: 700;
    margin-top: 6px;
    color: #e6eef6;
}

.sum-delta {
    font-size: 12px;
    color: #6ee7b7;
    margin-top: 6px;
}

.sum-delta.critical {
    color: #ffcc66;
}

.sum-delta.positive {
    color: #6ee7b7; /* Green for positive changes */
}

.sum-delta.negative {
    color: #ff7b7b; /* Red for negative changes */
}

.sum-delta.neutral {
    color: #9aa4b2; /* Gray for neutral/no data */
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