<script setup>
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import ServerForm from '@/Components/Servers/ServerForm.vue';
import { useServerForm } from '@/composables/useServerForm.js';

const props = defineProps({
    server: { type: Object, required: true },
    isps: { type: Array, default: () => [] },
});

const form = useServerForm(props.server);

const submit = () => form.put(route('servers.update', props.server.id));
</script>

<template>
    <Head :title="`Edit ${server.name}`" />

    <AuthenticatedLayout>
        <template #header>
            <div>
                <h2 class="text-xl font-semibold text-light">Edit {{ server.name }}</h2>
                <p class="text-sm text-muted mt-1">Server details, hosting, specs and tech stack</p>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-5xl mx-auto sm:px-6 lg:px-8">
                <ServerForm :form="form" :isps="isps" submit-label="Save Changes" :cancel-href="route('servers.show', server.id)" @submit="submit" />
            </div>
        </div>
    </AuthenticatedLayout>
</template>
