<template>
    <div class="horizontal-chart-container">
        <h3 class="chart-title">{{ title }}</h3>
        <div class="chart-wrapper" :style="{ height: height + 'px' }">
            <canvas ref="canvasRef" role="img" :aria-label="title" :class="{ 'chart-canvas-empty': !hasData }"></canvas>
            <p v-if="!hasData" class="chart-empty">{{ loading ? 'Loading…' : 'No data for this period' }}</p>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref, onUnmounted, computed, watch, toRaw } from 'vue';
import { useChartTheme } from '@/composables/useChartTheme.js';

const props = defineProps({
    chartId: {
        type: String,
        required: true
    },
    title: {
        type: String,
        required: true
    },
    data: {
        type: Object,
        required: true
    },
    width: {
        type: Number,
        default: 800
    },
    height: {
        type: Number,
        default: 300
    },
    options: {
        type: Object,
        default: () => ({})
    },
    // The page is still fetching this chart's data (a deferred prop).
    loading: {
        type: Boolean,
        default: false
    }
});

const { getColorPalette, textColors, backgroundColors, gridColors } = useChartTheme();

const chartRef = ref(null);
const canvasRef = ref(null);
const resizeObserver = ref(null);
const isUpdating = ref(false);
const isMounted = ref(false);
const chartConstructor = ref(null);

// Computed property to create a stable data structure for horizontal bar chart
const chartData = computed(() => {
    if (!props.data || !props.data.datasets || !Array.isArray(props.data.datasets)) {
        const palette = getColorPalette(1);
        return {
            labels: [],
            datasets: [{
                label: 'Value',
                data: [],
                backgroundColor: palette[0].solid,
                borderColor: palette[0].border,
                borderWidth: 1,
                borderRadius: 4,
                borderSkipped: false,
            }]
        };
    }

    const palette = getColorPalette(props.data.datasets.length);

    return {
        labels: props.data.labels || [],
        datasets: props.data.datasets.map((dataset, index) => {
            const colors = palette[index];
            return {
                ...dataset,
                backgroundColor: dataset.backgroundColor || colors.solid,
                borderColor: dataset.borderColor || colors.border,
                borderWidth: dataset.borderWidth !== undefined ? dataset.borderWidth : 1,
                borderRadius: dataset.borderRadius !== undefined ? dataset.borderRadius : 4,
                borderSkipped: dataset.borderSkipped !== undefined ? dataset.borderSkipped : false,
                data: dataset.data || []
            };
        })
    };
});

// Any plotted value at all; 0 counts, so a chart of zero errors still draws.
const hasData = computed(() => chartData.value.datasets.some((dataset) =>
    dataset.data.some((value) => {
        const x = value !== null && typeof value === 'object' ? value.x : value;

        return x !== null && x !== undefined;
    })
));

const createChart = () => {
    const canvas = canvasRef.value;
    if (!canvas) return;
    
    if (chartRef.value) {
        chartRef.value.destroy();
        chartRef.value = null;
    }
    const ctx = canvas.getContext('2d');
    if (!ctx) {
        console.error('Canvas context not available for chart:', props.title);
        return;
    }
    const defaultOptions = {
        indexAxis: 'y', // This makes it horizontal
        responsive: true,
        maintainAspectRatio: false,
        resizeDelay: 0,
        animation: false,
        plugins: {
            legend: {
                display: false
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
            }
        },
        layout: {
            padding: {
                left: 10,
                right: 20,
                top: 10,
                bottom: 10
            }
        },
        scales: {
            x: {
                beginAtZero: true,
                grid: {
                    color: gridColors.value.grid,
                    drawBorder: false
                },
                ticks: {
                    color: textColors.value.secondary,
                    font: {
                        size: 11
                    },
                    padding: 8,
                    callback: function(value) {
                        // Format large numbers
                        if (value >= 1000000) {
                            return (value / 1000000).toFixed(1) + 'M';
                        } else if (value >= 1000) {
                            return (value / 1000).toFixed(1) + 'K';
                        }
                        return value;
                    }
                }
            },
            y: {
                grid: {
                    display: false,
                    drawBorder: false
                },
                ticks: {
                    color: textColors.value.primary,
                    font: {
                        size: 12,
                        weight: '500'
                    },
                    padding: 12,
                    crossAlign: 'far'
                }
            }
        },
        elements: {
            bar: {
                borderRadius: 4,
                borderSkipped: false,
            }
        }
    };

    try {
        chartRef.value = new chartConstructor.value(canvas, {
            type: 'bar',
            data: chartData.value,
            options: { 
                ...defaultOptions, 
                ...props.options
            }
        });
    } catch (error) {
        console.error('Error creating chart:', error);
    }
};

onMounted(async () => {
    isMounted.value = true;
    // Import Chart.js dynamically
    const { Chart, registerables } = await import('chart.js');
    Chart.register(...registerables);
    chartConstructor.value = Chart;

    // The parent may have replaced this chart (e.g. a :key bump when data
    // arrives) while Chart.js was loading; then there is nothing to draw.
    const canvas = canvasRef.value;
    if (!isMounted.value || !canvas) {
        return;
    }

    // Handle canvas context loss/restoration
    canvas.addEventListener('contextlost', (event) => {
        event.preventDefault();
        console.log('Canvas context lost for chart:', props.title);
        if (chartRef.value) {
            chartRef.value.destroy();
            chartRef.value = null;
        }
    });

    canvas.addEventListener('contextrestored', () => {
        console.log('Canvas context restored for chart:', props.title);
        if (canvas.offsetWidth > 0 && canvas.offsetHeight > 0 && chartConstructor.value) {
            createChart();
        }
    });

    // Create ResizeObserver to handle canvas size changes
    resizeObserver.value = new ResizeObserver(() => {
        if (canvas.offsetWidth > 0 && canvas.offsetHeight > 0) {
            if (!chartRef.value && chartConstructor.value) {
                createChart();
            } else if (chartRef.value) {
                // Update existing chart
                try {
                    chartRef.value.resize();
                } catch (error) {
                    console.error('Error resizing chart:', error);
                    if (chartConstructor.value) {
                        createChart();
                    }
                }
            }
        } else {
            if (chartRef.value) {
                chartRef.value.destroy();
                chartRef.value = null;
            }
        }
    });

    resizeObserver.value.observe(canvas);

    // Create chart if canvas has size
    if (canvas.offsetWidth > 0 && canvas.offsetHeight > 0) {
        createChart();
    }
});

// Watch for data changes and update the chart
watch(() => props.data, async (newData) => {
    // Prevent updates if component is unmounted
    if (!isMounted.value) {
        return;
    }
    
    // Prevent re-entrant updates
    if (isUpdating.value) {
        return;
    }
    
    const hasValidData = newData?.labels?.length > 0 && 
                         newData?.datasets?.length > 0 &&
                         newData?.datasets[0]?.data?.length > 0;
    
    if (!hasValidData) {
        return;
    }
    
    if (chartRef.value && chartRef.value.ctx) {
        isUpdating.value = true;
        
        try {
            // Use toRaw and JSON serialization to completely break reactivity
            const rawData = toRaw(chartData.value);
            const plainData = JSON.parse(JSON.stringify(rawData));
            
            chartRef.value.data.labels = plainData.labels;
            chartRef.value.data.datasets = plainData.datasets;
            chartRef.value.update('none');
        } catch (error) {
            console.error(`[${props.title}] Error updating chart:`, error);
            // If update fails, try recreating the chart
            if (canvasRef.value && canvasRef.value.offsetWidth > 0 && canvasRef.value.offsetHeight > 0 && chartConstructor.value) {
                createChart();
            }
        } finally {
            // Use setTimeout to ensure we don't block the next update
            setTimeout(() => {
                isUpdating.value = false;
            }, 0);
        }
    }
});

onUnmounted(() => {
    isMounted.value = false;
    if (resizeObserver.value) {
        resizeObserver.value.disconnect();
        resizeObserver.value = null;
    }
    if (chartRef.value) {
        try {
            // Stop all animations immediately to prevent "reading 'save' of null" errors
            chartRef.value.stop();
            // Destroy the chart
            chartRef.value.destroy();
            chartRef.value = null;
        } catch (error) {
            console.error(`[${props.title}] Error during cleanup:`, error);
        }
    }
});
</script>

<style scoped>
.horizontal-chart-container {
    background: var(--bg-card);
    border-radius: 12px;
    padding: 16px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    width: 100%;
    max-width: 100%;
    overflow: hidden;
    position: relative;
    box-sizing: border-box;
    border: 1px solid var(--border-primary);
}

.chart-title {
    margin: 0 0 16px 0;
    font-size: 16px;
    color: var(--text-primary);
    font-weight: 600;
    text-align: left;
}

.chart-wrapper {
    position: relative;
    width: 100%;
    max-width: 100%;
    overflow: hidden;
    min-height: 200px; /* Ensure minimum height */
}

/* Mobile responsiveness */
@media (max-width: 768px) {
    .horizontal-chart-container {
        padding: 14px;
        border-radius: 10px;
    }

    .chart-title {
        font-size: 14px;
        margin-bottom: 14px;
    }

    .chart-wrapper {
        height: 250px !important;
    }
}

@media (max-width: 480px) {
    .horizontal-chart-container {
        padding: 12px;
        border-radius: 8px;
    }

    .chart-title {
        font-size: 13px;
        margin-bottom: 12px;
    }

    .chart-wrapper {
        height: 200px !important;
    }
}

/* Ensure canvas takes full width */
.chart-wrapper canvas {
    width: 100% !important;
    height: 100% !important;
    max-width: 100% !important;
}

/* Hide bare axes when there is nothing to plot; the chart stays mounted so
   it can draw in place when data arrives. */
.chart-wrapper canvas.chart-canvas-empty {
    visibility: hidden;
}

.chart-empty {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0;
    font-size: 13px;
    color: var(--text-muted);
}

/* Custom scrollbar for very small screens */
@media (max-width: 480px) {
    .chart-wrapper {
        overflow-x: auto;
        overflow-y: hidden;
    }
}
</style>