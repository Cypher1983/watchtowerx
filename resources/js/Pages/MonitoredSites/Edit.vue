<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Textarea from '@/Components/Textarea.vue';
import Checkbox from '@/Components/Checkbox.vue';
import SelectInput from '@/Components/SelectInput.vue';

const props = defineProps({
    site: Object,
    isps: Array,
});

const page = usePage();
const newApiToken = ref(page.props.flash?.newApiToken ?? null);
const tokenCopied = ref(false);

const dismissToken = () => { newApiToken.value = null; };

const copyNewToken = async () => {
    await navigator.clipboard.writeText(newApiToken.value);
    tokenCopied.value = true;
    setTimeout(() => { tokenCopied.value = false; }, 2000);
};

const form = useForm({
    name: props.site.name,
    url: props.site.url,
    type: props.site.env_type,
    notes: props.site.notes || '',
    is_active: props.site.is_active,
    verify_ssl: props.site.verify_ssl ?? true,
    isp_id: props.site.isp_id || '',
});

const submit = () => {
    form.patch(route('monitored-sites.update', props.site.id), {
        onSuccess: () => {
            // Form will redirect on success
        },
    });
};

const regenerateToken = () => {
    router.post(route('monitored-sites.regenerate-api-token', props.site.id));
};

const copyToken = () => {
    navigator.clipboard.writeText(props.site.api_token);
};

const types = [
    { value: 'Production', label: 'Production' },
    { value: 'Staging', label: 'Staging' },
    { value: 'Development', label: 'Development' },
];
</script>

<template>
    <Head :title="`Edit ${site.name}`" />

    <!-- One-time API token modal — shown only immediately after regeneration -->
    <Teleport to="body">
        <div v-if="newApiToken" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60">
            <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl p-6 max-w-md w-full mx-4">
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">New API Token</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400 mb-4">
                    Copy this token now — it will not be shown again.
                </p>
                <div class="flex items-center gap-2 bg-gray-100 dark:bg-gray-700 rounded px-3 py-2 mb-4 break-all font-mono text-sm">
                    <span class="flex-1 select-all">{{ newApiToken }}</span>
                </div>
                <div class="flex gap-3">
                    <button
                        @click="copyNewToken"
                        class="flex-1 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded px-4 py-2 transition"
                    >
                        {{ tokenCopied ? 'Copied!' : 'Copy Token' }}
                    </button>
                    <button
                        @click="dismissToken"
                        class="flex-1 bg-gray-200 hover:bg-gray-300 dark:bg-gray-600 dark:hover:bg-gray-500 text-gray-800 dark:text-gray-100 text-sm font-medium rounded px-4 py-2 transition"
                    >
                        I've copied it
                    </button>
                </div>
            </div>
        </div>
    </Teleport>

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Edit Monitored Site</h2>
                    <p class="text-sm text-muted mt-1">Update settings for {{ site.name }}</p>
                </div>
                <div class="flex space-x-3">
                    <Link :href="route('monitored-sites.show', site.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                            </svg>
                            View Details
                        </SecondaryButton>
                    </Link>
                    <Link :href="route('monitored-sites.index')">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                            </svg>
                            Back to Sites
                        </SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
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
                            <SelectInput
                                id="isp_id"
                                v-model="form.isp_id"
                                :options="isps.map(isp => ({ value: isp.id, label: isp.name }))"
                                placeholder="Select an ISP..."
                                class="mt-1 block w-full"
                                required
                            />
                            <InputError class="mt-2" :message="form.errors.isp_id" />
                            <p class="mt-1 text-xs text-muted">The ISP that hosts this monitored site</p>
                        </div> 

                        <!-- Type -->
                        <div>
                            <InputLabel for="type" value="Type" />
                            <SelectInput
                                id="type"
                                v-model="form.type"
                                :options="types"
                                placeholder="Select a type..."
                                class="mt-1 block w-full"
                            />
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
                                <p class="text-xs text-muted">Enable or disable monitoring for this site</p>
                            </div>
                        </div>

                        <!-- SSL Verification -->
                        <div class="flex items-center">
                            <Checkbox
                                id="verify_ssl"
                                v-model:checked="form.verify_ssl"
                                class="mr-3"
                            />
                            <div>
                                <InputLabel for="verify_ssl" value="Verify SSL Certificate" class="!mb-0" />
                                <p class="text-xs text-muted">Uncheck for internal sites with self-signed certificates</p>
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
                                {{ form.processing ? 'Updating...' : 'Update Site' }}
                            </PrimaryButton>
                        </div>
                        </form>
                    </div>

                    <!-- Site Information -->
                    <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                        <h3 class="text-lg font-medium text-light mb-4">Site Information</h3>
                        <dl class="grid grid-cols-1 gap-4 text-sm">
                            <div>
                                <dt class="font-medium text-light">Created</dt>
                                <dd class="text-muted">{{ new Date(site.created_at).toLocaleString() }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-light">Last Updated</dt>
                                <dd class="text-muted">{{ new Date(site.updated_at).toLocaleString() }}</dd>
                            </div>
                            <div v-if="site.last_checked_at">
                                <dt class="font-medium text-light">Last Checked</dt>
                                <dd class="text-muted">{{ new Date(site.last_checked_at).toLocaleString() }}</dd>
                            </div>
                            <div v-if="site.last_downtime_at">
                                <dt class="font-medium text-light">Last Downtime</dt>
                                <dd class="text-muted">{{ new Date(site.last_downtime_at).toLocaleString() }}</dd>
                            </div>
                            <div>
                                <dt class="font-medium text-light">Consecutive Failures</dt>
                                <dd class="text-muted">{{ site.consecutive_failures }}</dd>
                            </div>
                            <div v-if="site.uptime_30d">
                                <dt class="font-medium text-light">30-Day Uptime</dt>
                                <dd class="text-muted">{{ parseFloat(site.uptime_30d).toFixed(2) }}%</dd>
                            </div>
                        </dl>

                        <!-- API Token Section -->
                        <div class="mt-6 pt-4 border-t border-white/10">
                            <h4 class="text-md font-medium text-light mb-3">API Token</h4>
                            <p class="text-xs text-muted mb-3">This token is used for BeaconX monitoring. Keep it secure.</p>
                            <div class="flex space-x-2">
                                <TextInput
                                    v-model="site.api_token"
                                    readonly
                                    class="flex-1"
                                    placeholder="No token generated"
                                />
                                <SecondaryButton @click="copyToken" :disabled="!site.api_token">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path>
                                    </svg>
                                    Copy
                                </SecondaryButton>
                                <SecondaryButton @click="regenerateToken">
                                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                                    </svg>
                                    Regenerate
                                </SecondaryButton>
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
    color: var(--text-primary);
}

.text-muted {
    color: var(--text-secondary);
}

.bg-dark-card {
    background: var(--bg-card);
}
</style>