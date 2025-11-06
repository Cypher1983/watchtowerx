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
const { getDefaultChartOptions, getDefaultDataset, primaryColors, textColors, gridColors } = useChartTheme();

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
                backgroundColor: primaryColors.value.fill,
                borderColor: primaryColors.value.border,
                pointBackgroundColor: primaryColors.value.point,
            }]
        };
    }

    return {
        labels: props.data.labels || [],
        datasets: props.data.datasets.map(dataset => ({
            ...dataset,
            ...getDefaultDataset(props.type),
            data: dataset.data || []
        }))
    };
});

onMounted(async () => {
    // Import Chart.js dynamically
    const { Chart, registerables } = await import('chart.js');
    Chart.register(...registerables);
    
    const ctx = document.getElementById(props.chartId);
    
    const defaultOptions = getDefaultChartOptions({
        resizeDelay: 0,
        animation: {
            duration: 0
        },
        layout: {
            padding: 0
        }
    });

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
    background: var(--bg-card);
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
    color: var(--text-primary);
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