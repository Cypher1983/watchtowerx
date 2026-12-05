// Resource levels: amber from WARN_AT, red from CRITICAL_AT (percent).
const WARN_AT = 75;
const CRITICAL_AT = 90;
const METRICS = [['cpu', 'CPU'], ['ram', 'RAM'], ['disk', 'Disk']];

/**
 * CPU, RAM and disk from a BeaconX report ({ cpu, ram, disk } in percent),
 * each rounded and given a level: ok, warn or critical.
 */
export function useResourceLevels() {
    const levelOf = (value) => (value >= CRITICAL_AT ? 'critical' : value >= WARN_AT ? 'warn' : 'ok');

    const meters = (metrics) => METRICS.map(([key, label]) => {
        const value = metrics?.[key];
        return { key, label, value: value === null || value === undefined ? null : Math.round(value), level: levelOf(value ?? 0) };
    });

    // The highest reported resource, or null when none is reported.
    const busiest = (metrics) => meters(metrics).filter((m) => m.value !== null).sort((a, b) => b.value - a.value)[0] ?? null;

    return { levelOf, meters, busiest };
}
