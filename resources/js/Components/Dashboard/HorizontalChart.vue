<template>
    <div class="horizontal-chart-container">
        <h3 class="chart-title">{{ title }}</h3>
        <div class="chart-wrapper" :style="{ height: height + 'px' }">
            <canvas :id="chartId"></canvas>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref, onUnmounted, computed, watch } from 'vue';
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
    }
});

const { getColorPalette, textColors, backgroundColors, gridColors } = useChartTheme();

const chartRef = ref(null);

// Computed property to create a stable data structure for horizontal bar chart
const chartData = computed(() => {
    console.log('HorizontalChart: Computing chartData', props.data);
    
    if (!props.data || !props.data.datasets || !Array.isArray(props.data.datasets)) {
        console.log('HorizontalChart: Returning default data');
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
    console.log('HorizontalChart: Processing data', props.data);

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

onMounted(async () => {
    // Import Chart.js dynamically
    const { Chart, registerables } = await import('chart.js');
    Chart.register(...registerables);

    const ctx = document.getElementById(props.chartId);

    const defaultOptions = {
        indexAxis: 'y', // This makes it horizontal
        responsive: true,
        maintainAspectRatio: false,
        resizeDelay: 0,
        animation: {
            duration: 1000,
            easing: 'easeOutQuart'
        },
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

    chartRef.value = new Chart(ctx, {
        type: 'bar',
        data: chartData.value,
        options: { ...defaultOptions, ...props.options }
    });
});

// Watch for data changes and update the chart
watch(() => chartData, (newChartData) => {
    console.log('HorizontalChart: Watcher triggered with new data', newChartData);
    if (chartRef.value) {
        console.log('HorizontalChart: Updating chart with data', newChartData);
        chartRef.value.data.labels = newChartData.labels || [];
        chartRef.value.data.datasets = newChartData.datasets || [];
        chartRef.value.update('active');
    }
}, { deep: true, immediate: true });

onUnmounted(() => {
    if (chartRef.value) {
        chartRef.value.destroy();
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

/* Custom scrollbar for very small screens */
@media (max-width: 480px) {
    .chart-wrapper {
        overflow-x: auto;
        overflow-y: hidden;
    }
}
</style>