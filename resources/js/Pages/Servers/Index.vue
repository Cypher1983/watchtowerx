<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import Checkbox from '@/Components/Checkbox.vue';
import ConfirmationModal from '@/Components/ConfirmationModal.vue';

const props = defineProps({
    servers: { type: Array, default: () => [] },
});

const can = computed(() => usePage().props.auth.user.can ?? {});
const search = ref('');
const showDeleted = ref(false);
const serverToDelete = ref(null);

const filteredServers = computed(() => {
    const term = search.value.toLowerCase();

    return props.servers
        .filter((server) => showDeleted.value || !server.deleted_at)
        .filter((server) => !term || [server.name, server.hostname, server.location, server.isp?.name, ...(server.ip_addresses ?? [])]
            .some((value) => value && String(value).toLowerCase().includes(term)));
});

const specs = (server) => [
    server.cpu_cores ? `${server.cpu_cores} vCPU` : null,
    server.ram_gb ? `${server.ram_gb} GB RAM` : null,
    server.disk_gb ? `${server.disk_gb} GB disk` : null,
].filter(Boolean).join(' · ') || '—';

const deleteServer = () => {
    router.delete(route('servers.destroy', serverToDelete.value.id), {
        onFinish: () => { serverToDelete.value = null; },
    });
};

const restoreServer = (server) => router.patch(route('servers.restore', server.id));
</script>

<template>
    <Head title="Servers" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-semibold text-light">Servers</h1>
                    <p class="text-sm text-muted mt-1">Where monitored sites are hosted: specs, hosting and tech stack</p>
                </div>
                <Link v-if="can.manageServers" :href="route('servers.create')">
                    <PrimaryButton>Add Server</PrimaryButton>
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8 space-y-4">
                <div class="bg-dark-card rounded-lg p-4 border border-white/10 flex flex-col sm:flex-row gap-4 sm:items-center">
                    <TextInput v-model="search" type="text" placeholder="Search name, hostname, IP, provider..." class="w-full sm:max-w-md" />
                    <label class="flex items-center gap-2 text-sm text-muted">
                        <Checkbox v-model:checked="showDeleted" />
                        Show deleted
                    </label>
                </div>

                <div class="bg-dark-card rounded-lg border border-white/10 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-white/5 border-b border-white/10">
                                <tr>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Server</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Addresses</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Hosting</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Specs</th>
                                    <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Sites</th>
                                    <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="server in filteredServers" :key="server.id" class="hover:bg-white/5" :class="{ 'opacity-50': server.deleted_at }">
                                    <td class="px-6 py-4">
                                        <Link v-if="!server.deleted_at" :href="route('servers.show', server.id)" class="text-light font-medium hover:underline">{{ server.name }}</Link>
                                        <span v-else class="text-light font-medium">{{ server.name }}</span>
                                        <p class="text-xs text-muted">{{ server.hostname || '—' }}</p>
                                        <span v-if="!server.is_active" class="text-xs text-yellow-400">Inactive</span>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-muted">{{ (server.ip_addresses ?? []).join(', ') || '—' }}</td>
                                    <td class="px-6 py-4 text-sm text-muted">
                                        {{ server.isp?.name ?? '—' }}
                                        <p v-if="server.location" class="text-xs">{{ server.location }}</p>
                                    </td>
                                    <td class="px-6 py-4 text-sm text-muted">{{ specs(server) }}</td>
                                    <td class="px-6 py-4 text-sm">
                                        <span class="text-light">{{ server.monitored_systems_count }}</span>
                                        <span v-if="server.down_count" class="ml-2 text-xs text-red-400">{{ server.down_count }} down</span>
                                    </td>
                                    <td class="px-6 py-4 text-right text-sm space-x-3">
                                        <template v-if="!server.deleted_at">
                                            <Link v-if="can.manageServers" :href="route('servers.edit', server.id)" class="text-primary hover:underline">Edit</Link>
                                            <button v-if="can.manageServers" type="button" class="text-red-400 hover:underline" @click="serverToDelete = server">Delete</button>
                                        </template>
                                        <button v-else-if="can.manageServers" type="button" class="text-primary hover:underline" @click="restoreServer(server)">Restore</button>
                                    </td>
                                </tr>
                                <tr v-if="!filteredServers.length">
                                    <td colspan="6" class="px-6 py-12 text-center text-sm text-muted">
                                        {{ search ? 'No servers match your search.' : 'No servers recorded yet.' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <ConfirmationModal
            :show="!!serverToDelete"
            title="Delete Server"
            :message="`Delete &quot;${serverToDelete?.name}&quot;? Its sites stay monitored and keep their history.`"
            confirm-text="Delete Server"
            cancel-text="Cancel"
            type="danger"
            @confirm="deleteServer"
            @cancel="serverToDelete = null"
            @close="serverToDelete = null"
        />
    </AuthenticatedLayout>
</template>
