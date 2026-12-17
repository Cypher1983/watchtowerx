<script setup>
import PageHeader from '@/Components/PageHeader.vue';
import { computed, ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormTabs from '@/Components/Form/FormTabs.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';
import SelectInput from '@/Components/SelectInput.vue';
import { useDateTime } from '@/composables/useDateTime.js';

const { formatDateTime } = useDateTime();

const props = defineProps({
    isp: {
        type: Object,
        required: true
    },
    countries: {
        type: Array,
        default: () => []
    },
    // Our alert contacts that can be copied on this ISP's outage emails.
    alertContacts: {
        type: Array,
        default: () => []
    }
});

const form = useForm({
    name: props.isp.name,
    code: props.isp.code,
    country_id: props.isp.country_id || '',
    website: props.isp.website || '',
    info_email: props.isp.info_email || '',
    info_phone: props.isp.info_phone || '',
    sales_email: props.isp.sales_email || '',
    sales_phone: props.isp.sales_phone || '',
    support_email: props.isp.support_email || '',
    support_phone: props.isp.support_phone || '',
    cc_emails: (props.isp.cc_emails || []).join(', '),
    outage_cc_contact_ids: [...(props.isp.outage_cc_contact_ids || [])],
    outage_email_policy: props.isp.outage_email_policy || 'manual',
    outage_email_after_minutes: props.isp.outage_email_after_minutes ?? '',
    notes: props.isp.notes || '',
    is_active: props.isp.is_active,
});

useUnsavedChangesGuard(form);

// The server reports a bad address as cc_emails.N; show whichever CC error came back.
const ccEmailsError = computed(() => form.errors.cc_emails
    ?? Object.entries(form.errors).find(([key]) => key.startsWith('cc_emails.'))?.[1]);
const ourContactsError = computed(() => form.errors.outage_cc_contact_ids
    ?? Object.entries(form.errors).find(([key]) => key.startsWith('outage_cc_contact_ids.'))?.[1]);

// Each tab lists its fields, so a tab can flag errors on fields it hides
// (cc_emails also covers the cc_emails.N errors for single addresses).
const tabs = [
    { key: 'isp', label: 'The ISP', fields: ['name', 'code', 'country_id', 'website', 'is_active'] },
    {
        key: 'contacts',
        label: 'Department contacts',
        fields: ['info_email', 'info_phone', 'sales_email', 'sales_phone', 'support_email', 'support_phone', 'cc_emails', 'outage_cc_contact_ids', 'outage_email_policy', 'outage_email_after_minutes'],
    },
    { key: 'notes', label: 'Notes', fields: ['notes'] },
];

const activeTab = ref('isp');

const submit = () => {
    form.put(route('isps.update', props.isp.id), {
        onSuccess: () => {
            // Form will redirect on success
        },
    });
};
</script>

<template>
    <Head :title="`Edit ${isp.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Edit Internet Service Provider" subtitle="Update ISP information">
                <template #actions>
                    <SecondaryButton :href="route('isps.show', isp.id)">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                        </svg>
                        View Details
                    </SecondaryButton>
                    <SecondaryButton :href="route('isps.index')">
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        Back to ISPs
                    </SecondaryButton>
                </template>
            </PageHeader>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Form Section -->
                    <div class="min-w-0">
                        <form @submit.prevent="submit" class="space-y-6">
                            <FormTabs v-model="activeTab" :tabs="tabs" :errors="form.errors" label="ISP settings" sync-hash>
                            <template #isp>
                            <FormSection title="The ISP">
                            <div class="space-y-6">
                            <!-- ISP Name -->
                            <div>
                                <InputLabel for="name" value="ISP Name" />
                                <TextInput
                                    id="name"
                                    v-model="form.name"
                                    type="text"
                                    class="mt-1 block w-full"
                                    required
                                    autofocus
                                    placeholder="e.g., Vodacom, MTN, Telkom"
                                />
                                <InputError class="mt-2" :message="form.errors.name" />
                                <p class="mt-1 text-xs text-muted">The full name of the Internet Service Provider</p>
                            </div>

                            <!-- ISP Code -->
                            <div>
                                <InputLabel for="code" value="ISP Code" />
                                <TextInput
                                    id="code"
                                    v-model="form.code"
                                    type="text"
                                    class="mt-1 block w-full"
                                    required
                                    placeholder="e.g., VOD, MTN, TEL"
                                    @input="form.code = form.code.toUpperCase()"
                                />
                                <InputError class="mt-2" :message="form.errors.code" />
                                <p class="mt-1 text-xs text-muted">A short unique code/abbreviation (will be converted to uppercase)</p>
                            </div>

                            <!-- Country Selection -->
                            <div>
                                <InputLabel for="country_id" value="Country" />
                                <SelectInput
                                    id="country_id"
                                    v-model="form.country_id"
                                    :options="countries.map(country => ({ value: country.id, label: `${country.name} (${country.code})` }))"
                                    placeholder="Select a country..."
                                    class="mt-1 block w-full"
                                />
                                <InputError class="mt-2" :message="form.errors.country_id" />
                                <p class="mt-1 text-xs text-muted">Select the country where this ISP operates</p>
                            </div>

                            <!-- Website -->
                            <div>
                                <InputLabel for="website" value="Website (Optional)" />
                                <TextInput
                                    id="website"
                                    v-model="form.website"
                                    type="url"
                                    class="mt-1 block w-full"
                                    placeholder="https://www.example.com"
                                />
                                <InputError class="mt-2" :message="form.errors.website" />
                                <p class="mt-1 text-xs text-muted">The official website URL of the ISP</p>
                            </div>

                            <!-- Active Status -->
                            <div class="flex items-center">
                                <Checkbox
                                    id="is_active"
                                    v-model:checked="form.is_active"
                                    class="mr-3"
                                />
                                <div>
                                    <InputLabel for="is_active" value="Active" class="mb-0!" />
                                    <p class="text-xs text-muted">Enable this ISP in the system</p>
                                </div>
                            </div>
                            </div>
                            </FormSection>
                            </template>

                            <template #contacts>
                            <FormSection title="Department contacts" description="All optional. Shown on the ISP page and on outage alerts.">
                            <div>

                                <!-- Info Email & Phone -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <InputLabel for="info_email" value="Info Email (Optional)" />
                                        <TextInput
                                            id="info_email"
                                            v-model="form.info_email"
                                            type="email"
                                            class="mt-1 block w-full"
                                            placeholder="info@example.com"
                                        />
                                        <InputError class="mt-2" :message="form.errors.info_email" />
                                    </div>
                                    <div>
                                        <InputLabel for="info_phone" value="Info Phone (Optional)" />
                                        <TextInput
                                            id="info_phone"
                                            v-model="form.info_phone"
                                            type="tel"
                                            class="mt-1 block w-full"
                                            placeholder="+27 21 123 4567"
                                        />
                                        <InputError class="mt-2" :message="form.errors.info_phone" />
                                    </div>
                                </div>

                                <!-- Sales Email & Phone -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <InputLabel for="sales_email" value="Sales Email (Optional)" />
                                        <TextInput
                                            id="sales_email"
                                            v-model="form.sales_email"
                                            type="email"
                                            class="mt-1 block w-full"
                                            placeholder="sales@example.com"
                                        />
                                        <InputError class="mt-2" :message="form.errors.sales_email" />
                                    </div>
                                    <div>
                                        <InputLabel for="sales_phone" value="Sales Phone (Optional)" />
                                        <TextInput
                                            id="sales_phone"
                                            v-model="form.sales_phone"
                                            type="tel"
                                            class="mt-1 block w-full"
                                            placeholder="+27 21 123 4567"
                                        />
                                        <InputError class="mt-2" :message="form.errors.sales_phone" />
                                    </div>
                                </div>

                                <!-- Support Email & Phone -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div>
                                        <InputLabel for="support_email" value="Support Email (Optional)" />
                                        <TextInput
                                            id="support_email"
                                            v-model="form.support_email"
                                            type="email"
                                            class="mt-1 block w-full"
                                            placeholder="support@example.com"
                                        />
                                        <InputError class="mt-2" :message="form.errors.support_email" />
                                    </div>
                                    <div>
                                        <InputLabel for="support_phone" value="Support Phone (Optional)" />
                                        <TextInput
                                            id="support_phone"
                                            v-model="form.support_phone"
                                            type="tel"
                                            class="mt-1 block w-full"
                                            placeholder="+27 21 123 4567"
                                        />
                                        <InputError class="mt-2" :message="form.errors.support_phone" />
                                    </div>
                                </div>

                                <!-- Outage email CC -->
                                <div>
                                    <InputLabel for="cc_emails" value="CC on Outage Emails (Optional)" />
                                    <TextInput
                                        id="cc_emails"
                                        v-model="form.cc_emails"
                                        type="text"
                                        class="mt-1 block w-full"
                                        placeholder="accounts@example.com, noc@example.com"
                                    />
                                    <InputError class="mt-2" :message="ccEmailsError" />
                                    <p class="mt-1 text-xs text-muted">Copied when emailing this ISP about a site outage. Separate addresses with commas.</p>
                                </div>

                                <!-- Our contacts copied on outage emails -->
                                <fieldset>
                                    <legend class="block text-sm font-medium text-light">Our contacts to copy (Optional)</legend>
                                    <p class="mt-1 text-xs text-muted">
                                        Alert contacts copied on this ISP's outage emails, alongside the ISP's own CCs and each site's.
                                    </p>
                                    <p v-if="!alertContacts.length" class="mt-2 text-sm text-muted">No active alert contacts yet. Add them under Alert contacts.</p>
                                    <ul v-else class="mt-2 space-y-2">
                                        <li v-for="contact in alertContacts" :key="contact.id">
                                            <label class="flex items-center gap-2 text-sm text-light">
                                                <Checkbox v-model:checked="form.outage_cc_contact_ids" :value="contact.id" />
                                                <span>{{ contact.name }}</span>
                                                <span class="text-muted">{{ contact.email }}</span>
                                                <span v-if="!contact.is_active" class="text-muted">(inactive, not copied)</span>
                                            </label>
                                        </li>
                                    </ul>
                                    <InputError class="mt-2" :message="ourContactsError" />
                                </fieldset>

                                <!-- When outage emails go out by themselves -->
                                <fieldset>
                                    <legend class="block text-sm font-medium text-light">Outage emails</legend>
                                    <div class="mt-2 space-y-2">
                                        <label class="flex items-center gap-2 text-sm text-light">
                                            <input v-model="form.outage_email_policy" type="radio" value="manual" name="outage_email_policy" />
                                            <span>Only when someone sends one</span>
                                        </label>
                                        <label class="flex items-center gap-2 text-sm text-light">
                                            <input v-model="form.outage_email_policy" type="radio" value="ask" name="outage_email_policy" />
                                            <span>Ask in the Telegram alert, with a button that sends it</span>
                                        </label>
                                        <label class="flex items-center gap-2 text-sm text-light">
                                            <input v-model="form.outage_email_policy" type="radio" value="auto" name="outage_email_policy" />
                                            <span>Automatically, when it looks like this ISP's fault</span>
                                        </label>
                                    </div>
                                    <InputError class="mt-2" :message="form.errors.outage_email_policy" />
                                    <div v-if="form.outage_email_policy === 'auto'" class="mt-3">
                                        <InputLabel for="outage_email_after_minutes" value="After the outage has lasted (minutes)" />
                                        <TextInput
                                            id="outage_email_after_minutes"
                                            v-model="form.outage_email_after_minutes"
                                            type="number"
                                            min="1"
                                            max="1440"
                                            class="mt-1 block w-32"
                                            placeholder="15"
                                        />
                                        <InputError class="mt-2" :message="form.errors.outage_email_after_minutes" />
                                    </div>
                                    <p class="mt-1 text-xs text-muted">
                                        Automatic emails go out only while ISP outage emails are on in Settings, for environments allowed
                                        under Alerts by environment, outside maintenance, and when the site and its BeaconX agent have both gone quiet.
                                        Each site is emailed once per outage.
                                    </p>
                                </fieldset>
                            </div>
                            </FormSection>
                            </template>

                            <template #notes>
                            <FormSection title="Notes">
                            <div>
                                <InputLabel for="notes" value="Notes (Optional)" />
                                <Textarea
                                    id="notes"
                                    v-model="form.notes"
                                    class="mt-1 block w-full"
                                    rows="3"
                                    placeholder="Additional notes about this ISP..."
                                />
                                <InputError class="mt-2" :message="form.errors.notes" />
                                <p class="mt-1 text-xs text-muted">Any additional information or notes about this ISP</p>
                            </div>
                            </FormSection>
                            </template>
                            </FormTabs>

                            <FormActionsBar
                                save-label="Update ISP"
                                saving-label="Updating…"
                                :cancel-href="route('isps.show', isp.id)"
                                :dirty="form.isDirty"
                                :processing="form.processing"
                            />
                        </form>
                    </div>

                    <!-- Current Info Section -->
                    <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
                        <h3 class="text-lg font-medium text-light mb-4">Current ISP Information</h3>
                        <div class="space-y-4">
                            <div class="grid grid-cols-2 gap-4 text-sm">
                                <div>
                                    <span class="font-medium text-muted">Name:</span>
                                    <p class="text-light">{{ isp.name }}</p>
                                </div>
                                <div>
                                    <span class="font-medium text-muted">Code:</span>
                                    <p class="text-light">{{ isp.code }}</p>
                                </div>
                                <div>
                                    <span class="font-medium text-muted">Country:</span>
                                    <p class="text-light">{{ isp.country_display }}</p>
                                </div>
                                <div>
                                    <span class="font-medium text-muted">Status:</span>
                                    <span
                                        class="inline-flex px-2 py-1 text-xs font-medium rounded-full border"
                                        :class="isp.is_active ? 'bg-green-400/10 text-green-400 border-green-400/20' : 'bg-red-400/10 text-red-400 border-red-400/20'"
                                    >
                                        {{ isp.is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </div>
                            </div>

                            <div v-if="isp.website" class="border-t border-(--border-primary) pt-4">
                                <span class="font-medium text-muted">Website:</span>
                                <p class="text-light">
                                    <a :href="isp.website" target="_blank" rel="noopener noreferrer" class="text-primary hover:text-primary-light underline">
                                        {{ isp.website }}
                                    </a>
                                </p>
                            </div>

                            <div v-if="isp.notes" class="border-t border-(--border-primary) pt-4">
                                <span class="font-medium text-muted">Notes:</span>
                                <p class="text-light mt-1">{{ isp.notes }}</p>
                            </div>

                            <div class="border-t border-(--border-primary) pt-4 text-xs text-muted">
                                <p>Created: {{ formatDateTime(isp.created_at) }}</p>
                                <p>Last updated: {{ formatDateTime(isp.updated_at) }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

