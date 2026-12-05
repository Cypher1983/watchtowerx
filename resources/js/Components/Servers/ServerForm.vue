<script setup>
import { ref } from 'vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormTabs from '@/Components/Form/FormTabs.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import SelectInput from '@/Components/SelectInput.vue';

const props = defineProps({
    form: { type: Object, required: true },
    isps: { type: Array, default: () => [] },
    submitLabel: { type: String, default: 'Save Server' },
    cancelHref: { type: String, required: true },
});

const emit = defineEmits(['submit']);

useUnsavedChangesGuard(props.form);

const envTypes = [
    { value: 'Production', label: 'Production' },
    { value: 'Staging', label: 'Staging' },
    { value: 'Development', label: 'Development' },
];

// Errors on individual addresses come back as ip_addresses.0, .1, ...
const ipErrors = () => Object.entries(props.form.errors)
    .filter(([key]) => key.startsWith('ip_addresses'))
    .map(([, message]) => message)
    .join(' ');

const sections = [
    {
        key: 'specs',
        title: 'Specs',
        fields: [
            { key: 'cpu_cores', label: 'CPU cores', type: 'number' },
            { key: 'ram_gb', label: 'RAM (GB)', type: 'number' },
            { key: 'disk_gb', label: 'Disk (GB)', type: 'number' },
            { key: 'os', label: 'Operating system', placeholder: 'Ubuntu' },
            { key: 'os_version', label: 'OS version', placeholder: '24.04' },
        ],
    },
    {
        key: 'stack',
        title: 'Tech stack',
        fields: [
            { key: 'web_server', label: 'Web server', placeholder: 'nginx 1.24' },
            { key: 'php_version', label: 'PHP', placeholder: '8.4' },
            { key: 'database', label: 'Database', placeholder: 'MySQL 8.0' },
        ],
        // Shown under the grid as a textarea, not a grid field.
        extraFields: ['tech_notes'],
    },
    {
        key: 'lifecycle',
        title: 'Ownership & lifecycle',
        fields: [
            { key: 'owner', label: 'Owner' },
            { key: 'owner_contact', label: 'Owner contact', placeholder: 'email or phone' },
            { key: 'purchased_at', label: 'Purchased', type: 'date' },
            { key: 'renewal_at', label: 'Renewal', type: 'date' },
            { key: 'end_of_life_at', label: 'End of life', type: 'date' },
        ],
    },
];

// Each tab lists its fields, so a tab can flag errors on fields it hides.
// IP addresses are edited as ip_text but validated as ip_addresses(.N).
const tabs = [
    { key: 'identity', label: 'Identity & access', fields: ['name', 'hostname', 'ip_text', 'ip_addresses', 'env_type', 'notes', 'is_active'] },
    { key: 'hosting', label: 'Hosting', fields: ['isp_id', 'location', 'plan_reference', 'monthly_cost'] },
    ...sections.map((section) => ({
        key: section.key,
        label: section.title,
        fields: [...section.fields.map((field) => field.key), ...(section.extraFields ?? [])],
    })),
];

const activeTab = ref('identity');
</script>

<template>
    <form @submit.prevent="emit('submit')" class="space-y-6">
        <FormTabs v-model="activeTab" :tabs="tabs" :errors="form.errors" label="Server settings" sync-hash>
        <template #identity>
        <FormSection title="Identity & access">
            <div class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="name" value="Name" />
                    <TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" required autofocus />
                    <InputError class="mt-2" :message="form.errors.name" />
                </div>
                <div>
                    <InputLabel for="hostname" value="Hostname" />
                    <TextInput id="hostname" v-model="form.hostname" type="text" class="mt-1 block w-full" placeholder="web-01.example.com" />
                    <InputError class="mt-2" :message="form.errors.hostname" />
                </div>
                <div>
                    <InputLabel for="ip_text" value="IP addresses" />
                    <TextInput id="ip_text" v-model="form.ip_text" type="text" class="mt-1 block w-full" placeholder="203.0.113.10, 2001:db8::10" />
                    <p class="mt-1 text-xs text-muted">Comma separated. Sites without an assigned server are grouped by the address they resolve to.</p>
                    <InputError class="mt-2" :message="ipErrors()" />
                </div>
                <div>
                    <InputLabel for="env_type" value="Environment" />
                    <SelectInput id="env_type" v-model="form.env_type" :options="envTypes" placeholder="Select..." class="mt-1 block w-full" />
                    <InputError class="mt-2" :message="form.errors.env_type" />
                </div>
            </div>
            <div>
                <InputLabel for="notes" value="Notes" />
                <Textarea id="notes" v-model="form.notes" class="mt-1 block w-full" rows="3" />
                <InputError class="mt-2" :message="form.errors.notes" />
            </div>
            <label class="flex items-center gap-2">
                <Checkbox v-model:checked="form.is_active" />
                <span class="text-sm text-light">Active</span>
            </label>
            </div>
        </FormSection>
        </template>

        <template #hosting>
        <FormSection title="Hosting">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <InputLabel for="isp_id" value="Hosting provider" />
                    <SelectInput
                        id="isp_id"
                        v-model="form.isp_id"
                        :options="isps.map(isp => ({ value: isp.id, label: isp.name }))"
                        placeholder="Select a provider..."
                        class="mt-1 block w-full"
                    />
                    <InputError class="mt-2" :message="form.errors.isp_id" />
                </div>
                <div>
                    <InputLabel for="location" value="Data centre / location" />
                    <TextInput id="location" v-model="form.location" type="text" class="mt-1 block w-full" />
                    <InputError class="mt-2" :message="form.errors.location" />
                </div>
                <div>
                    <InputLabel for="plan_reference" value="Plan / contract reference" />
                    <TextInput id="plan_reference" v-model="form.plan_reference" type="text" class="mt-1 block w-full" />
                    <InputError class="mt-2" :message="form.errors.plan_reference" />
                </div>
                <div>
                    <InputLabel for="monthly_cost" value="Monthly cost" />
                    <TextInput id="monthly_cost" v-model="form.monthly_cost" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                    <InputError class="mt-2" :message="form.errors.monthly_cost" />
                </div>
            </div>
        </FormSection>
        </template>

        <!-- Specs, tech stack, lifecycle -->
        <template v-for="section in sections" :key="section.key" #[section.key]>
        <FormSection :title="section.title">
            <div class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div v-for="field in section.fields" :key="field.key">
                    <InputLabel :for="field.key" :value="field.label" />
                    <TextInput
                        :id="field.key"
                        v-model="form[field.key]"
                        :type="field.type ?? 'text'"
                        :placeholder="field.placeholder ?? ''"
                        class="mt-1 block w-full"
                    />
                    <InputError class="mt-2" :message="form.errors[field.key]" />
                </div>
            </div>
            <div v-if="section.title === 'Tech stack'">
                <InputLabel for="tech_notes" value="Other software" />
                <Textarea id="tech_notes" v-model="form.tech_notes" class="mt-1 block w-full" rows="3" />
                <p class="mt-1 text-xs text-muted">Redis, Supervisor, Node, ... BeaconX agents report their PHP/Laravel/database versions on the server page.</p>
                <InputError class="mt-2" :message="form.errors.tech_notes" />
            </div>
            </div>
        </FormSection>
        </template>
        </FormTabs>

        <FormActionsBar
            :save-label="submitLabel"
            :cancel-href="cancelHref"
            :dirty="form.isDirty"
            :processing="form.processing"
        />
    </form>
</template>
