<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';

const props = defineProps({
    isp: {
        type: Object,
        required: true
    },
    countries: {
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
    notes: props.isp.notes || '',
    is_active: props.isp.is_active,
});

const submit = () => {
    form.put(route('isps.update', props.isp.id), {
        onSuccess: () => {
            // Form will redirect on success
        },
    });
};

const updateCountryFields = () => {
    const selectedCountry = props.countries.find(country => country.id == form.country_id);
    if (selectedCountry) {
        form.country_name = selectedCountry.name;
    } else {
        form.country_name = '';
    }
};
</script>

<template>
    <Head :title="`Edit ${isp.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Edit Internet Service Provider</h2>
                    <p class="text-sm text-muted mt-1">Update ISP information</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('isps.show', isp.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                            </svg>
                            View Details
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('isps.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Back to ISPs
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                    <!-- Form Section -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <form @submit.prevent="submit" class="space-y-6">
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
                                    @change="updateCountryFields"
                                    class="mt-1 block w-full rounded-md border-gray-600 bg-gray-700 text-white placeholder-gray-400 shadow-sm focus:border-primary focus:ring-primary focus:ring-1"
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

                            <!-- Department Contact Information -->
                            <div class="border-t border-white/10 pt-6">
                                <h4 class="text-sm font-medium text-light mb-4">Department Contact Information</h4>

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
                            </div>

                            <!-- Notes -->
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

                            <!-- Active Status -->
                            <div class="flex items-center">
                                <Checkbox
                                    id="is_active"
                                    v-model:checked="form.is_active"
                                    class="mr-3"
                                />
                                <div>
                                    <InputLabel for="is_active" value="Active" class="!mb-0" />
                                    <p class="text-xs text-muted">Enable this ISP in the system</p>
                                </div>
                            </div>

                            <!-- Submit Buttons -->
                            <div class="flex items-center justify-end space-x-4 pt-4 border-t border-white/10">
                                <Link :href="route('isps.index')">
                                    <SecondaryButton type="button">
                                        Cancel
                                    </SecondaryButton>
                                </Link>
                                <PrimaryButton
                                    :disabled="form.processing"
                                    type="submit"
                                >
                                    <svg v-if="form.processing" class="animate-spin -ml-1 mr-3 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    Update ISP
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>

                    <!-- Current Info Section -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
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

                            <div v-if="isp.website" class="border-t border-white/10 pt-4">
                                <span class="font-medium text-muted">Website:</span>
                                <p class="text-light">
                                    <a :href="isp.website" target="_blank" rel="noopener noreferrer" class="text-primary hover:text-primary-light underline">
                                        {{ isp.website }}
                                    </a>
                                </p>
                            </div>

                            <div v-if="isp.contact_email || isp.contact_phone" class="border-t border-white/10 pt-4">
                                <span class="font-medium text-muted">Contact Information:</span>
                                <div class="mt-2 space-y-2">
                                    <div v-if="isp.contact_email" class="flex items-center text-light">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                        </svg>
                                        {{ isp.contact_email }}
                                    </div>
                                    <div v-if="isp.contact_phone" class="flex items-center text-light">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                                        </svg>
                                        {{ isp.contact_phone }}
                                    </div>
                                </div>
                            </div>

                            <div v-if="isp.notes" class="border-t border-white/10 pt-4">
                                <span class="font-medium text-muted">Notes:</span>
                                <p class="text-light mt-1">{{ isp.notes }}</p>
                            </div>

                            <div class="border-t border-white/10 pt-4 text-xs text-muted">
                                <p>Created: {{ new Date(isp.created_at).toLocaleString() }}</p>
                                <p>Last updated: {{ new Date(isp.updated_at).toLocaleString() }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.text-light {
    color: #e6eef6;
}

.text-muted {
    color: #9aa4b2;
}

.bg-dark-card {
    background: #0b1220;
}
</style>