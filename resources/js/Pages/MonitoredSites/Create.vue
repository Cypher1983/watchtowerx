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
    isps: Array,
});

const form = useForm({
    name: '',
    url: '',
    type: '',
    notes: '',
    is_active: true,
    isp_id: '',
});

const submit = () => {
    form.post(route('monitored-sites.store'), {
        onSuccess: () => {
            // Form will redirect on success
        },
    });
};

const types = [
    { value: 'Production', label: 'Production' },
    { value: 'Staging', label: 'Staging' },
    { value: 'Development', label: 'Development' },
];
</script>

<template>
    <Head title="Add Monitored Site" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Add Monitored Site</h2>
                    <p class="text-sm text-muted mt-1">Add a new website or service to monitor</p>
                </div>
                <Link :href="route('monitored-sites.index')">
                    <SecondaryButton>
                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        Back to Sites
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
                        <!-- Site Name -->
                        <div>
                            <InputLabel for="name" value="Site Name" />
                            <TextInput
                                id="name"
                                v-model="form.name"
                                type="text"
                                class="mt-1 block w-full"
                                required
                                autofocus
                                placeholder="e.g., My Company Website"
                            />
                            <InputError class="mt-2" :message="form.errors.name" />
                            <p class="mt-1 text-xs text-muted">A descriptive name for this monitored site</p>
                        </div>

                        <!-- URL -->
                        <div>
                            <InputLabel for="url" value="URL" />
                            <TextInput
                                id="url"
                                v-model="form.url"
                                type="url"
                                class="mt-1 block w-full"
                                required
                                placeholder="https://example.com"
                            />
                            <InputError class="mt-2" :message="form.errors.url" />
                            <p class="mt-1 text-xs text-muted">The full URL to monitor (must start with http:// or https://)</p>
                        </div>

                        <!-- ISP -->
                        <div>
                            <InputLabel for="isp_id" value="ISP" />
                            <select
                                id="isp_id"
                                v-model="form.isp_id"
                                class="mt-1 block w-full rounded-md border-gray-600 bg-gray-700 text-white placeholder-gray-400 shadow-sm focus:border-primary focus:ring-primary focus:ring-1"
                                required
                            >
                                <option value="">Select an ISP...</option>
                                <option v-for="isp in isps" :key="isp.id" :value="isp.id">
                                    {{ isp.name }} ({{ isp.code }})
                                </option>
                            </select>
                            <InputError class="mt-2" :message="form.errors.isp_id" />
                            <p class="mt-1 text-xs text-muted">The ISP that hosts this monitored site</p>
                        </div>

                        <!-- Type -->
                        <div>
                            <InputLabel for="type" value="Type" />
                            <select
                                id="type"
                                v-model="form.type"
                                class="mt-1 block w-full rounded-md border-gray-600 bg-gray-700 text-white placeholder-gray-400 shadow-sm focus:border-primary focus:ring-primary focus:ring-1"
                            >
                                <option v-for="type in types" :key="type.value" :value="type.value">
                                    {{ type.label }}
                                </option>
                            </select>
                            <InputError class="mt-2" :message="form.errors.type" />
                            <p class="mt-1 text-xs text-muted">Select the type of service being monitored</p>
                        </div>

                        <!-- Notes -->
                        <div>
                            <InputLabel for="notes" value="Notes (Optional)" />
                            <Textarea
                                id="notes"
                                v-model="form.notes"
                                class="mt-1 block w-full"
                                rows="3"
                                placeholder="Additional notes about this site..."
                            />
                            <InputError class="mt-2" :message="form.errors.notes" />
                            <p class="mt-1 text-xs text-muted">Optional notes or description for this monitored site</p>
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
                                <p class="text-xs text-muted">Enable monitoring for this site immediately</p>
                            </div>
                        </div>

                        <!-- Submit Buttons -->
                        <div class="flex items-center justify-end space-x-4 pt-6 border-t border-white/10">
                            <Link :href="route('monitored-sites.index')">
                                <SecondaryButton type="button">Cancel</SecondaryButton>
                            </Link>
                            <PrimaryButton :disabled="form.processing">
                                <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                {{ form.processing ? 'Creating...' : 'Create Site' }}
                            </PrimaryButton>
                        </div>
                        </form>
                    </div>

                    <!-- Help Section -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <h3 class="text-lg font-medium text-light mb-4">Monitoring Information</h3>
                        <div class="space-y-4 text-sm text-muted">
                            <div>
                                <!-- <h4 class="font-medium text-light mb-2">Website Monitoring</h4> -->
                                <p>Website monitoring checks if your site is accessible and responding correctly. We'll perform regular HTTP/HTTPS checks to ensure uptime.</p>
                            </div>
                            <!-- <div>
                                <h4 class="font-medium text-light mb-2">Email Service Monitoring</h4>
                                <p>Email service monitoring checks if your email endpoints are responding correctly for email delivery monitoring.</p>
                            </div> -->
                            <div>
                                <h4 class="font-medium text-light mb-2">URL Requirements</h4>
                                <ul class="list-disc list-inside space-y-1">
                                    <li>Must include the protocol (http:// or https://)</li>
                                    <li>Should be publicly accessible for monitoring</li>
                                    <li>Can include specific paths (e.g., https://example.com/api/health)</li>
                                    <li>Port numbers are supported (e.g., https://example.com:8080)</li>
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