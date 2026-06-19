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
                    <span v-if="dbDriver" class="db-driver-badge">{{ dbDriver }}</span>
                </div>
                <div class="metric-details">
                    <!-- Universal rows -->
                    <div class="metric-row">
                        <span class="metric-label">Status</span>
                        <span class="metric-value status-badge" :class="getDatabaseStatusClass(metrics.database.status)">
                            {{ metrics.database.status }}
                        </span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-label">Latency</span>
                        <span class="metric-value">{{ metrics.database.latency_ms ?? 'N/A' }}ms</span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.locks != null">
                        <span class="metric-label">Locks</span>
                        <span class="metric-value" :class="{ 'text-warning': metrics.database.locks > 50, 'text-error': metrics.database.locks > 100 }">
                            {{ metrics.database.locks }}
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.connections_active != null">
                        <span class="metric-label">Connections</span>
                        <span class="metric-value" :class="{ 'text-warning': metrics.database.connections_used_pct > 70, 'text-error': metrics.database.connections_used_pct > 90 }">
                            {{ metrics.database.connections_active }}
                            <span v-if="metrics.database.connections_max" class="metric-sub"> / {{ metrics.database.connections_max }} ({{ metrics.database.connections_used_pct }}%)</span>
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.long_running_queries != null">
                        <span class="metric-label">Long-running queries</span>
                        <span class="metric-value" :class="{ 'text-warning': metrics.database.long_running_queries > 0 }">
                            {{ metrics.database.long_running_queries }}
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.waiting_queries != null">
                        <span class="metric-label">Waiting queries</span>
                        <span class="metric-value" :class="{ 'text-warning': metrics.database.waiting_queries > 0 }">
                            {{ metrics.database.waiting_queries }}
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.size_mb != null">
                        <span class="metric-label">DB Size</span>
                        <span class="metric-value">{{ metrics.database.size_mb }} MB</span>
                    </div>

                    <!-- MySQL / MariaDB specific -->
                    <template v-if="isMysql">
                        <div class="db-section-divider">MySQL / MariaDB</div>
                        <div class="metric-row" v-if="metrics.database.buffer_pool_hit_ratio != null">
                            <span class="metric-label">Buffer pool hit</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.buffer_pool_hit_ratio < 95, 'text-error': metrics.database.buffer_pool_hit_ratio < 90 }">
                                {{ metrics.database.buffer_pool_hit_ratio }}%
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.slow_queries != null">
                            <span class="metric-label">Slow queries</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.slow_queries > 0 }">
                                {{ metrics.database.slow_queries }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.deadlocks != null">
                            <span class="metric-label">Deadlocks</span>
                            <span class="metric-value" :class="{ 'text-error': metrics.database.deadlocks > 0 }">
                                {{ metrics.database.deadlocks }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.undo_history_length != null">
                            <span class="metric-label">Undo history</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.undo_history_length > 1000 }">
                                {{ metrics.database.undo_history_length }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.table_fragmentation_mb != null">
                            <span class="metric-label">Fragmentation</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.table_fragmentation_mb > 100 }">
                                {{ metrics.database.table_fragmentation_mb }} MB
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.binlog_disk_usage_mb != null">
                            <span class="metric-label">Binary log disk</span>
                            <span class="metric-value">{{ metrics.database.binlog_disk_usage_mb }} MB</span>
                        </div>
                    </template>

                    <!-- PostgreSQL specific -->
                    <template v-if="isPgsql">
                        <div class="db-section-divider">PostgreSQL</div>
                        <div class="metric-row" v-if="metrics.database.dead_tuples != null">
                            <span class="metric-label">Dead tuples</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.dead_tuples > 10000 }">
                                {{ metrics.database.dead_tuples.toLocaleString() }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.autovacuum_max_staleness_seconds != null">
                            <span class="metric-label">Auto-vacuum age</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.autovacuum_max_staleness_seconds > 86400 }">
                                {{ formatSeconds(metrics.database.autovacuum_max_staleness_seconds) }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.idle_in_transaction_connections != null">
                            <span class="metric-label">Idle-in-txn conns</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.idle_in_transaction_connections > 0 }">
                                {{ metrics.database.idle_in_transaction_connections }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.unused_indexes != null">
                            <span class="metric-label">Unused indexes</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.unused_indexes > 5 }">
                                {{ metrics.database.unused_indexes }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.forced_checkpoint_ratio != null">
                            <span class="metric-label">Forced checkpoints</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.forced_checkpoint_ratio > 20 }">
                                {{ metrics.database.forced_checkpoint_ratio }}%
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.replication_lag_seconds != null">
                            <span class="metric-label">Replication lag</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.replication_lag_seconds > 30 }">
                                {{ metrics.database.replication_lag_seconds }}s
                            </span>
                        </div>
                    </template>

                    <!-- MSSQL specific -->
                    <template v-if="isMssql">
                        <div class="db-section-divider">SQL Server</div>
                        <div class="metric-row" v-if="metrics.database.page_life_expectancy != null">
                            <span class="metric-label">Page life expectancy</span>
                            <span class="metric-value" :class="{ 'text-error': metrics.database.page_life_expectancy < 300 }">
                                {{ metrics.database.page_life_expectancy }}s
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.mssql_buffer_cache_hit_ratio != null">
                            <span class="metric-label">Buffer cache hit</span>
                            <span class="metric-value" :class="{ 'text-warning': metrics.database.mssql_buffer_cache_hit_ratio < 95 }">
                                {{ metrics.database.mssql_buffer_cache_hit_ratio }}%
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.mssql_tempdb_used_mb != null">
                            <span class="metric-label">TempDB used</span>
                            <span class="metric-value">{{ metrics.database.mssql_tempdb_used_mb }} MB</span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.mssql_batch_requests_per_sec != null">
                            <span class="metric-label">Batch requests/s</span>
                            <span class="metric-value">{{ metrics.database.mssql_batch_requests_per_sec }}</span>
                        </div>
                    </template>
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
import { computed } from 'vue';

const props = defineProps({
    metrics: {
        type: Object,
        default: null
    }
});

const dbDriver = computed(() => props.metrics?.database?.driver ?? null);
const isMysql  = computed(() => dbDriver.value === 'mysql' || dbDriver.value === 'mariadb');
const isPgsql  = computed(() => dbDriver.value === 'pgsql');
const isMssql  = computed(() => dbDriver.value === 'sqlsrv');

const formatSeconds = (secs) => {
    if (secs == null) return 'N/A';
    if (secs < 60) return `${secs}s`;
    if (secs < 3600) return `${Math.floor(secs / 60)}m`;
    return `${Math.floor(secs / 3600)}h`;
};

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

.metric-sub {
    font-weight: 400;
    font-size: 12px;
    color: var(--text-secondary);
}

.db-driver-badge {
    margin-left: auto;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    padding: 2px 7px;
    border-radius: 4px;
    background: rgba(110, 231, 183, 0.12);
    color: rgb(110, 231, 183);
    border: 1px solid rgba(110, 231, 183, 0.25);
}

.db-section-divider {
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.6px;
    text-transform: uppercase;
    color: var(--text-secondary);
    border-top: 1px solid var(--border-secondary);
    padding-top: 8px;
    margin-top: 2px;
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
