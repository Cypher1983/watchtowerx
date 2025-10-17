<template>
    <div class="system-health">
        <h3 class="table-title">System Health</h3>
        <div class="table-container">
            <table class="health-table">
                <thead>
                    <tr>
                        <th>Site / Source</th>
                        <th>Last Check</th>
                        <th>Uptime (30d)</th>
                        <th>Errors (24h)</th>
                        <th>Status</th>
                        <th>Notes</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="system in systems" :key="system.id">
                        <td class="site-name">{{ system.name }}</td>
                        <td>{{ system.lastCheck }}</td>
                        <td>{{ system.uptime }}</td>
                        <td>{{ system.errors }}</td>
                        <td :class="system.status === 'up' ? 'status-up' : 'status-down'">
                            {{ system.status.toUpperCase() }}
                        </td>
                        <td>{{ system.notes }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script setup>
defineProps({
    systems: {
        type: Array,
        default: () => [
            {
                id: 1,
                name: 'syncix.consulteaze.com',
                lastCheck: '10:29',
                uptime: '99.94%',
                errors: 12,
                status: 'down',
                notes: 'Intermittent 5xx'
            },
            {
                id: 2,
                name: 'www.blackboardbi.com',
                lastCheck: '10:28',
                uptime: '99.98%',
                errors: 1,
                status: 'up',
                notes: 'OK'
            },
            {
                id: 3,
                name: 'www.360Solution.com',
                lastCheck: '10:12',
                uptime: '99.70%',
                errors: 34,
                status: 'up',
                notes: 'Queue growth'
            },
            {
                id: 4,
                name: 'www.raprod.com',
                lastCheck: '09:58',
                uptime: '99.99%',
                errors: 0,
                status: 'up',
                notes: 'OK'
            }
        ]
    }
});
</script>

<style scoped>
.system-health {
    background: #0b1220;
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    grid-column: 1 / -1;
}

.table-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: #e6eef6;
    font-weight: 500;
}

.table-container {
    overflow: auto;
}

.health-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.health-table thead th {
    text-align: left;
    padding: 10px 8px;
    color: #9aa4b2;
    font-weight: 600;
    font-size: 12px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.health-table tbody td {
    padding: 10px 8px;
    border-top: 1px solid rgba(255, 255, 255, 0.03);
    color: #e6eef6;
}

.health-table tbody tr:hover {
    background: rgba(255, 255, 255, 0.02);
}

.site-name {
    font-weight: 500;
    color: #6ee7b7 !important;
}

.status-up {
    color: #6ee7b7 !important;
    font-weight: 700;
}

.status-down {
    color: #ff7b7b !important;
    font-weight: 700;
}

/* Custom scrollbar for table container */
.table-container::-webkit-scrollbar {
    height: 6px;
}

.table-container::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.05);
    border-radius: 3px;
}

.table-container::-webkit-scrollbar-thumb {
    background: rgba(110, 231, 183, 0.3);
    border-radius: 3px;
}

.table-container::-webkit-scrollbar-thumb:hover {
    background: rgba(110, 231, 183, 0.5);
}

@media (max-width: 768px) {
    .health-table {
        font-size: 12px;
    }
    
    .health-table thead th,
    .health-table tbody td {
        padding: 8px 6px;
    }
}
</style>