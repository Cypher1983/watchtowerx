<template>
    <div v-if="metrics" class="system-metrics-section">
        <h3 v-if="title" class="section-title">{{ title }}</h3>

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
                        <span class="metric-row-label" title="Overall database connectivity health as reported by the beacon agent.">Status</span>
                        <span class="metric-row-value status-badge" :class="getDatabaseStatusClass(metrics.database.status)">
                            {{ metrics.database.status }}
                        </span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-row-label" title="Round-trip time for a simple query against the database.">Latency</span>
                        <span class="metric-row-value">{{ metrics.database.latency_ms ?? 'N/A' }}ms</span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.locks != null">
                        <span class="metric-row-label" title="Number of active row/table locks currently held on the database.">Locks</span>
                        <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.locks > 50, 'usage--error': metrics.database.locks > 100 }">
                            {{ metrics.database.locks }}
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.connections_active != null">
                        <span class="metric-row-label" title="Active database connections out of the configured maximum.">Connections</span>
                        <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.connections_used_pct > 70, 'usage--error': metrics.database.connections_used_pct > 90 }">
                            {{ metrics.database.connections_active }}
                            <span v-if="metrics.database.connections_max" class="metric-row-sub"> / {{ metrics.database.connections_max }} ({{ metrics.database.connections_used_pct }}%)</span>
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.long_running_queries != null">
                        <span class="metric-row-label" title="Queries that have been executing longer than the configured threshold.">Long-running queries</span>
                        <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.long_running_queries > 0 }">
                            {{ metrics.database.long_running_queries }}
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.waiting_queries != null">
                        <span class="metric-row-label" title="Queries currently blocked, waiting on a lock or resource held by another query.">Waiting queries</span>
                        <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.waiting_queries > 0 }">
                            {{ metrics.database.waiting_queries }}
                        </span>
                    </div>
                    <div class="metric-row" v-if="metrics.database.size_mb != null">
                        <span class="metric-row-label" title="Total on-disk size of the database.">DB Size</span>
                        <span class="metric-row-value">{{ metrics.database.size_mb }} MB</span>
                    </div>

                    <!-- MySQL / MariaDB specific -->
                    <template v-if="isMysql">
                        <div class="db-section-divider">MySQL / MariaDB</div>
                        <div class="metric-row" v-if="metrics.database.buffer_pool_hit_ratio != null">
                            <span class="metric-row-label" title="Percentage of data reads served from the InnoDB buffer pool instead of disk. Lower values mean more disk I/O.">Buffer pool hit</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.buffer_pool_hit_ratio < 95, 'usage--error': metrics.database.buffer_pool_hit_ratio < 90 }">
                                {{ metrics.database.buffer_pool_hit_ratio }}%
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.slow_queries != null">
                            <span class="metric-row-label" title="Queries that exceeded the configured slow query log threshold.">Slow queries</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.slow_queries > 0 }">
                                {{ metrics.database.slow_queries }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.deadlocks != null">
                            <span class="metric-row-label" title="Number of deadlocks detected since the last check.">Deadlocks</span>
                            <span class="metric-row-value" :class="{ 'usage--error': metrics.database.deadlocks > 0 }">
                                {{ metrics.database.deadlocks }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.undo_history_length != null">
                            <span class="metric-row-label" title="Length of the InnoDB undo history list. High values usually indicate a long-running transaction preventing purge.">Undo history</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.undo_history_length > 1000 }">
                                {{ metrics.database.undo_history_length }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.table_fragmentation_mb != null">
                            <span class="metric-row-label" title="Estimated wasted space from fragmented tables and indexes that could be reclaimed by an OPTIMIZE TABLE.">Fragmentation</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.table_fragmentation_mb > 100 }">
                                {{ metrics.database.table_fragmentation_mb }} MB
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.binlog_disk_usage_mb != null">
                            <span class="metric-row-label" title="Disk space currently used by binary logs (used for replication and point-in-time recovery).">Binlog disk</span>
                            <span class="metric-row-value">{{ metrics.database.binlog_disk_usage_mb }} MB</span>
                        </div>
                    </template>

                    <!-- PostgreSQL specific -->
                    <template v-if="isPgsql">
                        <div class="db-section-divider">PostgreSQL</div>
                        <div class="metric-row" v-if="metrics.database.dead_tuples != null">
                            <span class="metric-row-label" title="Rows marked as deleted/updated that are awaiting cleanup by vacuum.">Dead tuples</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.dead_tuples > 10000 }">
                                {{ metrics.database.dead_tuples.toLocaleString() }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.autovacuum_max_staleness_seconds != null">
                            <span class="metric-row-label" title="Time since the most stale table was last processed by autovacuum.">Autovacuum age</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.autovacuum_max_staleness_seconds > 86400 }">
                                {{ formatSeconds(metrics.database.autovacuum_max_staleness_seconds) }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.idle_in_transaction_connections != null">
                            <span class="metric-row-label" title="Connections left idle inside an open transaction. These can block vacuum and hold locks indefinitely.">Idle-in-txn conns</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.idle_in_transaction_connections > 0 }">
                                {{ metrics.database.idle_in_transaction_connections }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.unused_indexes != null">
                            <span class="metric-row-label" title="Indexes that have not been used by any query scans and may be candidates for removal.">Unused indexes</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.unused_indexes > 5 }">
                                {{ metrics.database.unused_indexes }}
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.forced_checkpoint_ratio != null">
                            <span class="metric-row-label" title="Percentage of checkpoints triggered by exceeding the WAL size limit rather than the scheduled timeout. High values suggest increasing max_wal_size.">Forced checkpoints</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.forced_checkpoint_ratio > 20 }">
                                {{ metrics.database.forced_checkpoint_ratio }}%
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.replication_lag_seconds != null">
                            <span class="metric-row-label" title="Delay between the primary and its replica.">Replication lag</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.replication_lag_seconds > 30 }">
                                {{ metrics.database.replication_lag_seconds }}s
                            </span>
                        </div>
                    </template>

                    <!-- MSSQL specific -->
                    <template v-if="isMssql">
                        <div class="db-section-divider">SQL Server</div>
                        <div class="metric-row" v-if="metrics.database.page_life_expectancy != null">
                            <span class="metric-row-label" title="Estimated seconds a data page stays in the buffer cache before being evicted. Lower values mean more memory pressure.">Page life expectancy</span>
                            <span class="metric-row-value" :class="{ 'usage--error': metrics.database.page_life_expectancy < 300 }">
                                {{ metrics.database.page_life_expectancy }}s
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.mssql_buffer_cache_hit_ratio != null">
                            <span class="metric-row-label" title="Percentage of page requests satisfied from the buffer cache instead of disk.">Buffer cache hit</span>
                            <span class="metric-row-value" :class="{ 'usage--warning': metrics.database.mssql_buffer_cache_hit_ratio < 95 }">
                                {{ metrics.database.mssql_buffer_cache_hit_ratio }}%
                            </span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.mssql_tempdb_used_mb != null">
                            <span class="metric-row-label" title="Space currently used in tempdb, shared across all databases on the instance.">TempDB used</span>
                            <span class="metric-row-value">{{ metrics.database.mssql_tempdb_used_mb }} MB</span>
                        </div>
                        <div class="metric-row" v-if="metrics.database.mssql_batch_requests_per_sec != null">
                            <span class="metric-row-label" title="Number of SQL batches the server is processing per second, a general throughput indicator.">Batch requests/s</span>
                            <span class="metric-row-value">{{ metrics.database.mssql_batch_requests_per_sec }}</span>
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
                        <span class="metric-row-label" title="Jobs that failed permanently and are sitting in the failed_jobs table.">Failed</span>
                        <span class="metric-row-value" :class="{ 'usage--error': metrics.failed_jobs > 0 }">
                            {{ metrics.failed_jobs }}
                        </span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-row-label" title="Jobs currently queued and waiting to be processed by a worker.">Pending</span>
                        <span class="metric-row-value">{{ metrics.pending_jobs }}</span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-row-label" title="Jobs successfully processed since midnight.">Processed Today</span>
                        <span class="metric-row-value">{{ metrics.processed_jobs_today }}</span>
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
                        <span class="metric-row-label" title="Cache backend currently configured for this application (file, redis, memcached, etc.).">Driver</span>
                        <span class="metric-row-value">{{ metrics.cache.driver }}</span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-row-label" title="Cache reads that found a valid cached value, avoiding a trip to the original data source.">Hits</span>
                        <span class="metric-row-value usage--success">{{ metrics.cache.hits }}</span>
                    </div>
                    <div class="metric-row">
                        <span class="metric-row-label" title="Cache reads that had no cached value and fell through to the original data source.">Misses</span>
                        <span class="metric-row-value">{{ metrics.cache.misses }}</span>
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
                        <span class="metric-row-label" title="Number of active user sessions currently stored by the application.">Active Sessions</span>
                        <span class="metric-row-value">{{ metrics.sessions }}</span>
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
                Last updated: {{ formatMetricsTimestamp(metrics.timestamp) }}
            </span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    metrics: Object,
    title: {
        type: String,
        default: 'System Metrics & Diagnostics'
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

const formatMetricsTimestamp = (timestamp) => {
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

const getDatabaseStatusClass = (status) => {
    const statusLower = status?.toLowerCase() || '';
    if (statusLower === 'healthy') return 'status-healthy';
    if (statusLower === 'warning') return 'status-warning-badge';
    if (statusLower === 'error' || statusLower === 'unhealthy') return 'status-error';
    return 'status-unknown';
};

const getSizeBadgeClass = (size) => {
    if (size > 1048576) return 'size-large';
    if (size > 524288) return 'size-medium';
    return 'size-small';
};
</script>

<style scoped>
.system-metrics-section {
    margin-top: 8px;
}

.section-title {
    margin: 0 0 8px;
    font-size: var(--text-sm);
    color: var(--text-primary);
    font-weight: 500;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.metrics-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 16px;
    margin-top: 16px;
    margin-bottom: 24px;
}

.metric-card {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
    transition: all 0.2s ease;
}

.metric-card:hover {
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
    color: var(--text-accent);
    flex-shrink: 0;
}

.metric-card-title {
    margin: 0;
    font-size: var(--text-sm);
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

.metric-row-label {
    font-size: var(--text-xs);
    color: var(--text-secondary);
    cursor: help;
    border-bottom: 1px dotted var(--text-secondary);
}

.metric-row-value {
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
}

.metric-row-sub {
    font-weight: 400;
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

/* Usage state classes */
.usage--success { color: var(--status-success); }
.usage--warning { color: var(--status-warning); }
.usage--error   { color: var(--status-error); }

.db-driver-badge {
    margin-left: auto;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.5px;
    text-transform: uppercase;
    padding: 2px 7px;
    border-radius: var(--radius-xs);
    background: color-mix(in srgb, var(--text-accent) 12%, transparent);
    color: var(--text-accent);
    border: 1px solid color-mix(in srgb, var(--text-accent) 25%, transparent);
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

.status-badge {
    padding: 3px 8px;
    border-radius: var(--radius-xs);
    font-size: 11px;
    text-transform: uppercase;
    font-weight: 700;
    letter-spacing: 0.5px;
}

.status-healthy {
    background: color-mix(in srgb, var(--status-success) 15%, transparent);
    color: var(--status-success);
    border: 1px solid color-mix(in srgb, var(--status-success) 30%, transparent);
}

.status-warning-badge {
    background: color-mix(in srgb, var(--status-warning) 15%, transparent);
    color: var(--status-warning);
    border: 1px solid color-mix(in srgb, var(--status-warning) 30%, transparent);
}

.status-error {
    background: color-mix(in srgb, var(--status-error) 15%, transparent);
    color: var(--status-error);
    border: 1px solid color-mix(in srgb, var(--status-error) 30%, transparent);
}

.status-unknown {
    background: color-mix(in srgb, var(--text-muted) 15%, transparent);
    color: var(--text-muted);
    border: 1px solid color-mix(in srgb, var(--text-muted) 30%, transparent);
}

/* Logs Section */
.logs-section {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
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
    font-size: var(--text-sm);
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
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.total-value {
    font-size: var(--text-base);
    font-weight: 700;
    color: var(--text-accent);
    padding: 4px 12px;
    background: color-mix(in srgb, var(--text-accent) 10%, transparent);
    border-radius: var(--radius-sm);
    border: 1px solid color-mix(in srgb, var(--text-accent) 20%, transparent);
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
    font-size: var(--text-xs);
}

.logs-table thead th {
    text-align: left;
    padding: 8px;
    color: var(--text-secondary);
    font-weight: 600;
    font-size: var(--text-xs);
    border-bottom: 1px solid var(--border-secondary);
}

.logs-table tbody td {
    padding: 10px 8px;
    border-bottom: 1px solid var(--border-secondary);
    color: var(--text-primary);
}

.log-row {
    transition: background 0.2s ease;
}

.log-row:hover {
    background: var(--bg-hover);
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
    border-radius: var(--radius-xs);
    font-size: 11px;
    font-weight: 600;
}

.size-small {
    background: color-mix(in srgb, var(--status-success) 10%, transparent);
    color: var(--status-success);
}

.size-medium {
    background: color-mix(in srgb, var(--status-warning) 10%, transparent);
    color: var(--status-warning);
}

.size-large {
    background: color-mix(in srgb, var(--status-error) 10%, transparent);
    color: var(--status-error);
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
    font-size: var(--text-sm);
    color: var(--text-secondary);
}

.metrics-footer {
    margin-top: 16px;
    padding-top: 12px;
    border-top: 1px solid var(--border-secondary);
    text-align: right;
}

.timestamp {
    font-size: var(--text-xs);
    color: var(--text-secondary);
    display: inline-flex;
    align-items: center;
}

@media (max-width: 768px) {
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
}

@media (max-width: 480px) {
    .metric-card {
        padding: 12px;
    }

    .metric-row-value {
        font-size: var(--text-xs);
    }

    .total-value {
        font-size: var(--text-sm);
    }
}
</style>
