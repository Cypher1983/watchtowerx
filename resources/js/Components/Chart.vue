<template>
  <canvas :id="canvasId" :width="width" :height="height"></canvas>
</template>

<script setup>
import { onMounted, nextTick, computed, watch } from 'vue'
import { useChartTheme } from '@/composables/useChartTheme.js'

const props = defineProps({
  type: {
    type: String,
    required: true
  },
  data: {
    type: Object,
    required: true
  },
  options: {
    type: Object,
    default: () => ({})
  },
  width: {
    type: [String, Number],
    default: 400
  },
  height: {
    type: [String, Number],
    default: 200
  },
  canvasId: {
    type: String,
    required: true
  }
})

const { getDefaultChartOptions, getDefaultDataset, getColorPalette } = useChartTheme()

// Theme-aware chart options
const themeOptions = computed(() => {
  return getDefaultChartOptions(props.options)
})

// Theme-aware chart data
const themeData = computed(() => {
  if (!props.data || !props.data.datasets) {
    return props.data
  }

  return {
    ...props.data,
    datasets: props.data.datasets.map((dataset, index) => {
      // Get theme colors for this dataset
      const palette = getColorPalette(props.data.datasets.length)
      const colors = palette[index]

      // Apply theme colors if not explicitly set
      return {
        ...dataset,
        backgroundColor: dataset.backgroundColor || colors.fill,
        borderColor: dataset.borderColor || colors.border,
        pointBackgroundColor: dataset.pointBackgroundColor || colors.solid,
        pointBorderColor: dataset.pointBorderColor || colors.border,
      }
    })
  }
})

let chartInstance = null

// Watch for theme changes and update chart
watch(themeOptions, () => {
  if (chartInstance) {
    chartInstance.options = { ...chartInstance.options, ...themeOptions.value }
    chartInstance.update('none') // Update without animation
  }
}, { deep: true })

// Watch for data changes and update chart
watch(() => props.data, () => {
  if (chartInstance) {
    chartInstance.data = themeData.value
    chartInstance.update()
  }
}, { deep: true })

onMounted(async () => {
  await nextTick()

  // Load Chart.js dynamically if not already loaded
  if (typeof window !== 'undefined') {
    if (window.Chart) {
      initChart()
    } else {
      const existingScript = document.querySelector('script[src*="chart.js"]')
      if (!existingScript) {
        const script = document.createElement('script')
        script.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js'
        script.onload = initChart
        document.head.appendChild(script)
      } else {
        existingScript.onload = initChart
      }
    }
  }
})

function initChart() {
  const ctx = document.getElementById(props.canvasId)
  if (ctx && window.Chart) {
    chartInstance = new window.Chart(ctx, {
      type: props.type,
      data: themeData.value,
      options: themeOptions.value
    })
  }
}
</script>