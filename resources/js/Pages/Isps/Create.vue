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
    countries: {
        type: Array,
        default: () => []
    }
});

const form = useForm({
    name: '',
    code: '',
    country_id: '',
    country_name: '',
    website: '',
    contact_email: '',
    contact_phone: '',
    notes: '',
    is_active: true,
});

const submit = () => {
    form.post(route('isps.store'), {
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
    <Head title="Add ISP" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Add Internet Service Provider</h2>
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

                            <!-- Manual Country Name (fallback) -->
                            <div v-if="!form.country_id">
                                <InputLabel for="country_name" value="Country Name (Manual)" />
                                <TextInput
                                    id="country_name"
                                    v-model="form.country_name"
                                    type="text"
                                    class="mt-1 block w-full"
                                    placeholder="e.g., South Africa"
                                />
                                <InputError class="mt-2" :message="form.errors.country_name" />
                                <p class="mt-1 text-xs text-muted">Enter country name manually if not in the list above</p>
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

                            <!-- Contact Email -->
                            <div>
                                <InputLabel for="contact_email" value="Contact Email (Optional)" />
                                <TextInput
                                    id="contact_email"
                                    v-model="form.contact_email"
                                    type="email"
                                    class="mt-1 block w-full"
                                    placeholder="support@example.com"
                                />
                                <InputError class="mt-2" :message="form.errors.contact_email" />
                                <p class="mt-1 text-xs text-muted">Primary contact email for support or inquiries</p>
                            </div>

                            <!-- Contact Phone -->
                            <div>
                                <InputLabel for="contact_phone" value="Contact Phone (Optional)" />
                                <TextInput
                                    id="contact_phone"
                                    v-model="form.contact_phone"
                                    type="tel"
                                    class="mt-1 block w-full"
                                    placeholder="+27 21 123 4567"
                                />
                                <InputError class="mt-2" :message="form.errors.contact_phone" />
                                <p class="mt-1 text-xs text-muted">Primary contact phone number</p>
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
                                    <p class="text-xs text-muted">Enable this ISP in the system immediately</p>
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
                                    Create ISP
                                </PrimaryButton>
                            </div>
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