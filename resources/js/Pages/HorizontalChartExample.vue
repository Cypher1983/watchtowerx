<template>
    <div class="example-page">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-light mb-2">Horizontal Chart Examples</h1>
            <p class="text-muted">Demonstration of the HorizontalChart component with different data types</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Server Response Times Example -->
            <div class="bg-dark-card rounded-lg p-6">
                <HorizontalChart
                    chart-id="responseTimesChart"
                    title="Average Response Times by Server"
                    :data="responseTimesData"
                    :height="300"
                    :options="{
                        plugins: {
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.dataset.label + ': ' + context.parsed.x + 'ms';
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                ticks: {
                                    callback: function(value) {
                                        return value + 'ms';
                                    }
                                }
                            }
                        }
                    }"
                />
            </div>

            <!-- User Activity Example -->
            <div class="bg-dark-card rounded-lg p-6">
                <HorizontalChart
                    chart-id="userActivityChart"
                    title="User Activity by Department"
                    :data="userActivityData"
                    :height="300"
                    :options="{
                        plugins: {
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.dataset.label + ': ' + context.parsed.x + ' users';
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                ticks: {
                                    callback: function(value) {
                                        return value + ' users';
                                    }
                                }
                            }
                        }
                    }"
                />
            </div>

            <!-- Revenue by Product Example -->
            <div class="bg-dark-card rounded-lg p-6">
                <HorizontalChart
                    chart-id="revenueChart"
                    title="Revenue by Product Category"
                    :data="revenueData"
                    :height="300"
                    :options="{
                        plugins: {
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return '$' + context.parsed.x.toLocaleString();
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                ticks: {
                                    callback: function(value) {
                                        if (value >= 1000000) {
                                            return '$' + (value / 1000000).toFixed(1) + 'M';
                                        } else if (value >= 1000) {
                                            return '$' + (value / 1000).toFixed(0) + 'K';
                                        }
                                        return '$' + value;
                                    }
                                }
                            }
                        }
                    }"
                />
            </div>

            <!-- Error Rates Example -->
            <div class="bg-dark-card rounded-lg p-6">
                <HorizontalChart
                    chart-id="errorRatesChart"
                    title="Error Rates by Service"
                    :data="errorRatesData"
                    :height="300"
                    :options="{
                        plugins: {
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.dataset.label + ': ' + context.parsed.x.toFixed(2) + '%';
                                    }
                                }
                            }
                        },
                        scales: {
                            x: {
                                ticks: {
                                    callback: function(value) {
                                        return value.toFixed(1) + '%';
                                    }
                                }
                            }
                        }
                    }"
                />
            </div>
        </div>

        <!-- Usage Instructions -->
        <div class="mt-8 bg-dark-card rounded-lg p-6">
            <h2 class="text-xl font-semibold text-light mb-4">Usage Instructions</h2>
            <div class="space-y-4 text-muted">
                <div>
                    <h3 class="text-light font-medium mb-2">Basic Usage:</h3>
                    <pre class="bg-black/20 p-3 rounded text-sm overflow-x-auto"><code>&lt;HorizontalChart
    chart-id="uniqueChartId"
    title="Your Chart Title"
    :data="chartData"
    :height="300"
    :options="customOptions"
/&gt;</code></pre>
                </div>

                <div>
                    <h3 class="text-light font-medium mb-2">Data Structure:</h3>
                    <pre class="bg-black/20 p-3 rounded text-sm overflow-x-auto"><code>const chartData = {
    labels: ['Label 1', 'Label 2', 'Label 3'],
    datasets: [{
        label: 'Dataset Name',
        data: [100, 200, 150],
        backgroundColor: 'rgba(110, 231, 183, 0.8)',
        borderColor: 'rgba(110, 231, 183, 1)',
        borderWidth: 1
    }]
};</code></pre>
                </div>

                <div>
                    <h3 class="text-light font-medium mb-2">Props:</h3>
                    <ul class="list-disc list-inside space-y-1">
                        <li><code class="text-primary">chartId</code> (required): Unique identifier for the chart canvas</li>
                        <li><code class="text-primary">title</code> (required): Chart title displayed above the chart</li>
                        <li><code class="text-primary">data</code> (required): Chart data object with labels and datasets</li>
                        <li><code class="text-primary">height</code> (optional): Chart height in pixels (default: 300)</li>
                        <li><code class="text-primary">options</code> (optional): Additional Chart.js options to override defaults</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import HorizontalChart from '@/Components/Dashboard/HorizontalChart.vue';

// Server Response Times Data
const responseTimesData = {
    labels: ['Web Server 1', 'Web Server 2', 'API Server', 'Database', 'Cache Server'],
    datasets: [{
        label: 'Response Time',
        data: [45, 67, 89, 123, 34],
        backgroundColor: 'rgba(110, 231, 183, 0.8)',
        borderColor: 'rgba(110, 231, 183, 1)',
        borderWidth: 1,
        borderRadius: 4
    }]
};

// User Activity Data
const userActivityData = {
    labels: ['Engineering', 'Marketing', 'Sales', 'Support', 'HR', 'Finance'],
    datasets: [{
        label: 'Active Users',
        data: [245, 189, 156, 98, 67, 43],
        backgroundColor: 'rgba(96, 165, 250, 0.8)',
        borderColor: 'rgba(96, 165, 250, 1)',
        borderWidth: 1,
        borderRadius: 4
    }]
};

// Revenue Data
const revenueData = {
    labels: ['Software Licenses', 'Consulting Services', 'Support Contracts', 'Training', 'Custom Development'],
    datasets: [{
        label: 'Revenue',
        data: [2500000, 1800000, 950000, 450000, 320000],
        backgroundColor: 'rgba(168, 85, 247, 0.8)',
        borderColor: 'rgba(168, 85, 247, 1)',
        borderWidth: 1,
        borderRadius: 4
    }]
};

// Error Rates Data
const errorRatesData = {
    labels: ['Authentication Service', 'Payment Gateway', 'Email Service', 'File Upload', 'API Gateway'],
    datasets: [{
        label: 'Error Rate',
        data: [0.12, 0.08, 0.15, 0.03, 0.05],
        backgroundColor: 'rgba(251, 146, 60, 0.8)',
        borderColor: 'rgba(251, 146, 60, 1)',
        borderWidth: 1,
        borderRadius: 4
    }]
};
</script>

<style scoped>
.example-page {
    padding: 20px;
    max-width: 1400px;
    margin: 0 auto;
}

.text-light {
    color: #e6eef6;
}

.text-muted {
    color: #9aa4b2;
}

.text-primary {
    color: #6ee7b7;
}

.bg-dark-card {
    background: #0b1220;
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.grid {
    display: grid;
}

.grid-cols-1 {
    grid-template-columns: repeat(1, minmax(0, 1fr));
}

@media (min-width: 1024px) {
    .lg\\:grid-cols-2 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

.gap-6 {
    gap: 1.5rem;
}

.mb-6 {
    margin-bottom: 1.5rem;
}

.mb-2 {
    margin-bottom: 0.5rem;
}

.mb-4 {
    margin-bottom: 1rem;
}

.mt-8 {
    margin-top: 2rem;
}

.p-6 {
    padding: 1.5rem;
}

.p-3 {
    padding: 0.75rem;
}

.rounded-lg {
    border-radius: 0.5rem;
}

.rounded {
    border-radius: 0.25rem;
}

.text-2xl {
    font-size: 1.5rem;
    line-height: 2rem;
}

.text-xl {
    font-size: 1.25rem;
    line-height: 1.75rem;
}

.font-bold {
    font-weight: 700;
}

.font-semibold {
    font-weight: 600;
}

.font-medium {
    font-weight: 500;
}

.space-y-4 > * + * {
    margin-top: 1rem;
}

.space-y-1 > * + * {
    margin-top: 0.25rem;
}

.list-disc {
    list-style-type: disc;
}

.list-inside {
    list-style-position: inside;
}

.overflow-x-auto {
    overflow-x: auto;
}

.bg-black\/20 {
    background-color: rgba(0, 0, 0, 0.2);
}

.text-sm {
    font-size: 0.875rem;
    line-height: 1.25rem;
}
</style>