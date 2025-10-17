<template>
  <canvas :id="canvasId" :width="width" :height="height"></canvas>
</template>

<script setup>
import { onMounted, nextTick } from 'vue'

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
    new window.Chart(ctx, {
      type: props.type,
      data: props.data,
      options: {
        responsive: false,
        maintainAspectRatio: false,
        ...props.options
      }
    })
  }
}
</script>