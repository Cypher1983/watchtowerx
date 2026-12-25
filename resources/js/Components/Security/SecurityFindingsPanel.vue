<script setup>
import { computed } from 'vue';
import { useDateTime } from '@/composables/useDateTime.js';
import { severityBadge } from '@/composables/usePackageAdvisories.js';
import { gradeTone } from '@/utils/securityGrade.js';
import SecurityGradeLegend from '@/Components/Security/SecurityGradeLegend.vue';

const props = defineProps({
    // { grade, counts: { critical, high, medium, low }, findings: [...], evaluated_at, legend: { grades, next_step, includes_related } }
    security: { type: Object, required: true },
    // The page's own subject ('site' or 'server'): findings of anything else name what they belong to.
    context: { type: String, required: true },
});

const { formatDateTime, formatRelative } = useDateTime();

const SEVERITIES = ['critical', 'high', 'medium', 'low'];
const SUBJECT_LABELS = { site: 'Site', server: 'Server' };

const counted = computed(() => SEVERITIES.filter((severity) => props.security.counts?.[severity] > 0));

// Only links Packagist and GitHub gave as https are shown as links.
const safeLink = (url) => (typeof url === 'string' && url.startsWith('https://') ? url : null);
const showsSubject = (finding) => finding.subject.type !== props.context;
</script>

<template>
    <div class="security-layout">
        <section class="security-findings">
            <header class="security-header">
                <span class="grade" :class="`tone--${gradeTone(security.grade)}`" :title="`Security grade ${security.grade}`">{{ security.grade }}</span>
                <div class="security-summary">
                    <h3 class="section-title">Security findings</h3>
                    <p class="muted">
                        <template v-if="security.findings.length">
                            <span v-for="(severity, index) in counted" :key="severity">
                                {{ security.counts[severity] }} {{ severityBadge(severity).label.toLowerCase() }}<template v-if="index < counted.length - 1"> · </template>
                            </span>
                        </template>
                        <template v-else-if="security.evaluated_at">No open findings.</template>
                        <template v-else>Not checked yet.</template>
                        <template v-if="security.evaluated_at">
                            · checked <span :title="formatDateTime(security.evaluated_at)">{{ formatRelative(security.evaluated_at) }}</span>
                        </template>
                    </p>
                </div>
            </header>

            <p v-if="!security.evaluated_at" class="muted">
                Security checks run every hour (the Evaluate security findings scheduled task). They read what BeaconX reports, package advisories, release lines, certificate dates and GitHub alerts.
            </p>

            <ul v-if="security.findings.length" class="finding-list">
                <li v-for="finding in security.findings" :key="finding.id" class="finding">
                    <div class="finding-head">
                        <span class="status-badge" :class="`tone--${severityBadge(finding.severity).tone}`">{{ severityBadge(finding.severity).label }}</span>
                        <span class="finding-title">{{ finding.title }}</span>
                    </div>
                    <p class="finding-meta">
                        {{ finding.source_label }}
                        <template v-if="showsSubject(finding)"> · {{ SUBJECT_LABELS[finding.subject.type] ?? finding.subject.type }} {{ finding.subject.name ?? `#${finding.subject.id}` }}</template>
                        · first seen <span :title="formatDateTime(finding.first_seen_at)">{{ formatRelative(finding.first_seen_at) }}</span>
                        <template v-if="finding.reopened_count"> · came back {{ finding.reopened_count }}×</template>
                    </p>
                    <p v-if="finding.recommendation" class="finding-recommendation">{{ finding.recommendation }}</p>
                    <ul v-if="finding.advisories.length" class="advisory-list">
                        <li v-for="advisory in finding.advisories" :key="advisory.advisory_id">
                            <a
                                v-if="safeLink(advisory.link)"
                                :href="safeLink(advisory.link)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="advisory-link"
                            >{{ advisory.title }}</a>
                            <span v-else>{{ advisory.title }}</span>
                            <span v-if="advisory.cve" class="muted"> · {{ advisory.cve }}</span>
                        </li>
                    </ul>
                    <a
                        v-if="safeLink(finding.link)"
                        :href="safeLink(finding.link)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="advisory-link finding-link"
                    >Open in GitHub</a>
                </li>
            </ul>
        </section>
        <SecurityGradeLegend :grade="security.grade" :legend="security.legend" :context="context" />
    </div>
</template>

<style scoped>
.security-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
    align-items: start;
}

@media (min-width: 1024px) {
    .security-layout {
        grid-template-columns: minmax(0, 1fr) 312px;
    }
}

.security-findings {
    background: var(--bg-hover);
    border: 1px solid var(--border-secondary);
    border-radius: var(--radius-md);
    padding: 16px;
}

.security-header {
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 12px;
}

.grade {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    flex-shrink: 0;
    font-size: 22px;
    font-weight: 800;
    border-radius: var(--radius-md);
    border: 1px solid transparent;
}

.section-title {
    margin: 0 0 2px;
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
}

.finding-list {
    list-style: none;
    margin: 0;
    padding: 0;
}

.finding {
    padding: 12px 0;
    border-top: 1px solid var(--border-secondary);
}

.finding-head {
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.finding-title {
    font-size: var(--text-sm);
    font-weight: 600;
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.finding-meta {
    margin: 4px 0 0;
    font-size: var(--text-xs);
    color: var(--text-secondary);
}

.finding-recommendation {
    margin: 6px 0 0;
    font-size: var(--text-sm);
    color: var(--text-primary);
    overflow-wrap: anywhere;
}

.advisory-list {
    list-style: none;
    margin: 6px 0 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
    font-size: var(--text-xs);
}

.advisory-link {
    color: var(--text-accent);
}

.advisory-link:hover {
    text-decoration: underline;
}

.finding-link {
    display: inline-block;
    margin-top: 6px;
    font-size: var(--text-xs);
}

.muted {
    margin: 0;
    color: var(--text-secondary);
    font-size: var(--text-sm);
}

.status-badge {
    display: inline-block;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: var(--radius-xs);
    border: 1px solid transparent;
    white-space: nowrap;
}

.tone--error   { color: var(--status-error);   background: color-mix(in srgb, var(--status-error) 12%, transparent);   border-color: color-mix(in srgb, var(--status-error) 25%, transparent); }
.tone--warning { color: var(--status-warning); background: color-mix(in srgb, var(--status-warning) 12%, transparent); border-color: color-mix(in srgb, var(--status-warning) 25%, transparent); }
.tone--success { color: var(--status-success); background: color-mix(in srgb, var(--status-success) 12%, transparent); border-color: color-mix(in srgb, var(--status-success) 25%, transparent); }
.tone--info    { color: var(--text-accent);    background: color-mix(in srgb, var(--text-accent) 12%, transparent);    border-color: color-mix(in srgb, var(--text-accent) 25%, transparent); }
.tone--muted   { color: var(--text-secondary); background: color-mix(in srgb, var(--text-secondary) 12%, transparent); border-color: color-mix(in srgb, var(--text-secondary) 25%, transparent); }
</style>
