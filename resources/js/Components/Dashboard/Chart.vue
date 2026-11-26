<template>
    <div class="chart-container">
        <h3 class="chart-title">
            <span>{{ title }}</span>
            <button 
                v-if="tooltip"
                class="info-icon" 
                type="button"
                :title="tooltip"
                :aria-label="tooltip"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                </svg>
            </button>
        </h3>
        <div class="chart-wrapper" :style="{ height: height + 'px' }">
            <canvas ref="canvasRef" :id="chartId"></canvas>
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
    tooltip: {
        type: String,
        default: ''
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

const emit = defineEmits(['point-click']);

const chartRef = ref(null);
const canvasRef = ref(null);
let isUnmounted = false;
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
        datasets: props.data.datasets.map(dataset => {
            const normalized = {
                ...getDefaultDataset(props.type),
                ...dataset,
                data: dataset.data || []
            };

            if (props.type === 'line') {
                if (normalized.fill === undefined || normalized.fill === null || normalized.fill === true) {
                    normalized.fill = 'start';
                }

                if (!normalized.backgroundColor) {
                    normalized.backgroundColor = primaryColors.value.fill;
                }
            }

            return normalized;
        })
    };
});

onMounted(async () => {
    // Import Chart.js dynamically
    const { Chart, registerables } = await import('chart.js');
    Chart.register(...registerables);

    // The parent may have replaced this chart (e.g. a :key bump when data
    // arrives) while Chart.js was loading. Use this instance's own canvas, and
    // stop if it is gone: looking it up by id found the replacement's canvas
    // and failed with "Canvas is already in use".
    const canvas = canvasRef.value;
    if (isUnmounted || !canvas) {
        return;
    }
    
    const ctx = canvas.getContext('2d');
    
    if (!ctx) {
        console.error(`Cannot get 2D context for canvas "${props.chartId}"`);
        return;
    }
    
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

    canvas.addEventListener('click', (event) => {
        const points = chartRef.value.getElementsAtEventForMode(event, 'index', { intersect: false }, true);

        if (!points.length) {
            return;
        }

        const { index, datasetIndex } = points[0];

        emit('point-click', {
            index,
            datasetIndex,
            label: chartRef.value.data.labels?.[index],
            datasetLabel: chartRef.value.data.datasets?.[datasetIndex]?.label,
            value: chartRef.value.data.datasets?.[datasetIndex]?.data?.[index]
        });
    });
});

// Redraw in place when the parent passes refreshed data (e.g. live polling).
// Only data is applied; changed options still need a remount.
watch(chartData, (data) => {
    if (!chartRef.value) {
        return;
    }

    chartRef.value.data = data;
    chartRef.value.update('none');
});

onUnmounted(() => {
    isUnmounted = true;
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
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.info-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: var(--text-secondary);
    opacity: 0.6;
    transition: opacity 0.2s ease, color 0.2s ease;
    cursor: help;
    background: none;
    border: none;
    padding: 0;
}

.info-icon:hover {
    opacity: 1;
    color: var(--text-accent);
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