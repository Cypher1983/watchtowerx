<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';

const props = defineProps({
    isp: {
        type: Object,
        required: true
    }
});
</script>

<template>
    <Head :title="`${isp.name} Details`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">{{ isp.name }}</h2>
                    <p class="text-sm text-muted mt-1">Internet Service Provider Details</p>
                </div>
                <div class="flex space-x-2">
                    <Link :href="route('isps.edit', isp.id)">
                        <SecondaryButton>
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                            </svg>
                            Edit ISP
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
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <!-- Main Information -->
                    <div class="lg:col-span-2 space-y-6">
                        <!-- Basic Information Card -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                Basic Information
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-muted">ISP Name</label>
                                        <p class="text-light text-lg font-medium">{{ isp.name }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Code</label>
                                        <p class="text-light">{{ isp.code }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Country</label>
                                        <p class="text-light">{{ isp.country_display }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-muted">Status</label>
                                        <span
                                            class="inline-flex px-3 py-1 text-sm font-medium rounded-full border"
                                            :class="isp.is_active ? 'bg-green-400/10 text-green-400 border-green-400/20' : 'bg-red-400/10 text-red-400 border-red-400/20'"
                                        >
                                            {{ isp.is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </div>
                                </div>
                                <div class="space-y-4">
                                    <div v-if="isp.website">
                                        <label class="block text-sm font-medium text-muted">Website</label>
                                        <p class="text-light">
                                            <a :href="isp.website" target="_blank" rel="noopener noreferrer" class="text-primary hover:text-primary-light underline">
                                                {{ isp.website.replace(/^https?:\/\//, '') }}
                                            </a>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Department Contact Information Card -->
                        <div v-if="isp.info_email || isp.info_phone || isp.sales_email || isp.sales_phone || isp.support_email || isp.support_phone" class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path>
                                </svg>
                                Department Contacts
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                <!-- Info Department -->
                                <div v-if="isp.info_email || isp.info_phone" class="space-y-2">
                                    <h4 class="text-sm font-medium text-primary">Info Department</h4>
                                    <div v-if="isp.info_email" class="flex items-center text-sm">
                                        <svg class="w-3 h-3 mr-2 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                        </svg>
                                        <a :href="`mailto:${isp.info_email}`" class="text-light hover:text-primary underline">
                                            {{ isp.info_email }}
                                        </a>
                                    </div>
                                    <div v-if="isp.info_phone" class="flex items-center text-sm">
                                        <svg class="w-3 h-3 mr-2 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                                        </svg>
                                        <a :href="`tel:${isp.info_phone}`" class="text-light hover:text-primary underline">
                                            {{ isp.info_phone }}
                                        </a>
                                    </div>
                                </div>

                                <!-- Sales Department -->
                                <div v-if="isp.sales_email || isp.sales_phone" class="space-y-2">
                                    <h4 class="text-sm font-medium text-primary">Sales Department</h4>
                                    <div v-if="isp.sales_email" class="flex items-center text-sm">
                                        <svg class="w-3 h-3 mr-2 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                        </svg>
                                        <a :href="`mailto:${isp.sales_email}`" class="text-light hover:text-primary underline">
                                            {{ isp.sales_email }}
                                        </a>
                                    </div>
                                    <div v-if="isp.sales_phone" class="flex items-center text-sm">
                                        <svg class="w-3 h-3 mr-2 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                                        </svg>
                                        <a :href="`tel:${isp.sales_phone}`" class="text-light hover:text-primary underline">
                                            {{ isp.sales_phone }}
                                        </a>
                                    </div>
                                </div>

                                <!-- Support Department -->
                                <div v-if="isp.support_email || isp.support_phone" class="space-y-2">
                                    <h4 class="text-sm font-medium text-primary">Support Department</h4>
                                    <div v-if="isp.support_email" class="flex items-center text-sm">
                                        <svg class="w-3 h-3 mr-2 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                        </svg>
                                        <a :href="`mailto:${isp.support_email}`" class="text-light hover:text-primary underline">
                                            {{ isp.support_email }}
                                        </a>
                                    </div>
                                    <div v-if="isp.support_phone" class="flex items-center text-sm">
                                        <svg class="w-3 h-3 mr-2 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                                        </svg>
                                        <a :href="`tel:${isp.support_phone}`" class="text-light hover:text-primary underline">
                                            {{ isp.support_phone }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-if="isp.notes" class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                </svg>
                                Notes
                            </h3>
                            <p class="text-light whitespace-pre-wrap">{{ isp.notes }}</p>
                        </div>
                    </div>

                    <!-- Sidebar -->
                    <div class="space-y-6">
                        <!-- Quick Actions Card -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4">Quick Actions</h3>
                            <div class="space-y-3">
                                <Link :href="route('isps.edit', isp.id)" class="block">
                                    <SecondaryButton class="w-full justify-start">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                        Edit ISP
                                    </SecondaryButton>
                                </Link>

                                <button
                                    v-if="!isp.deleted_at"
                                    @click="toggleActive"
                                    class="w-full"
                                    :class="isp.is_active ? 'text-yellow-400 hover:text-yellow-300' : 'text-green-400 hover:text-green-300'"
                                >
                                    <SecondaryButton class="w-full justify-start">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="isp.is_active ? 'M13 10V3L4 14h7v7l9-11h-7z' : 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'"></path>
                                        </svg>
                                        {{ isp.is_active ? 'Deactivate' : 'Activate' }} ISP
                                    </SecondaryButton>
                                </button>
                            </div>
                        </div>

                        <!-- Contact Information Card -->
                        <div v-if="isp.contact_email || isp.contact_phone || isp.website" class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                </svg>
                                Contact Information
                            </h3>
                            <div class="space-y-3">
                                <div v-if="isp.contact_email" class="flex items-center">
                                    <svg class="w-4 h-4 mr-3 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path>
                                    </svg>
                                    <div>
                                        <p class="text-xs text-muted uppercase tracking-wide">Email</p>
                                        <a :href="`mailto:${isp.contact_email}`" class="text-light hover:text-primary underline">
                                            {{ isp.contact_email }}
                                        </a>
                                    </div>
                                </div>

                                <div v-if="isp.contact_phone" class="flex items-center">
                                    <svg class="w-4 h-4 mr-3 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"></path>
                                    </svg>
                                    <div>
                                        <p class="text-xs text-muted uppercase tracking-wide">Phone</p>
                                        <a :href="`tel:${isp.contact_phone}`" class="text-light hover:text-primary underline">
                                            {{ isp.contact_phone }}
                                        </a>
                                    </div>
                                </div>

                                <div v-if="isp.website" class="flex items-center">
                                    <svg class="w-4 h-4 mr-3 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                                    </svg>
                                    <div>
                                        <p class="text-xs text-muted uppercase tracking-wide">Website</p>
                                        <a :href="isp.website" target="_blank" rel="noopener noreferrer" class="text-light hover:text-primary underline">
                                            {{ isp.website.replace(/^https?:\/\//, '') }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Metadata Card -->
                        <div class="bg-dark-card rounded-lg border border-white/10 p-6">
                            <h3 class="text-lg font-medium text-light mb-4 flex items-center">
                                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                Metadata
                            </h3>
                            <div class="space-y-3 text-sm">
                                <div class="flex justify-between">
                                    <span class="text-muted">Created</span>
                                    <span class="text-light">{{ new Date(isp.created_at).toLocaleString() }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-muted">Last Updated</span>
                                    <span class="text-light">{{ new Date(isp.updated_at).toLocaleString() }}</span>
                                </div>
                                <div v-if="isp.deleted_at" class="flex justify-between">
                                    <span class="text-muted">Deleted</span>
                                    <span class="text-red-400">{{ new Date(isp.deleted_at).toLocaleString() }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<script>
import { router } from '@inertiajs/vue3';

export default {
    methods: {
        toggleActive() {
            router.patch(route('isps.toggle-active', this.isp.id));
        }
    }
}
</script>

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