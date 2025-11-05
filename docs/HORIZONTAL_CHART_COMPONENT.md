# HorizontalChart Component

A Vue.js component for rendering horizontal bar charts using Chart.js 4.5 in the WatchTowerX monitoring dashboard.

## Features

-   **Horizontal Bar Charts**: Displays data as horizontal bars for better readability
-   **Responsive Design**: Adapts to different screen sizes with mobile-first approach
-   **Dark Theme**: Optimized for the WatchTowerX dark theme
-   **Dynamic Imports**: Chart.js is loaded dynamically to reduce bundle size
-   **Customizable**: Extensive options for customization while maintaining consistent styling

## Usage

### Basic Example

```vue
<template>
    <HorizontalChart
        chart-id="myChart"
        title="Server Response Times"
        :data="chartData"
        :height="300"
    />
</template>

<script setup>
import HorizontalChart from "@/Components/Dashboard/HorizontalChart.vue";

const chartData = {
    labels: ["Server 1", "Server 2", "Server 3"],
    datasets: [
        {
            label: "Response Time (ms)",
            data: [45, 67, 89],
            backgroundColor: "rgba(110, 231, 183, 0.8)",
            borderColor: "rgba(110, 231, 183, 1)",
            borderWidth: 1,
        },
    ],
};
</script>
```

### Advanced Example with Custom Options

```vue
<template>
    <HorizontalChart
        chart-id="revenueChart"
        title="Revenue by Product"
        :data="revenueData"
        :height="400"
        :options="{
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function (context) {
                            return '$' + context.parsed.x.toLocaleString();
                        },
                    },
                },
            },
            scales: {
                x: {
                    ticks: {
                        callback: function (value) {
                            return '$' + (value / 1000).toFixed(0) + 'K';
                        },
                    },
                },
            },
        }"
    />
</template>
```

## Props

| Prop      | Type   | Required | Default | Description                                      |
| --------- | ------ | -------- | ------- | ------------------------------------------------ |
| `chartId` | String | Yes      | -       | Unique identifier for the chart canvas element   |
| `title`   | String | Yes      | -       | Title displayed above the chart                  |
| `data`    | Object | Yes      | -       | Chart data containing labels and datasets        |
| `height`  | Number | No       | 300     | Height of the chart in pixels                    |
| `options` | Object | No       | {}      | Additional Chart.js options to override defaults |

## Data Structure

The `data` prop should follow this structure:

```javascript
{
  labels: ['Label 1', 'Label 2', 'Label 3'], // Array of label strings
  datasets: [{
    label: 'Dataset Name',           // Name of the dataset
    data: [100, 200, 150],          // Array of numeric values
    backgroundColor: 'rgba(110, 231, 183, 0.8)', // Bar fill color
    borderColor: 'rgba(110, 231, 183, 1)',       // Bar border color
    borderWidth: 1,                  // Border width
    borderRadius: 4                  // Border radius for rounded corners
  }]
}
```

## Default Options

The component includes sensible defaults optimized for the WatchTowerX theme:

-   **indexAxis**: 'y' (makes bars horizontal)
-   **Responsive**: true
-   **Animation**: Smooth entrance animation
-   **Tooltips**: Dark theme with proper contrast
-   **Scales**: Y-axis for categories, X-axis for values
-   **Colors**: Primary green theme colors
-   **Typography**: Consistent with dashboard design

## Responsive Behavior

-   **Desktop (>1024px)**: Full width with optimal spacing
-   **Tablet (768px-1024px)**: Adjusted height and padding
-   **Mobile (<768px)**: Compact layout with reduced height
-   **Small Mobile (<480px)**: Minimal padding and horizontal scroll if needed

## Color Scheme

The component uses the WatchTowerX color palette:

-   **Background**: `#0b1220` (dark card background)
-   **Text**: `#e6eef6` (light text), `#9aa4b2` (muted text)
-   **Primary**: `#6ee7b7` (primary green)
-   **Borders**: `rgba(255, 255, 255, 0.1)` (subtle borders)

## Examples

See `HorizontalChartExample.vue` for complete examples including:

-   Server response times
-   User activity by department
-   Revenue by product category
-   Error rates by service

## Integration

Import the component in your Vue page:

```javascript
import HorizontalChart from "@/Components/Dashboard/HorizontalChart.vue";
```

Make sure Chart.js is available (loaded dynamically by the component).

## Performance

-   Uses dynamic imports to reduce initial bundle size
-   Properly destroys chart instances on component unmount
-   Optimized for the Chart.js 4.5 API
-   Minimal re-renders with computed properties
