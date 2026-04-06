<template>
    <div v-if="metrics" class="system-metrics">
        <h3 class="metrics-title">System Metrics & Diagnostics</h3>
        
        <!-- Metrics Grid -->
        <div class="metrics-grid">
            <!-- Database Metrics -->
            <div v-if="metrics.database" class="metric-card">
                <div class="metric-header">
                    <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"></path>
                    </svg>
                    <h4 class="metric-card-title">Database</h4>
                </div>
                <div class="metric-details">
                    <div class="metric-row">
                        <span class="metric-label">Status</span>
                        <span 
                            class="metric-value status-badge"
                            :class="getDatabaseStatusClass(metrics.database.status)"
                        >
                            {{ metrics.database.status }}
                        </span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-label">Latency</span>
                        <span class="metric-value">{{ metrics.database.latency_ms }}ms</span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-label">Locks</span>
                        <span 
                            class="metric-value"
                            :class="{ 'text-warning': metrics.database.locks > 50, 'text-error': metrics.database.locks > 100 }"
                        >
                            {{ metrics.database.locks }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- Queue Jobs -->
            <div class="metric-card">
                <div class="metric-header">
                    <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                    <h4 class="metric-card-title">Queue Jobs</h4>
                </div>
                <div class="metric-details">
                    <div class="metric-row">
                        <span class="metric-label">Failed</span>
                        <span 
                            class="metric-value"
                            :class="{ 'text-error': metrics.failed_jobs > 0 }"
                        >
                            {{ metrics.failed_jobs }}
                        </span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-label">Pending</span>
                        <span class="metric-value">{{ metrics.pending_jobs }}</span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-label">Processed Today</span>
                        <span class="metric-value">{{ metrics.processed_jobs_today }}</span>
                    </div>
                </div>
            </div>

            <!-- Cache Metrics -->
            <div v-if="metrics.cache" class="metric-card">
                <div class="metric-header">
                    <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                    <h4 class="metric-card-title">Cache</h4>
                </div>
                <div class="metric-details">
                    <div class="metric-row">
                        <span class="metric-label">Driver</span>
                        <span class="metric-value">{{ metrics.cache.driver }}</span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-label">Hits</span>
                        <span class="metric-value text-success">{{ metrics.cache.hits }}</span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-label">Misses</span>
                        <span class="metric-value">{{ metrics.cache.misses }}</span>
                    </div>
                </div>
            </div>

            <!-- Sessions -->
            <div class="metric-card">
                <div class="metric-header">
                    <svg class="metric-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                    </svg>
                    <h4 class="metric-card-title">Sessions</h4>
                </div>
                <div class="metric-details">
                    <div class="metric-row">
                        <span class="metric-label">Active Sessions</span>
                        <span class="metric-value">{{ metrics.sessions }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Log Files Section -->
        <div class="logs-section">
            <div class="logs-header">
                <h4 class="logs-title">
                    <svg class="inline w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                    </svg>
                    Log Files
                </h4>
                <div class="total-size">
                    <span class="total-label">Total Size:</span>
                    <span class="total-value">{{ metrics.total_log_size_formatted }}</span>
                </div>
            </div>

            <div v-if="metrics.logs && metrics.logs.length > 0" class="logs-container">
                <div class="logs-table-wrapper">
                    <table class="logs-table">
                        <thead>
                            <tr>
                                <th>File Name</th>
                                <th class="text-right">Size</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="log in metrics.logs" :key="log.filename" class="log-row">
                                <td class="log-filename">
                                    <svg class="inline w-4 h-4 mr-2 text-theme-secondary" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path>
                                    </svg>
                                    {{ log.filename }}
                                </td>
                                <td class="log-size text-right">
                                    <span class="size-badge" :class="getSizeBadgeClass(log.size)">
                                        {{ log.size_formatted }}
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div v-else class="no-logs">
                <svg class="no-logs-icon" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                </svg>
                <p class="no-logs-text">No log files found</p>
            </div>
        </div>

        <!-- Timestamp -->
        <div class="metrics-footer">
            <span class="timestamp">
                <svg class="inline w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
                Last updated: {{ formatTimestamp(metrics.timestamp) }}
            </span>
        </div>
    </div>
</template>

<script setup>
defineProps({
    metrics: {
        type: Object,
        default: null
    }
});

const getDatabaseStatusClass = (status) => {
    const statusLower = status?.toLowerCase() || '';
    if (statusLower === 'healthy') return 'status-healthy';
    if (statusLower === 'warning') return 'status-warning';
    if (statusLower === 'error' || statusLower === 'unhealthy') return 'status-error';
    return 'status-unknown';
};

const getSizeBadgeClass = (size) => {
    if (size > 1048576) return 'size-large'; // > 1MB
    if (size > 524288) return 'size-medium'; // > 512KB
    return 'size-small';
};

const formatTimestamp = (timestamp) => {
    if (!timestamp) return 'N/A';
    const date = new Date(timestamp);
    return date.toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit'
    });
};
</script>

<style scoped>
.system-metrics {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 20px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    border: 1px solid var(--border-primary);
}

.metrics-title {
    margin: 0 0 20px 0;
    font-size: 16px;
    color: var(--text-primary);
    font-weight: 600;
}

.metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 16px;
    margin-bottom: 24px;
}

.metric-card {
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid var(--border-secondary);
    border-radius: 8px;
    padding: 16px;
    transition: all 0.2s ease;
}

.metric-card:hover {
    background: rgba(255, 255, 255, 0.04);
    border-color: var(--border-primary);
}

.metric-header {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border-secondary);
}

.metric-icon {
    width: 20px;
    height: 20px;
    color: var(--text-accent, rgb(110, 231, 183));
}

.metric-card-title {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--text-primary);
}

.metric-details {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.metric-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.metric-label {
    font-size: 13px;
    color: var(--text-secondary);
}

.metric-value {
    font-size: 14px;
    font-weight: 600;
    color: var(--text-primary);
}

.status-badge {
    padding: 3px 8px;
    border-radius: 4px;
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.5px;
}

.status-healthy {
    background: rgba(110, 231, 183, 0.15);
    color: rgb(110, 231, 183);
    border: 1px solid rgba(110, 231, 183, 0.3);
}

.status-warning {
    background: rgba(255, 193, 7, 0.15);
    color: rgb(255, 193, 7);
    border: 1px solid rgba(255, 193, 7, 0.3);
}

.status-error {
    background: rgba(255, 123, 123, 0.15);
    color: rgb(255, 123, 123);
    border: 1px solid rgba(255, 123, 123, 0.3);
}

.status-unknown {
    background: rgba(156, 163, 175, 0.15);
    color: rgb(156, 163, 175);
    border: 1px solid rgba(156, 163, 175, 0.3);
}

.text-success {
    color: rgb(110, 231, 183) !important;
}

.text-warning {
    color: rgb(255, 193, 7) !important;
}

.text-error {
    color: rgb(255, 123, 123) !important;
}

/* Logs Section */
.logs-section {
    background: rgba(255, 255, 255, 0.02);
    border: 1px solid var(--border-secondary);
    border-radius: 8px;
    padding: 16px;
}

.logs-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px solid var(--border-secondary);
}

.logs-title {
    margin: 0;
    font-size: 14px;
    font-weight: 600;
    color: var(--text-primary);
    display: flex;
    align-items: center;
}

.total-size {
    display: flex;
    align-items: center;
    gap: 8px;
}

.total-label {
    font-size: 13px;
    color: var(--text-secondary);
}

.total-value {
    font-size: 16px;
    font-weight: 700;
    color: var(--text-accent, rgb(110, 231, 183));
    padding: 4px 12px;
    background: rgba(110, 231, 183, 0.1);
    border-radius: 6px;
    border: 1px solid rgba(110, 231, 183, 0.2);
}

.logs-container {
    overflow: visible;
}

.logs-table-wrapper {
    overflow-x: auto;
}

.logs-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.logs-table thead th {
    text-align: left;
    padding: 8px;
    color: var(--text-secondary);
    font-weight: 600;
    font-size: 12px;
    border-bottom: 1px solid var(--border-secondary);
}

.logs-table tbody td {
    padding: 10px 8px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
    color: var(--text-primary);
}

.log-row {
    transition: background 0.2s ease;
}

.log-row:hover {
    background: rgba(255, 255, 255, 0.03);
}

.log-filename {
    font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
    font-size: 12px;
    color: var(--text-primary);
}

.log-size {
    white-space: nowrap;
}

.size-badge {
    padding: 3px 10px;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 600;
}

.size-small {
    background: rgba(110, 231, 183, 0.1);
    color: rgb(110, 231, 183);
}

.size-medium {
    background: rgba(255, 193, 7, 0.1);
    color: rgb(255, 193, 7);
}

.size-large {
    background: rgba(255, 123, 123, 0.1);
    color: rgb(255, 123, 123);
}

.no-logs {
    text-align: center;
    padding: 40px 20px;
}

.no-logs-icon {
    width: 48px;
    height: 48px;
    margin: 0 auto 12px;
    color: var(--text-secondary);
    opacity: 0.5;
}

.no-logs-text {
    margin: 0;
    font-size: 14px;
    color: var(--text-secondary);
}

.metrics-footer {
    margin-top: 16px;
    padding-top: 12px;
    border-top: 1px solid var(--border-secondary);
    text-align: right;
}

.timestamp {
    font-size: 12px;
    color: var(--text-secondary);
    display: inline-flex;
    align-items: center;
}

/* Responsive Design */
@media (max-width: 768px) {
    .system-metrics {
        padding: 16px;
    }

    .metrics-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .logs-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 12px;
    }

    .total-size {
        width: 100%;
        justify-content: space-between;
    }
    
    .logs-table {
        font-size: 12px;
    }
    
    .log-filename {
        font-size: 11px;
    }
}

@media (max-width: 480px) {
    .metric-card {
        padding: 12px;
    }

    .metric-value {
        font-size: 13px;
    }
    
    .total-value {
        font-size: 14px;
    }
}
</style>
