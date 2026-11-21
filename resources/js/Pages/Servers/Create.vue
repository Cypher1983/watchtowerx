<script setup>
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ServerForm from '@/Components/Servers/ServerForm.vue';
import { useServerForm } from '@/composables/useServerForm.js';

defineProps({
    isps: { type: Array, default: () => [] },
});

const form = useServerForm();

const submit = () => form.post(route('servers.store'));
</script>

<template>
    <Head title="Add Server" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h2 class="text-xl font-semibold text-light">Add Server</h2>
                <p class="text-sm text-muted mt-1">Record a server that monitored sites are hosted on</p>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-5xl mx-auto sm:px-6 lg:px-8">
                <ServerForm :form="form" :isps="isps" submit-label="Create Server" :cancel-href="route('servers.index')" @submit="submit" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
