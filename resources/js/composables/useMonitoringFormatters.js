/**
 * Display helpers shared by the monitoring pages and dashboard widgets.
 */
export function useMonitoringFormatters() {
    // Only a missing value is "N/A": a real 0% uptime must show as 0.00%.
    const formatUptime = (uptime) => {
        if (uptime === null || uptime === undefined || uptime === '') return 'N/A';
        return `${parseFloat(uptime).toFixed(2)}%`;
    };

    const formatMissedBeacons = (count) => {
        const value = count ?? 0;
        return `${value} missed beacon${value === 1 ? '' : 's'}`;
    };

    // An environment is a label, not a status: green or amber here would read as
    // "healthy" or "warning". Production stands out as info; the rest are neutral.
    const getEnvBadgeColor = (env) => (env === 'Production'
        ? 'bg-status-info/10 text-status-info border-status-info/25'
        : 'bg-(--surface-subtle) text-muted border-(--border-primary)');

    return { formatUptime, formatMissedBeacons, getEnvBadgeColor };
}
