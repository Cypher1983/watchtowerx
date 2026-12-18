<script setup>
import PageHeader from '@/Components/PageHeader.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import ThemePreferenceForm from './Partials/ThemePreferenceForm.vue';
import TelegramLinkForm from './Partials/TelegramLinkForm.vue';
import OnCallForm from './Partials/OnCallForm.vue';
import DailyDigestForm from './Partials/DailyDigestForm.vue';
import ApiTokensForm from './Partials/ApiTokensForm.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
    telegram: {
        type: Object,
        required: true,
    },
    apiTokens: {
        type: Object,
        required: true,
    },
});
</script>

<template>
    <Head title="Profile" />
    <AuthenticatedLayout>
        <template #header>
            <PageHeader title="Profile" subtitle="Manage your profile information and account security." />
        </template>
        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-6">
                <div class="flex flex-col lg:flex-row gap-6">
                    <div class="flex-1 flex flex-col">
                        <UpdateProfileInformationForm :must-verify-email="mustVerifyEmail" :status="status" class="h-full" />
                    </div>
                    <div class="flex-1 flex flex-col">
                        <UpdatePasswordForm class="h-full" />
                    </div>
                </div>
                <ThemePreferenceForm />
                <TelegramLinkForm :telegram="telegram" />
                <OnCallForm :telegram-linked="telegram.linked" />
                <DailyDigestForm />
                <ApiTokensForm :api-tokens="apiTokens" />
                <div class="w-full">
                    <DeleteUserForm class="w-full" />
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

