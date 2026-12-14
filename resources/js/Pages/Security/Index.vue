<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const props = defineProps({
    overview: { type: Object, required: true },
});

const { formatDateTime, formatRelative } = useDateTime();

const filters = reactive({
    severity: props.overview.filters?.severity ?? '',
    source: props.overview.filters?.source ?? '',
    environment: props.overview.filters?.environment ?? 'all',
});

const findings = computed(() => props.overview.findings ?? []);
const counts = computed(() => props.overview.counts ?? {});

const applyFilters = () => {
    router.get(route('security.index'), {
        severity: filters.severity || undefined,
        source: filters.source || undefined,
        environment: filters.environment === 'all' ? undefined : filters.environment,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const clearFilters = () => {
    filters.severity = '';
    filters.source = '';
    filters.environment = 'all';
    applyFilters();
};

const hasFilters = computed(() => Boolean(filters.severity || filters.source || filters.environment !== 'all'));

const severityLabel = (severity) => severity.charAt(0).toUpperCase() + severity.slice(1);

const filterCount = (severity) => counts.value[severity] ?? 0;
</script>

<template>
    <Head title="Security" />

    <AuthenticatedLayout>
        <template #header>
            <div class="security-header">
                <div>
                    <p class="security-kicker">Fleet posture</p>
                    <h1 class="security-title">Security findings</h1>
                    <p class="security-subtitle">
                        Open weaknesses across every monitored site and server
                    </p>
                </div>
                <div class="security-evaluation">
                    <span class="evaluation-dot" />
                    <span v-if="overview.evaluated_at">
                        Evaluated {{ formatRelative(overview.evaluated_at) }}
                    </span>
                    <span v-else>Not evaluated yet</span>
                </div>
            </div>
        </template>

        <div class="security-page">
            <section class="severity-summary" aria-label="Security finding summary">
                <button
                    v-for="severity in ['critical', 'high', 'medium', 'low']"
                    :key="severity"
                    type="button"
                    class="severity-card"
                    :class="[`severity-card--${severity}`, { 'severity-card--active': filters.severity === severity }]"
                    @click="filters.severity = filters.severity === severity ? '' : severity; applyFilters()"
                >
                    <span class="severity-card__count">{{ filterCount(severity) }}</span>
                    <span class="severity-card__label">{{ severityLabel(severity) }}</span>
                </button>
            </section>

            <div class="security-toolbar">
                <label class="security-filter">
                    <span>Severity</span>
                    <select v-model="filters.severity" @change="applyFilters">
                        <option value="">All severities</option>
                        <option value="critical">Critical</option>
                        <option value="high">High</option>
                        <option value="medium">Medium</option>
                        <option value="low">Low</option>
                    </select>
                </label>

                <label class="security-filter">
                    <span>Source</span>
                    <select v-model="filters.source" @change="applyFilters">
                        <option value="">All sources</option>
                        <option v-for="source in overview.sources" :key="source.value" :value="source.value">
                            {{ source.label }}
                        </option>
                    </select>
                </label>

                <label class="security-filter">
                    <span>Environment</span>
                    <select v-model="filters.environment" @change="applyFilters">
                        <option v-for="environment in overview.environments" :key="environment.value" :value="environment.value">
                            {{ environment.label }}
                        </option>
                    </select>
                </label>

                <button v-if="hasFilters" type="button" class="security-clear" @click="clearFilters">
                    Clear filters
                </button>
            </div>

            <section v-if="findings.length" class="findings-list" aria-label="Open security findings">
                <article v-for="finding in findings" :key="finding.id" class="finding-row">
                    <div class="finding-severity" :class="`finding-severity--${finding.severity}`">
                        <span>{{ severityLabel(finding.severity) }}</span>
                    </div>

                    <div class="finding-body">
                        <div class="finding-heading">
                            <span class="finding-source">{{ finding.source_label }}</span>
                            <span class="finding-age">First seen {{ formatRelative(finding.first_seen_at) }}</span>
                        </div>
                        <h2>{{ finding.title }}</h2>
                        <p v-if="finding.recommendation" class="finding-recommendation">
                            {{ finding.recommendation }}
                        </p>
                        <a
                            v-if="finding.link"
                            :href="finding.link"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="finding-link"
                        >
                            View evidence →
                        </a>
                        <div v-if="finding.advisories.length" class="finding-advisories">
                            <a
                                v-for="advisory in finding.advisories"
                                :key="advisory.advisory_id"
                                :href="advisory.link"
                                target="_blank"
                                rel="noopener noreferrer"
                            >
                                {{ advisory.advisory_id || advisory.title }}
                            </a>
                        </div>
                    </div>

                    <Link
                        v-if="finding.subject"
                        :href="finding.subject.href"
                        class="finding-subject"
                    >
                        <span class="finding-subject__type">
                            {{ finding.subject.type === 'server' ? 'Server' : 'Site' }}
                            · {{ finding.subject.environment }}
                        </span>
                        <span class="finding-subject__name">{{ finding.subject.name }}</span>
                        <span class="finding-subject__arrow" aria-hidden="true">→</span>
                    </Link>
                </article>
            </section>

            <section v-else class="security-empty">
                <div class="security-empty__mark" aria-hidden="true">
                    <span />
                </div>
                <h2>No open findings</h2>
                <p v-if="hasFilters">No findings match the active filters.</p>
                <p v-else>WatchTowerX has no unresolved security findings.</p>
                <button v-if="hasFilters" type="button" @click="clearFilters">Clear filters</button>
            </section>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.security-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 1.5rem;
}

.security-kicker {
    margin: 0 0 0.25rem;
    color: var(--text-accent);
    font-size: 0.6875rem;
    font-weight: 800;
    letter-spacing: 0.16em;
    text-transform: uppercase;
}

.security-title {
    margin: 0;
    color: var(--text-primary);
    font-size: clamp(1.5rem, 3vw, 2.25rem);
    line-height: 1.05;
    letter-spacing: -0.035em;
}

.security-subtitle {
    margin: 0.45rem 0 0;
    color: var(--text-secondary);
    font-size: 0.875rem;
}

.security-evaluation {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    min-height: 2.25rem;
    border: 1px solid var(--border-primary);
    border-radius: 999px;
    padding: 0.45rem 0.75rem;
    color: var(--text-secondary);
    background: var(--bg-secondary);
    font-size: 0.75rem;
    white-space: nowrap;
}

.evaluation-dot {
    width: 0.45rem;
    height: 0.45rem;
    border-radius: 50%;
    background: var(--status-success);
    box-shadow: 0 0 12px color-mix(in srgb, var(--status-success) 70%, transparent);
}

.security-page {
    max-width: 1600px;
    margin: 0 auto;
    padding: 1.5rem;
}

.severity-summary {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.75rem;
    margin-bottom: 1rem;
}

.severity-card {
    display: flex;
    align-items: baseline;
    gap: 0.65rem;
    min-height: 5.25rem;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
    padding: 1rem 1.15rem;
    text-align: left;
    color: var(--text-primary);
    background:
        linear-gradient(135deg, color-mix(in srgb, var(--bg-hover) 35%, transparent), transparent 70%),
        var(--bg-secondary);
    cursor: pointer;
    transition: border-color 150ms ease, transform 150ms ease, background 150ms ease;
}

.severity-card:hover,
.severity-card--active {
    transform: translateY(-2px);
    border-color: var(--text-accent);
}

.severity-card__count {
    font-size: 2.25rem;
    line-height: 1;
    font-weight: 800;
    letter-spacing: -0.05em;
}

.severity-card__label {
    color: var(--text-secondary);
    font-size: 0.75rem;
    font-weight: 800;
    letter-spacing: 0.08em;
    text-transform: uppercase;
}

.severity-card--critical .severity-card__count { color: var(--status-critical); }
.severity-card--high .severity-card__count { color: var(--status-error); }
.severity-card--medium .severity-card__count { color: var(--status-warning); }
.severity-card--low .severity-card__count { color: var(--status-info); }

.security-toolbar {
    display: flex;
    align-items: flex-end;
    gap: 0.75rem;
    margin-bottom: 0.75rem;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
    padding: 0.75rem;
    background: var(--bg-secondary);
}

.security-filter {
    display: grid;
    gap: 0.35rem;
    min-width: 10rem;
    color: var(--text-secondary);
    font-size: 0.6875rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.security-filter select {
    min-height: 2.5rem;
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    padding: 0 2.25rem 0 0.75rem;
    color: var(--text-primary);
    background: var(--bg-primary);
    font-size: 0.8125rem;
    font-weight: 600;
    text-transform: none;
}

.security-clear {
    min-height: 2.5rem;
    margin-left: auto;
    border: 0;
    color: var(--text-accent);
    background: transparent;
    font-size: 0.8125rem;
    font-weight: 700;
}

.findings-list {
    display: grid;
    gap: 0.5rem;
}

.finding-row {
    display: grid;
    grid-template-columns: 6.5rem minmax(0, 1fr) minmax(11rem, 18rem);
    border: 1px solid var(--border-primary);
    border-radius: 8px;
    overflow: hidden;
    background: var(--bg-secondary);
    transition: border-color 150ms ease, background 150ms ease;
}

.finding-row:hover {
    border-color: color-mix(in srgb, var(--text-accent) 45%, var(--border-primary));
    background: var(--bg-hover);
}

.finding-severity {
    display: grid;
    place-items: center;
    border-right: 1px solid var(--border-primary);
    color: var(--text-secondary);
    background:
        linear-gradient(135deg, color-mix(in srgb, currentColor 10%, transparent), transparent);
    font-size: 0.6875rem;
    font-weight: 900;
    letter-spacing: 0.12em;
    text-transform: uppercase;
}

.finding-severity--critical { color: var(--status-critical); }
.finding-severity--high { color: var(--status-error); }
.finding-severity--medium { color: var(--status-warning); }
.finding-severity--low { color: var(--status-info); }

.finding-body {
    min-width: 0;
    padding: 1rem 1.25rem;
}

.finding-heading {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 0.35rem;
}

.finding-source,
.finding-age {
    color: var(--text-secondary);
    font-size: 0.6875rem;
    font-weight: 700;
}

.finding-source {
    color: var(--text-accent);
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.finding-body h2 {
    margin: 0;
    color: var(--text-primary);
    font-size: 1rem;
    line-height: 1.35;
}

.finding-recommendation {
    margin: 0.35rem 0 0;
    color: var(--text-secondary);
    font-size: 0.8125rem;
    line-height: 1.5;
}

.finding-link {
    display: inline-block;
    margin-top: 0.55rem;
    color: var(--text-accent);
    font-size: 0.75rem;
    font-weight: 800;
    text-decoration: none;
}

.finding-advisories {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    margin-top: 0.65rem;
}

.finding-advisories a {
    border: 1px solid var(--border-primary);
    border-radius: 999px;
    padding: 0.25rem 0.55rem;
    color: var(--text-accent);
    background: var(--bg-primary);
    font-size: 0.6875rem;
    font-weight: 700;
    text-decoration: none;
}

.finding-subject {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: center;
    border-left: 1px solid var(--border-primary);
    padding: 1rem 3rem 1rem 1.25rem;
    color: var(--text-primary);
    text-decoration: none;
}

.finding-subject__type {
    color: var(--text-secondary);
    font-size: 0.6875rem;
    font-weight: 700;
    text-transform: uppercase;
}

.finding-subject__name {
    margin-top: 0.25rem;
    font-size: 0.9375rem;
    font-weight: 800;
}

.finding-subject__arrow {
    position: absolute;
    right: 1.1rem;
    color: var(--text-accent);
    font-size: 1.25rem;
}

.security-empty {
    display: grid;
    place-items: center;
    min-height: 22rem;
    border: 1px solid var(--border-primary);
    border-radius: 10px;
    padding: 3rem 1.5rem;
    text-align: center;
    background:
        radial-gradient(circle at 50% 38%, color-mix(in srgb, var(--status-success) 8%, transparent), transparent 14rem),
        var(--bg-secondary);
}

.security-empty__mark {
    display: grid;
    place-items: center;
    width: 4.5rem;
    height: 4.5rem;
    margin-bottom: 0.5rem;
    border: 1px solid var(--status-success);
    border-radius: 50%;
    box-shadow: 0 0 30px color-mix(in srgb, var(--status-success) 16%, transparent);
}

.security-empty__mark span {
    width: 1.8rem;
    height: 0.8rem;
    border-left: 3px solid var(--status-success);
    border-bottom: 3px solid var(--status-success);
    transform: translateY(-0.15rem) rotate(-45deg);
}

.security-empty h2 {
    margin: 0.5rem 0 0;
    color: var(--text-primary);
}

.security-empty p {
    margin: 0.35rem 0 1rem;
    color: var(--text-secondary);
}

.security-empty button {
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    padding: 0.55rem 0.85rem;
    color: var(--text-primary);
    background: var(--bg-primary);
}

@media (max-width: 900px) {
    .security-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .severity-summary {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .security-toolbar {
        align-items: stretch;
        flex-wrap: wrap;
    }

    .security-filter {
        flex: 1 1 12rem;
    }

    .security-clear {
        margin-left: 0;
    }

    .finding-row {
        grid-template-columns: 5.5rem minmax(0, 1fr);
    }

    .finding-subject {
        grid-column: 1 / -1;
        border-top: 1px solid var(--border-primary);
        border-left: 0;
    }
}

@media (max-width: 540px) {
    .security-page {
        padding: 1rem 0.75rem;
    }

    .severity-summary {
        gap: 0.5rem;
    }

    .severity-card {
        min-height: 4.5rem;
        padding: 0.75rem;
    }

    .severity-card__count {
        font-size: 1.75rem;
    }

    .security-toolbar {
        display: grid;
        grid-template-columns: 1fr;
    }

    .security-filter {
        min-width: 0;
    }

    .finding-row {
        grid-template-columns: 1fr;
    }

    .finding-severity {
        min-height: 2.25rem;
        border-right: 0;
        border-bottom: 1px solid var(--border-primary);
    }

    .finding-heading {
        align-items: flex-start;
        flex-direction: column;
        gap: 0.25rem;
    }

    .finding-body {
        padding: 0.85rem;
    }
}
</style>
