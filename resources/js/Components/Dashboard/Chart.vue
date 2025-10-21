<template>
    <div class="chart-container">
        <h3 class="chart-title">{{ title }}</h3>
        <div class="chart-wrapper" :style="{ height: height + 'px' }">
            <canvas :id="chartId"></canvas>
        </div>
    </div>
</template>

<script setup>
import { onMounted, ref, onUnmounted, computed } from 'vue';

const props = defineProps({
    chartId: {
        type: String,
        required: true
    },
    title: {
        type: String,
        required: true
    },
    type: {
        type: String,
        default: 'line'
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
        default: 120
    },
    options: {
        type: Object,
        default: () => ({})
    }
});

const chartRef = ref(null);

// Computed property to create a stable data structure
const chartData = computed(() => {
    if (!props.data || !props.data.datasets || !Array.isArray(props.data.datasets)) {
        return {
            labels: [],
            datasets: [{
                label: 'Uptime %',
                data: [],
                fill: true,
                tension: 0.3,
                pointRadius: 2,
                backgroundColor: 'rgba(110, 231, 183, 0.1)',
                borderColor: 'rgba(110, 231, 183, 1)',
                pointBackgroundColor: 'rgba(110, 231, 183, 1)',
            }]
        };
    }

    return {
        labels: props.data.labels || [],
        datasets: props.data.datasets.map(dataset => ({
            ...dataset,
            borderColor: dataset.borderColor || '#6ee7b7',
            backgroundColor: dataset.backgroundColor || (props.type === 'line' ? 'rgba(110, 231, 183, 0.1)' : '#6ee7b7'),
            tension: dataset.tension !== undefined ? dataset.tension : 0.3,
            pointRadius: dataset.pointRadius !== undefined ? dataset.pointRadius : 2,
            barThickness: dataset.barThickness || 18,
            data: dataset.data || []
        }))
    };
});

onMounted(async () => {
    // Import Chart.js dynamically
    const { Chart, registerables } = await import('chart.js');
    Chart.register(...registerables);
    
    const ctx = document.getElementById(props.chartId);
    
    const defaultOptions = {
        responsive: true,
        maintainAspectRatio: false,
        resizeDelay: 0,
        animation: {
            duration: 0
        },
        plugins: {
            legend: {
                display: false
            }
        },
        layout: {
            padding: 0
        },
        scales: props.type === 'line' ? {
            y: {
                beginAtZero: false,
                grid: {
                    color: 'rgba(255, 255, 255, 0.1)'
                },
                ticks: {
                    color: '#9aa4b2'
                }
            },
            x: {
                grid: {
                    color: 'rgba(255, 255, 255, 0.05)'
                },
                ticks: {
                    color: '#9aa4b2'
                }
            }
        } : {
            y: {
                grid: {
                    color: 'rgba(255, 255, 255, 0.1)'
                },
                ticks: {
                    color: '#9aa4b2'
                }
            },
            x: {
                grid: {
                    color: 'rgba(255, 255, 255, 0.05)'
                },
                ticks: {
                    color: '#9aa4b2'
                }
            }
        }
    };

    chartRef.value = new Chart(ctx, {
        type: props.type,
        data: chartData.value,
        options: { ...defaultOptions, ...props.options }
    });
});

onUnmounted(() => {
    if (chartRef.value) {
        chartRef.value.destroy();
    }
});
</script>

<style scoped>
.chart-container {
    background: #0b1220;
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
    width: 100%;
    max-width: 100%;
    overflow: hidden;
    position: relative;
    box-sizing: border-box;
}

.chart-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: #e6eef6;
    font-weight: 500;
}

.chart-wrapper {
    position: relative;
    width: 100%;
    max-width: 100%;
    overflow: hidden;
}

.chart-wrapper canvas {
    width: 100% !important;
    height: 100% !important;
    max-width: 100% !important;
}

@media (max-width: 768px) {
    .chart-container {
        padding: 12px;
        border-radius: 8px;
    }
    
    .chart-title {
        font-size: 13px;
        margin-bottom: 10px;
    }
}

@media (max-width: 480px) {
    .chart-container {
        padding: 8px;
    }
    
    .chart-title {
        font-size: 12px;
        margin-bottom: 8px;
    }
}
</style>