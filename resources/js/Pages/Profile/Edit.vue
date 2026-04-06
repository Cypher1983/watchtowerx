<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import UpdateProfileInformationForm from './Partials/UpdateProfileInformationForm.vue';
import { Head } from '@inertiajs/vue3';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});
</script>

<template>
    <Head title="Profile" />
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Profile</h2>
                    <p class="text-sm text-muted mt-1">Manage your profile information and account security.</p>
                </div>
            </div>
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
                <div class="w-full">
                    <DeleteUserForm class="w-full" />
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
</style>
