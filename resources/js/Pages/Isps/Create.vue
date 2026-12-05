<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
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

const props = defineProps({
    countries: {
        type: Array,
        default: () => []
    }
});

const form = useForm({
    name: '',
    code: '',
    country_id: '',
    website: '',
    info_email: '',
    info_phone: '',
    sales_email: '',
    sales_phone: '',
    support_email: '',
    support_phone: '',
    cc_emails: '',
    notes: '',
    is_active: true,
});

useUnsavedChangesGuard(form);

// The server reports a bad address as cc_emails.N; show whichever CC error came back.
const ccEmailsError = computed(() => form.errors.cc_emails
    ?? Object.entries(form.errors).find(([key]) => key.startsWith('cc_emails.'))?.[1]);

// Each tab lists its fields, so a tab can flag errors on fields it hides
// (cc_emails also covers the cc_emails.N errors for single addresses).
const tabs = [
    { key: 'isp', label: 'The ISP', fields: ['name', 'code', 'country_id', 'website', 'is_active'] },
    {
        key: 'contacts',
        label: 'Department contacts',
        fields: ['info_email', 'info_phone', 'sales_email', 'sales_phone', 'support_email', 'support_phone', 'cc_emails'],
    },
    { key: 'notes', label: 'Notes', fields: ['notes'] },
];

const activeTab = ref('isp');

const submit = () => {
    form.post(route('isps.store'), {
        onSuccess: () => {
            // Form will redirect on success
        },
    });
};
</script>

<template>
    <Head title="Add ISP" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Add Internet Service Provider</h1>
                    <p class="text-sm text-muted mt-1">Add a new ISP to the system</p>
                </div>
                <Link :href="route('isps.index')">
                    <SecondaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        Back to ISPs
                    </SecondaryButton>
                </Link>
            </div>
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
                                <select
                                    id="country_id"
                                    v-model="form.country_id"
                                    class="mt-1 block w-full rounded-md border-gray-600 bg-gray-700 text-white placeholder-gray-400 shadow-xs focus:border-primary focus:ring-primary focus:ring-1"
                                >
                                    <option value="">Select a country...</option>
                                    <option
                                        v-for="country in countries"
                                        :key="country.id"
                                        :value="country.id"
                                    >
                                        {{ country.name }} ({{ country.code }})
                                    </option>
                                </select>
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
                                    <p class="text-xs text-muted">Enable this ISP in the system immediately</p>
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
                                save-label="Create ISP"
                                saving-label="Creating…"
                                :cancel-href="route('isps.index')"
                                :dirty="form.isDirty"
                                :processing="form.processing"
                            />
                        </form>
                    </div>

                    <!-- Info Section -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <h3 class="text-lg font-medium text-light mb-4">ISP Information</h3>
                        <div class="space-y-4 text-sm text-muted">
                            <div>
                                <h4 class="font-medium text-light mb-2">What is an ISP?</h4>
                                <p>An Internet Service Provider (ISP) is a company that provides internet access to customers. This system allows you to maintain a database of ISPs for reference and monitoring purposes.</p>
                            </div>

                            <div>
                                <h4 class="font-medium text-light mb-2">Required Fields</h4>
                                <ul class="list-disc list-inside space-y-1">
                                    <li><strong>Name:</strong> The full name of the ISP</li>
                                    <li><strong>Code:</strong> A unique short code (e.g., VOD, MTN)</li>
                                </ul>
                            </div>

                            <div>
                                <h4 class="font-medium text-light mb-2">Optional Fields</h4>
                                <ul class="list-disc list-inside space-y-1">
                                    <li><strong>Country:</strong> Where the ISP operates</li>
                                    <li><strong>Website:</strong> Official website URL</li>
                                    <li><strong>Contact Info:</strong> Email and phone for support</li>
                                    <li><strong>Notes:</strong> Additional information</li>
                                </ul>
                            </div>

                            <div>
                                <h4 class="font-medium text-light mb-2">Tips</h4>
                                <ul class="list-disc list-inside space-y-1">
                                    <li>Use consistent naming conventions</li>
                                    <li>Keep codes short but descriptive</li>
                                    <li>Include contact information when available</li>
                                    <li>Use the notes field for important details</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.bg-dark-card {
    background: #0b1220;
}
</style>