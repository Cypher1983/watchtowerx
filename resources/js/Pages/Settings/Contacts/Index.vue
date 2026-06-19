<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import IconButton from '@/Components/IconButton.vue';

const props = defineProps({
    contacts: Array,
    status: String,
});

const showAddForm = ref(false);

const form = useForm({
    name: '',
    email: '',
    is_active: true,
});

function submit() {
    form.post(route('settings.contacts.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            showAddForm.value = false;
        },
    });
}

function toggleActive(contact) {
    router.patch(route('settings.contacts.toggle-active', contact.id), {}, { preserveScroll: true });
}

function destroy(contact) {
    if (!confirm(`Remove ${contact.name} (${contact.email})?`)) return;
    router.delete(route('settings.contacts.destroy', contact.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Alert Contacts" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-light">Alert Contacts</h2>
                    <p class="text-sm text-muted mt-1">Global contacts receive all monitoring alert emails</p>
                </div>
                <Link :href="route('settings.index')">
                    <SecondaryButton>Back to Settings</SecondaryButton>
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">

                <div v-if="$page.props.flash?.status || status" class="mb-6">
                    <div class="bg-green-400/10 border border-green-400/20 text-green-400 px-4 py-3 rounded-lg">
                        {{ $page.props.flash?.status || status }}
                    </div>
                </div>

                <div class="bg-dark-card border border-white/10 overflow-hidden shadow-sm sm:rounded-lg">
                    <div class="p-6 text-light">

                        <div class="flex items-center justify-between mb-6">
                            <div>
                                <h3 class="text-lg font-semibold">Global Contacts</h3>
                                <p class="text-muted text-sm mt-1">
                                    These contacts receive alert emails for every monitored system.
                                </p>
                            </div>
                            <SecondaryButton @click="showAddForm = !showAddForm">
                                <svg class="w-4 h-4 mr-2 inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                Add Contact
                            </SecondaryButton>
                        </div>

                        <!-- Add form -->
                        <div v-if="showAddForm" class="mb-6 p-4 border border-white/10 rounded-lg bg-white/5">
                            <h4 class="text-sm font-medium text-light mb-4">New Global Contact</h4>
                            <form @submit.prevent="submit" class="flex flex-col sm:flex-row gap-3">
                                <div class="flex-1">
                                    <input
                                        v-model="form.name"
                                        type="text"
                                        placeholder="Full name"
                                        required
                                        class="w-full bg-dark-input border border-white/10 rounded-lg px-3 py-2 text-sm text-light placeholder-muted focus:outline-none focus:border-blue-500"
                                    />
                                    <p v-if="form.errors.name" class="text-red-400 text-xs mt-1">{{ form.errors.name }}</p>
                                </div>
                                <div class="flex-1">
                                    <input
                                        v-model="form.email"
                                        type="email"
                                        placeholder="email@example.com"
                                        required
                                        class="w-full bg-dark-input border border-white/10 rounded-lg px-3 py-2 text-sm text-light placeholder-muted focus:outline-none focus:border-blue-500"
                                    />
                                    <p v-if="form.errors.email" class="text-red-400 text-xs mt-1">{{ form.errors.email }}</p>
                                </div>
                                <div class="flex items-center gap-4">
                                    <label class="flex items-center gap-2 text-sm text-light cursor-pointer select-none">
                                        <input
                                            v-model="form.is_active"
                                            type="checkbox"
                                            class="w-4 h-4 rounded border-white/20 bg-dark-input text-blue-500 focus:ring-blue-500"
                                        />
                                        Active
                                    </label>
                                    <button
                                        type="submit"
                                        :disabled="form.processing"
                                        class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm rounded-lg transition-colors disabled:opacity-50"
                                    >
                                        Save
                                    </button>
                                    <button
                                        type="button"
                                        @click="showAddForm = false; form.reset()"
                                        class="px-4 py-2 border border-white/10 text-muted hover:text-light text-sm rounded-lg transition-colors"
                                    >
                                        Cancel
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Contacts table -->
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead class="bg-white/5 border-b border-white/10">
                                    <tr>
                                        <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Name</th>
                                        <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Email</th>
                                        <th class="px-6 py-4 text-left text-xs font-medium text-muted uppercase tracking-wider">Active</th>
                                        <th class="px-6 py-4 text-right text-xs font-medium text-muted uppercase tracking-wider">Actions</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/10">
                                    <tr v-if="contacts.length === 0">
                                        <td colspan="4" class="px-6 py-8 text-center text-muted text-sm">
                                            No global contacts yet. Add one above.
                                        </td>
                                    </tr>
                                    <tr
                                        v-for="contact in contacts"
                                        :key="contact.id"
                                        class="hover:bg-white/5 transition-colors"
                                    >
                                        <td class="px-6 py-4 text-sm text-light font-medium">{{ contact.name }}</td>
                                        <td class="px-6 py-4 text-sm text-muted">{{ contact.email }}</td>
                                        <td class="px-6 py-4">
                                            <button
                                                @click="toggleActive(contact)"
                                                :class="contact.is_active
                                                    ? 'bg-green-500/20 text-green-400 border-green-500/30'
                                                    : 'bg-gray-500/20 text-gray-400 border-gray-500/30'"
                                                class="px-2 py-1 text-xs rounded border transition-colors hover:opacity-80"
                                            >
                                                {{ contact.is_active ? 'Active' : 'Inactive' }}
                                            </button>
                                        </td>
                                        <td class="px-6 py-4 text-right">
                                            <IconButton type="danger" title="Remove contact" @click="destroy(contact)">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </IconButton>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
