import { ref, computed, watch } from 'vue';
import { useTheme } from '@/composables/useTheme.js';

/**
 * Chart Theme Colors Composable
 *
 * Provides theme-aware colors for Chart.js charts by reading CSS variables
 * and providing appropriate color schemes for different chart elements.
 */
export function useChartTheme() {
    const { resolvedTheme, isDark, isLight } = useTheme();

    /**
     * Get computed style value from CSS variables
     */
    const getCSSVariable = (variable) => {
        if (typeof document === 'undefined') return null;
        const root = document.documentElement;
        const value = getComputedStyle(root).getPropertyValue(variable).trim();
        return value || null;
    };

    /**
     * Parse CSS color values and convert to Chart.js compatible formats
     */
    const parseColor = (cssColor, alpha = 1) => {
        if (!cssColor) return 'rgba(110, 231, 183, 1)'; // fallback

        // If it's already rgba/rgb, modify alpha if needed
        if (cssColor.startsWith('rgba(') && alpha !== 1) {
            const parts = cssColor.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)(?:,\s*[\d.]+)?\)/);
            if (parts) {
                return `rgba(${parts[1]}, ${parts[2]}, ${parts[3]}, ${alpha})`;
            }
        }

        // If it's rgb, convert to rgba
        if (cssColor.startsWith('rgb(') && !cssColor.startsWith('rgba(')) {
            const parts = cssColor.match(/rgb\((\d+),\s*(\d+),\s*(\d+)\)/);
            if (parts) {
                return `rgba(${parts[1]}, ${parts[2]}, ${parts[3]}, ${alpha})`;
            }
        }

        // If it's hex, convert to rgba
        if (cssColor.startsWith('#')) {
            const hex = cssColor.replace('#', '');
            const r = parseInt(hex.substr(0, 2), 16);
            const g = parseInt(hex.substr(2, 2), 16);
            const b = parseInt(hex.substr(4, 2), 16);
            return `rgba(${r}, ${g}, ${b}, ${alpha})`;
        }

        return cssColor;
    };

    /**
     * Primary color scheme for charts
     */
    const primaryColors = computed(() => {
        const accent = getCSSVariable('--text-accent') || '#6ee7b7';
        return {
            solid: parseColor(accent, 1),
            fill: parseColor(accent, 0.1),
            border: parseColor(accent, 1),
            point: parseColor(accent, 1),
        };
    });

    /**
     * Secondary color scheme
     */
    const secondaryColors = computed(() => {
        const secondary = getCSSVariable('--text-secondary') || '#9aa4b2';
        return {
            solid: parseColor(secondary, 1),
            fill: parseColor(secondary, 0.1),
            border: parseColor(secondary, 0.8),
        };
    });

    /**
     * Status colors for different states
     */
    const statusColors = computed(() => {
        const success = getCSSVariable('--status-success') || '#10b981';
        const error = getCSSVariable('--status-error') || '#ef4444';
        const warning = getCSSVariable('--status-warning') || '#f59e0b';
        const info = getCSSVariable('--status-info') || '#3b82f6';

        return {
            success: {
                solid: parseColor(success, 1),
                fill: parseColor(success, 0.1),
                border: parseColor(success, 1),
            },
            error: {
                solid: parseColor(error, 1),
                fill: parseColor(error, 0.1),
                border: parseColor(error, 1),
            },
            warning: {
                solid: parseColor(warning, 1),
                fill: parseColor(warning, 0.1),
                border: parseColor(warning, 1),
            },
            info: {
                solid: parseColor(info, 1),
                fill: parseColor(info, 0.1),
                border: parseColor(info, 1),
            },
        };
    });

    /**
     * Grid and axis colors
     */
    const gridColors = computed(() => {
        const border = getCSSVariable('--border-primary') || 'rgba(255, 255, 255, 0.1)';
        return {
            grid: parseColor(border, 0.1),
            border: parseColor(border, 1),
        };
    });

    /**
     * Text colors for labels and ticks
     */
    const textColors = computed(() => {
        const primary = getCSSVariable('--text-primary') || '#e6eef6';
        const secondary = getCSSVariable('--text-secondary') || '#9aa4b2';
        return {
            primary: primary,
            secondary: secondary,
            muted: secondary,
        };
    });

    /**
     * Background colors
     */
    const backgroundColors = computed(() => {
        const card = getCSSVariable('--bg-card') || 'rgba(11, 18, 32, 0.8)';
        return {
            card: card,
            tooltip: parseColor(card, 0.95),
        };
    });

    /**
     * Default chart options with theme colors
     */
    const getDefaultChartOptions = (overrides = {}) => {
        return {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false,
                    labels: {
                        color: textColors.value.primary,
                    },
                },
                tooltip: {
                    backgroundColor: backgroundColors.value.tooltip,
                    titleColor: textColors.value.primary,
                    bodyColor: textColors.value.secondary,
                    borderColor: gridColors.value.border,
                    borderWidth: 1,
                    cornerRadius: 8,
                    displayColors: false,
                    padding: 12,
                },
            },
            scales: {
                x: {
                    grid: {
                        color: gridColors.value.grid,
                        drawBorder: false,
                    },
                    ticks: {
                        color: textColors.value.secondary,
                        font: {
                            size: 11,
                        },
                        padding: 8,
                    },
                },
                y: {
                    grid: {
                        color: gridColors.value.grid,
                        drawBorder: false,
                    },
                    ticks: {
                        color: textColors.value.secondary,
                        font: {
                            size: 11,
                        },
                        padding: 8,
                    },
                },
            },
            ...overrides,
        };
    };

    /**
     * Get default dataset styling
     */
    const getDefaultDataset = (type = 'line', overrides = {}) => {
        const base = {
            backgroundColor: primaryColors.value.fill,
            borderColor: primaryColors.value.border,
            pointBackgroundColor: primaryColors.value.point,
            pointBorderColor: primaryColors.value.border,
        };

        if (type === 'bar') {
            return {
                ...base,
                backgroundColor: primaryColors.value.solid,
                borderWidth: 0,
                borderRadius: 4,
                borderSkipped: false,
                ...overrides,
            };
        }

        if (type === 'line') {
            return {
                ...base,
                borderWidth: 2,
                pointRadius: 2,
                pointHoverRadius: 4,
                fill: true,
                tension: 0.3,
                ...overrides,
            };
        }

        return { ...base, ...overrides };
    };

    /**
     * Get color palette for multiple datasets
     */
    const getColorPalette = (count = 1) => {
        const palettes = {
            dark: [
                '#6ee7b7', // primary green
                '#3b82f6', // blue
                '#f59e0b', // amber
                '#ef4444', // red
                '#8b5cf6', // violet
                '#06b6d4', // cyan
                '#84cc16', // lime
                '#f97316', // orange
            ],
            light: [
                '#059669', // dark green
                '#2563eb', // dark blue
                '#d97706', // dark amber
                '#dc2626', // dark red
                '#7c3aed', // dark violet
                '#0891b2', // dark cyan
                '#65a30d', // dark lime
                '#ea580c', // dark orange
            ],
            grey: [
                '#539bf5', // blue
                '#57ab5a', // green
                '#c69026', // yellow
                '#e5534b', // red
                '#b083f0', // purple
                '#39c5cf', // cyan
                '#6cc84a', // lime
                '#d2a85c', // gold
            ],
        };

        const theme = resolvedTheme.value;
        const palette = palettes[theme] || palettes.dark;

        return Array.from({ length: count }, (_, i) => ({
            solid: palette[i % palette.length],
            fill: parseColor(palette[i % palette.length], 0.1),
            border: palette[i % palette.length],
        }));
    };

    return {
        // Color schemes
        primaryColors,
        secondaryColors,
        statusColors,
        gridColors,
        textColors,
        backgroundColors,

        // Utilities
        getDefaultChartOptions,
        getDefaultDataset,
        getColorPalette,
        parseColor,
    };
}