<template>
    <div class="chart-container">
        <h3 class="chart-title">{{ title }}</h3>
        <canvas :id="chartId" :width="width" :height="height"></canvas>
    </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';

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

onMounted(async () => {
    // Import Chart.js dynamically
    const { Chart, registerables } = await import('chart.js');
    Chart.register(...registerables);
    
    const ctx = document.getElementById(props.chartId);
    
    const defaultOptions = {
        responsive: false,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                display: false
            }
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

    const chartData = {
        ...props.data,
        datasets: props.data.datasets.map(dataset => ({
            ...dataset,
            borderColor: dataset.borderColor || '#6ee7b7',
            backgroundColor: dataset.backgroundColor || (props.type === 'line' ? 'rgba(110, 231, 183, 0.1)' : '#6ee7b7'),
            tension: dataset.tension !== undefined ? dataset.tension : 0.3,
            pointRadius: dataset.pointRadius !== undefined ? dataset.pointRadius : 2,
            barThickness: dataset.barThickness || 18
        }))
    };

    chartRef.value = new Chart(ctx, {
        type: props.type,
        data: chartData,
        options: { ...defaultOptions, ...props.options }
    });
});
</script>

<style scoped>
.chart-container {
    background: #0b1220;
    border-radius: 12px;
    padding: 14px;
    box-shadow: 0 6px 18px rgba(4, 8, 15, 0.6);
}

.chart-title {
    margin: 0 0 8px 0;
    font-size: 14px;
    color: #e6eef6;
    font-weight: 500;
}
</style>