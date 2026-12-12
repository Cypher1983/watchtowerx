<script setup>
import { ref, reactive, computed, nextTick } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import SelectInput from '@/Components/SelectInput.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';
import axios from 'axios';

const props = defineProps({
    mailbox:         { type: Object, required: true },
    telegramConfigs: { type: Array, default: () => [] },
});

// ─── Mailbox form ─────────────────────────────────────────────────────────────
const mailboxForm = useForm({
    name:         props.mailbox.name,
    host:         props.mailbox.host,
    port:         props.mailbox.port,
    encryption:   props.mailbox.encryption,
    username:     props.mailbox.username,
    password:     '',   // blank = keep existing
    folder:       props.mailbox.folder,
    mark_as_seen: props.mailbox.mark_as_seen,
    is_active:    props.mailbox.is_active,
});

useUnsavedChangesGuard(mailboxForm);

const showPassword = ref(false);
const testStatus   = ref(null);
const testLoading  = ref(false);

const encryptionOptions = [
    { value: 'ssl',  label: 'SSL (port 993)' },
    { value: 'tls',  label: 'TLS (STARTTLS, port 143)' },
    { value: 'none', label: 'None' },
];

function saveMailbox() {
    mailboxForm.put(route('settings.email-mailboxes.update', props.mailbox.id));
}

async function testConnection() {
    testLoading.value = true;
    testStatus.value  = null;
    try {
        const { data } = await axios.post(route('settings.email-mailboxes.test-connection', props.mailbox.id));
        testStatus.value = data;
    } catch {
        testStatus.value = { success: false, message: 'Request failed.' };
    } finally {
        testLoading.value = false;
    }
}

// ─── Routing rules ────────────────────────────────────────────────────────────
const rules = ref(props.mailbox.routing_rules ?? []);

const showRuleModal  = ref(false);
const editingRule    = ref(null);   // null = new rule
const ruleToDelete   = ref(null);
const showRuleDelete = ref(false);

const BLANK_EXTRACTION = () => ({
    id:              null,
    field_name:      '',
    source:          'html_body',
    extraction_type: 'xpath',
    pattern:         '',
    attribute:       '',
    max_length:      null,
    fallback:        'N/A',
    priority:        0,
});

const BLANK_RULE = () => ({
    id:               null,
    name:             '',
    priority:         rules.value.length,
    subject_contains: '',
    subject_regex:    '',
    from_contains:    '',
    from_regex:       '',
    match_mode:       'all',
    telegram_config_id: null,
    header_text:      '',
    message_template: '',
    stop_processing:      true,
    is_active:            true,
    disable_link_preview: false,
    field_extractions: [],
});

const ruleForm = reactive(BLANK_RULE());
const ruleSaving = ref(false);
const ruleErrors = ref({});

const matchModeOptions = [
    { value: 'all', label: 'All conditions must match' },
    { value: 'any', label: 'Any condition matches' },
];
const sourceOptions = [
    { value: 'html_body',  label: 'HTML Body' },
    { value: 'text_body',  label: 'Plain Text Body' },
    { value: 'subject',    label: 'Subject' },
    { value: 'from_email', label: 'From Email' },
    { value: 'headers',    label: 'Raw Headers' },
];
const extractionTypeOptions = [
    { value: 'xpath',        label: 'XPath (HTML tables)' },
    { value: 'regex',        label: 'Regex (pattern match)' },
    { value: 'css_selector', label: 'CSS Selector' },
    { value: 'full_text',    label: 'Full Text (stripped HTML)' },
    { value: 'first_link',   label: 'First URL / Link' },
];

const builtInFields = ['{subject}', '{from_email}', '{from_name}', '{received_at}', '{mailbox_name}', '{body_text}'];

const templatePreview = computed(() => {
    let tpl = ruleForm.message_template;
    builtInFields.forEach(f => { tpl = tpl.replaceAll(f, `<sample ${f.slice(1, -1)}>`); });
    ruleForm.field_extractions.forEach(fe => {
        if (fe.field_name) tpl = tpl.replaceAll('{' + fe.field_name + '}', `<${fe.field_name} value>`);
    });
    return tpl;
});

function openNewRule() {
    editingRule.value = null;
    Object.assign(ruleForm, BLANK_RULE());
    ruleErrors.value = {};
    showRuleModal.value = true;
}

function openEditRule(rule) {
    editingRule.value = rule;
    Object.assign(ruleForm, {
        ...rule,
        field_extractions: rule.field_extractions.map(fe => ({ ...fe })),
    });
    ruleErrors.value = {};
    showRuleModal.value = true;
}

function closeRuleModal() {
    showRuleModal.value = false;
    editingRule.value = null;
}

const extractionRefs = ref([]);

function addExtraction() {
    ruleForm.field_extractions.push(BLANK_EXTRACTION());

    nextTick(() => {
        const cards = extractionRefs.value;
        cards[cards.length - 1]?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
}

function removeExtraction(idx) {
    ruleForm.field_extractions.splice(idx, 1);
}

async function saveRule() {
    ruleSaving.value = true;
    ruleErrors.value = {};
    const payload = { ...ruleForm };

    try {
        if (editingRule.value?.id) {
            await axios.put(route('settings.email-mailboxes.rules.update', { emailMailbox: props.mailbox.id, rule: editingRule.value.id }), payload);
        } else {
            await axios.post(route('settings.email-mailboxes.rules.store', props.mailbox.id), payload);
        }
        router.reload({ only: ['mailbox'] });
        closeRuleModal();
    } catch (err) {
        if (err.response?.status === 422) {
            ruleErrors.value = err.response.data.errors ?? {};
        }
    } finally {
        ruleSaving.value = false;
    }
}

function openDeleteRule(rule) {
    ruleToDelete.value = rule;
    showRuleDelete.value = true;
}
function closeDeleteRule() {
    showRuleDelete.value = false;
    ruleToDelete.value = null;
}
function confirmDeleteRule() {
    router.delete(
        route('settings.email-mailboxes.rules.destroy', { emailMailbox: props.mailbox.id, rule: ruleToDelete.value.id }),
        { onSuccess: closeDeleteRule },
    );
}

function moveRule(index, direction) {
    const newIndex = index + direction;
    if (newIndex < 0 || newIndex >= rules.value.length) return;
    const copy = [...rules.value];
    [copy[index], copy[newIndex]] = [copy[newIndex], copy[index]];
    const ids = copy.map(r => r.id);
    router.patch(route('settings.email-mailboxes.rules.reorder', props.mailbox.id), { ids });
}
</script>

<template>
    <Head :title="`Edit: ${mailbox.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-light">{{ mailbox.name }}</h1>
                    <p class="text-sm text-muted mt-1">Edit mailbox settings and routing rules</p>
                </div>
                <Link :href="route('settings.email-mailboxes.index')">
                    <SecondaryButton>Back to Mailboxes</SecondaryButton>
                </Link>
            </div>
        </template>

        <SettingsShell>
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-8">

                <!-- ── Mailbox connection form ────────────────────────────── -->
                <div>
                    <form @submit.prevent="saveMailbox" class="space-y-5">
                        <FormSection title="Connection">
                        <div class="space-y-5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <InputLabel for="name" value="Display Name" />
                                <TextInput id="name" v-model="mailboxForm.name" class="mt-1 w-full" />
                                <InputError :message="mailboxForm.errors.name" class="mt-1" />
                            </div>
                            <div>
                                <InputLabel for="folder" value="Folder" />
                                <TextInput id="folder" v-model="mailboxForm.folder" class="mt-1 w-full" />
                                <InputError :message="mailboxForm.errors.folder" class="mt-1" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div class="sm:col-span-2">
                                <InputLabel for="host" value="IMAP Host" />
                                <TextInput id="host" v-model="mailboxForm.host" class="mt-1 w-full" />
                                <InputError :message="mailboxForm.errors.host" class="mt-1" />
                            </div>
                            <div>
                                <InputLabel for="port" value="Port" />
                                <TextInput id="port" v-model="mailboxForm.port" type="number" class="mt-1 w-full" />
                                <InputError :message="mailboxForm.errors.port" class="mt-1" />
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <InputLabel for="encryption" value="Encryption" />
                                <SelectInput id="encryption" v-model="mailboxForm.encryption" :options="[{value:'ssl',label:'SSL'},{value:'tls',label:'TLS'},{value:'none',label:'None'}]" class="mt-1 w-full" />
                            </div>
                            <div>
                                <InputLabel for="username" value="Username" />
                                <TextInput id="username" v-model="mailboxForm.username" class="mt-1 w-full" autocomplete="off" />
                                <InputError :message="mailboxForm.errors.username" class="mt-1" />
                            </div>
                            <div>
                                <InputLabel for="password" value="New Password (leave blank to keep)" />
                                <div class="relative mt-1">
                                    <TextInput id="password" v-model="mailboxForm.password" :type="showPassword ? 'text' : 'password'" class="w-full pr-10" autocomplete="new-password" />
                                    <button type="button" class="absolute inset-y-0 right-0 px-3 flex items-center text-muted hover:text-light" :aria-label="showPassword ? 'Hide password' : 'Show password'" :aria-pressed="showPassword" @click="showPassword = !showPassword">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </button>
                                </div>
                                <InputError :message="mailboxForm.errors.password" class="mt-1" />
                            </div>
                        </div>
                        <div class="flex items-center gap-8">
                            <div class="flex items-center gap-3">
                                <ToggleSwitch label="Mark messages as seen after processing" :is-active="mailboxForm.mark_as_seen" @toggle="mailboxForm.mark_as_seen = !mailboxForm.mark_as_seen" />
                                <span class="text-sm text-light">Mark messages as seen</span>
                            </div>
                            <div class="flex items-center gap-3">
                                <ToggleSwitch label="Mailbox active" :is-active="mailboxForm.is_active" @toggle="mailboxForm.is_active = !mailboxForm.is_active" />
                                <span class="text-sm text-light">Active</span>
                            </div>
                        </div>
                        <div v-if="testStatus" class="rounded-lg p-3 text-sm border" :class="testStatus.success ? 'bg-green-400/10 border-green-400/20 text-green-400' : 'bg-red-400/10 border-red-400/20 text-red-400'">
                            {{ testStatus.message }}
                        </div>
                        </div>
                        </FormSection>

                        <FormActionsBar
                            save-label="Save changes"
                            :cancel-href="route('settings.email-mailboxes.index')"
                            :dirty="mailboxForm.isDirty"
                            :processing="mailboxForm.processing"
                        >
                            <template #start>
                                <SecondaryButton type="button" :disabled="testLoading" @click="testConnection">
                                    {{ testLoading ? 'Testing…' : 'Test connection' }}
                                </SecondaryButton>
                            </template>
                        </FormActionsBar>
                    </form>
                </div>

                <!-- ── Routing Rules ──────────────────────────────────────── -->
                <div class="bg-dark-card rounded-lg border border-(--border-primary)">
                    <div class="flex items-center justify-between px-6 py-4 border-b border-(--border-primary)">
                        <div>
                            <h3 class="text-base font-semibold text-light">Routing Rules</h3>
                            <p class="text-sm text-muted mt-0.5">Rules are checked in priority order — first match wins</p>
                        </div>
                        <PrimaryButton @click="openNewRule">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                            </svg>
                            Add Rule
                        </PrimaryButton>
                    </div>

                    <!-- Rules list -->
                    <div v-if="mailbox.routing_rules.length === 0" class="px-6 py-10 text-center text-muted text-sm">
                        No routing rules yet. Add one to start routing emails to Telegram.
                    </div>
                    <div v-else class="divide-y divide-(--border-primary)">
                        <div v-for="(rule, idx) in mailbox.routing_rules" :key="rule.id" class="px-6 py-4">
                            <div class="flex items-start gap-4">
                                <!-- Priority arrows -->
                                <div class="flex flex-col gap-1 mt-1">
                                    <button aria-label="Move rule up" @click="moveRule(idx, -1)" :disabled="idx === 0" class="text-muted hover:text-light disabled:opacity-30">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" /></svg>
                                    </button>
                                    <button aria-label="Move rule down" @click="moveRule(idx, 1)" :disabled="idx === mailbox.routing_rules.length - 1" class="text-muted hover:text-light disabled:opacity-30">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                                    </button>
                                </div>
                                <!-- Rule info -->
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-sm font-medium text-light">{{ rule.name }}</span>
                                        <span class="inline-flex px-2 py-0.5 text-xs rounded-full border" :class="rule.is_active ? 'bg-green-400/10 text-green-400 border-green-400/20' : 'bg-red-400/10 text-red-400 border-red-400/20'">
                                            {{ rule.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                        <span v-if="rule.telegram_config" class="inline-flex px-2 py-0.5 text-xs rounded-full bg-blue-400/10 text-blue-400 border border-blue-400/20">
                                            → {{ rule.telegram_config.name }}
                                        </span>
                                    </div>
                                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-muted">
                                        <span v-if="rule.subject_contains">Subject contains: <code class="text-light">{{ rule.subject_contains }}</code></span>
                                        <span v-if="rule.from_contains">From contains: <code class="text-light">{{ rule.from_contains }}</code></span>
                                        <span v-if="!rule.subject_contains && !rule.subject_regex && !rule.from_contains && !rule.from_regex" class="italic">Match all messages (catch-all)</span>
                                    </div>
                                    <div class="mt-1 text-xs text-muted">
                                        {{ rule.field_extractions.length }} extraction(s)
                                    </div>
                                </div>
                                <!-- Actions -->
                                <div class="flex items-center gap-2">
                                    <button class="text-muted hover:text-yellow-400 transition-colors" title="Edit rule" aria-label="Edit rule" @click="openEditRule(rule)">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                    </button>
                                    <button class="text-muted hover:text-red-400 transition-colors" title="Delete rule" aria-label="Delete rule" @click="openDeleteRule(rule)">
                                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </SettingsShell>

        <!-- ── Rule modal ─────────────────────────────────────────────────── -->
        <Modal :show="showRuleModal" @close="closeRuleModal" max-width="4xl">
            <div class="flex flex-col max-h-[90vh]">
            <h3 class="text-base font-semibold text-light px-6 pt-6 pb-4 shrink-0">{{ editingRule ? 'Edit Rule' : 'New Routing Rule' }}</h3>
            <div class="p-6 space-y-5 overflow-y-auto">
                <!-- Match conditions -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <InputLabel value="Rule Name" />
                        <TextInput v-model="ruleForm.name" class="mt-1 w-full" placeholder="SLA Warning" />
                        <span v-if="ruleErrors.name" class="text-xs text-red-400">{{ ruleErrors.name[0] }}</span>
                    </div>
                    <div>
                        <InputLabel value="Match Mode" />
                        <SelectInput v-model="ruleForm.match_mode" :options="matchModeOptions" class="mt-1 w-full" />
                    </div>
                    <div>
                        <InputLabel value="Subject Contains" />
                        <TextInput v-model="ruleForm.subject_contains" class="mt-1 w-full" placeholder="SLA Warning" />
                    </div>
                    <div>
                        <InputLabel value="Subject Regex (optional)" />
                        <TextInput v-model="ruleForm.subject_regex" class="mt-1 w-full" placeholder="/SLA Warning \d+/i" />
                    </div>
                    <div>
                        <InputLabel value="From Contains" />
                        <TextInput v-model="ruleForm.from_contains" class="mt-1 w-full" placeholder="zenzele@sasol.com" />
                    </div>
                    <div>
                        <InputLabel value="From Regex (optional)" />
                        <TextInput v-model="ruleForm.from_regex" class="mt-1 w-full" placeholder="/@sasol\.com$/i" />
                    </div>
                </div>

                <!-- Output -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <InputLabel value="Telegram Channel" />
                        <SelectInput
                            v-model="ruleForm.telegram_config_id"
                            :options="[{value: null, label: '— None —'}, ...telegramConfigs.map(c => ({value: c.id, label: c.name}))]"
                            class="mt-1 w-full"
                        />
                    </div>
                    <div>
                        <InputLabel value="Message Header (bold, optional)" />
                        <TextInput v-model="ruleForm.header_text" class="mt-1 w-full" placeholder="Hard Barrier and Resource Allocation" />
                    </div>
                </div>

                <div>
                    <InputLabel value="Message Template" />
                    <p class="text-xs text-muted mb-1">Built-in: {{ builtInFields.join('  ') }}</p>
                    <textarea
                        v-model="ruleForm.message_template"
                        rows="6"
                        class="mt-1 w-full rounded-md font-mono text-sm bg-dark-card border border-(--border-primary) text-light px-3 py-2 focus:outline-hidden focus:ring-2 focus:ring-blue-500"
                        placeholder="*{subject}*&#10;*Ticket:* {ticket_logged}&#10;*Summary:* {summary}"
                    ></textarea>
                    <span v-if="ruleErrors.message_template" class="text-xs text-red-400">{{ ruleErrors.message_template[0] }}</span>
                </div>

                <!-- Template preview -->
                <div v-if="ruleForm.message_template" class="bg-dark-card rounded-lg p-3 border border-(--border-primary)">
                    <p class="text-xs text-muted mb-1">Preview (placeholders replaced with samples)</p>
                    <pre class="text-xs text-light whitespace-pre-wrap font-mono">{{ templatePreview }}</pre>
                </div>

                <div class="flex items-center gap-6 flex-wrap">
                    <div class="flex items-center gap-2">
                        <ToggleSwitch label="Stop after this rule matches" :is-active="ruleForm.stop_processing" @toggle="ruleForm.stop_processing = !ruleForm.stop_processing" />
                        <span class="text-sm text-light">Stop after this rule matches</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <ToggleSwitch label="Rule active" :is-active="ruleForm.is_active" @toggle="ruleForm.is_active = !ruleForm.is_active" />
                        <span class="text-sm text-light">Active</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <ToggleSwitch label="Disable link preview" :is-active="ruleForm.disable_link_preview" @toggle="ruleForm.disable_link_preview = !ruleForm.disable_link_preview" />
                        <span class="text-sm text-light">Disable link preview</span>
                    </div>
                </div>

                <!-- Field extractions -->
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <h4 class="text-sm font-semibold text-light">Field Extractions</h4>
                    </div>
                    <div v-if="ruleForm.field_extractions.length === 0" class="text-sm text-muted text-center py-4 border border-(--border-primary) rounded-lg">
                        No fields defined. Built-in fields ({subject}, {from_email}, etc.) are always available without extractions.
                    </div>
                    <div v-else class="space-y-3">
                        <div
                            v-for="(fe, idx) in ruleForm.field_extractions"
                            :key="idx"
                            ref="extractionRefs"
                            class="border border-(--border-primary) rounded-lg p-4 space-y-3"
                        >
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-medium text-muted uppercase tracking-wider">Field {{ idx + 1 }}</span>
                                <button type="button" class="text-muted hover:text-red-400" aria-label="Remove field extraction" @click="removeExtraction(idx)">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <InputLabel value="Field Name" />
                                    <TextInput v-model="fe.field_name" class="mt-1 w-full font-mono" placeholder="ticket_logged" />
                                </div>
                                <div>
                                    <InputLabel value="Source" />
                                    <SelectInput v-model="fe.source" :options="sourceOptions" class="mt-1 w-full" />
                                </div>
                                <div>
                                    <InputLabel value="Extraction Type" />
                                    <SelectInput v-model="fe.extraction_type" :options="extractionTypeOptions" class="mt-1 w-full" />
                                </div>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div class="sm:col-span-2">
                                    <InputLabel :value="fe.extraction_type === 'xpath' ? 'XPath Expression' : fe.extraction_type === 'css_selector' ? 'CSS Selector' : fe.extraction_type === 'regex' ? 'Regex Pattern' : 'Pattern (optional)'" />
                                    <TextInput v-model="fe.pattern" class="mt-1 w-full font-mono text-sm" :placeholder="fe.extraction_type === 'xpath' ? '//td[contains(.,\'Summary\')]/following-sibling::td[1]' : fe.extraction_type === 'regex' ? '/Summary:\\s*(.+)/i' : ''" />
                                </div>
                                <div v-if="fe.extraction_type === 'css_selector'">
                                    <InputLabel value="Attribute (blank = inner text)" />
                                    <TextInput v-model="fe.attribute" class="mt-1 w-full font-mono text-sm" placeholder="href" />
                                </div>
                                <div v-else>
                                    <InputLabel value="Max Length (optional)" />
                                    <TextInput v-model="fe.max_length" type="number" class="mt-1 w-full" placeholder="4000" />
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <InputLabel value="Fallback (if empty)" />
                                    <TextInput v-model="fe.fallback" class="mt-1 w-full" placeholder="N/A" />
                                </div>
                                <div>
                                    <InputLabel value="Priority (lower = tried first)" />
                                    <TextInput v-model="fe.priority" type="number" class="mt-1 w-full" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between gap-3 px-6 py-4 shrink-0">
                <SecondaryButton @click="addExtraction" type="button">+ Add Field</SecondaryButton>
                <div class="flex items-center gap-3">
                    <SecondaryButton type="button" @click="closeRuleModal">Cancel</SecondaryButton>
                    <PrimaryButton type="button" :disabled="ruleSaving" @click="saveRule">
                        {{ ruleSaving ? 'Saving…' : 'Save Rule' }}
                    </PrimaryButton>
                </div>
            </div>
            </div>
        </Modal>

        <!-- Delete rule confirmation -->
        <ConfirmationModal
            :show="showRuleDelete"
            title="Delete Routing Rule"
            :message="`Delete rule &quot;${ruleToDelete?.name}&quot; and all its field extractions?`"
            confirm-text="Delete Rule"
            cancel-text="Cancel"
            type="danger"
            @confirm="confirmDeleteRule"
            @cancel="closeDeleteRule"
            @close="closeDeleteRule"
        />
    </AuthenticatedLayout>
</template>

