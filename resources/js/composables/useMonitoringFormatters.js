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

    const getEnvBadgeColor = (env) => {
        switch (env) {
            case 'Production':
                return 'bg-green-400/10 text-green-400 border-green-400/20';
            case 'Staging':
                return 'bg-yellow-400/10 text-yellow-400 border-yellow-400/20';
            case 'Development':
                return 'bg-blue-400/10 text-blue-400 border-blue-400/20';
            default:
                return 'bg-gray-400/10 text-gray-400 border-gray-400/20';
        }
    };

    return { formatUptime, formatMissedBeacons, getEnvBadgeColor };
}
