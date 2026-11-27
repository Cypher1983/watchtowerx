<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SettingsShell from '@/Components/SettingsShell.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import SelectInput from '@/Components/SelectInput.vue';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';
import FormSection from '@/Components/Form/FormSection.vue';
import FormActionsBar from '@/Components/Form/FormActionsBar.vue';
import { useUnsavedChangesGuard } from '@/composables/useUnsavedChangesGuard.js';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import axios from 'axios';

defineProps({
    telegramConfigs: { type: Array, default: () => [] },
});

const form = useForm({
    name:         '',
    host:         '',
    port:         993,
    encryption:   'ssl',
    username:     '',
    password:     '',
    folder:       'INBOX',
    mark_as_seen: true,
    is_active:    true,
});

useUnsavedChangesGuard(form);

const showPassword  = ref(false);
const testStatus    = ref(null); // null | { success, message }
const testLoading   = ref(false);

const encryptionOptions = [
    { value: 'ssl',  label: 'SSL (recommended, port 993)' },
    { value: 'tls',  label: 'TLS (STARTTLS, port 143)' },
    { value: 'none', label: 'None (not recommended)' },
];

function submit() {
    form.post(route('settings.email-mailboxes.store'));
}

async function testConnection() {
    if (!form.host || !form.username || !form.password) {
        testStatus.value = { success: false, message: 'Fill in host, username and password first.' };
        return;
    }
    testLoading.value = true;
    testStatus.value  = null;
    try {
        // We post the form data directly for a live test before saving
        const { data } = await axios.post(route('settings.email-mailboxes.store'), {
            ...form.data(),
            _test_only: true,
        });
        testStatus.value = data;
    } catch (err) {
        testStatus.value = { success: false, message: err?.response?.data?.message ?? 'Connection failed.' };
    } finally {
        testLoading.value = false;
    }
}
</script>

<template>
    <Head title="Add Email Mailbox" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center gap-3">
                <Link :href="route('settings.email-mailboxes.index')" class="text-muted hover:text-light transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                </Link>
                <div>
                    <h1 class="text-xl font-semibold text-light">Add Email Mailbox</h1>
                    <p class="text-sm text-muted mt-1">Configure a new IMAP mailbox to monitor</p>
                </div>
            </div>
        </template>

        <SettingsShell>
            <div class="max-w-[1600px] mx-auto sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                    <!-- Form -->
                    <div class="lg:col-span-2">
                        <form @submit.prevent="submit" class="space-y-6">
                            <FormSection :step="1" title="Connection">
                            <div class="space-y-6">

                            <div>
                                <InputLabel for="name" value="Display Name" />
                                <TextInput id="name" v-model="form.name" class="mt-1 w-full" placeholder="e.g. RA Support" autofocus />
                                <InputError :message="form.errors.name" class="mt-1" />
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                                <div class="sm:col-span-2">
                                    <InputLabel for="host" value="IMAP Host" />
                                    <TextInput id="host" v-model="form.host" class="mt-1 w-full" placeholder="mail.example.com" />
                                    <InputError :message="form.errors.host" class="mt-1" />
                                </div>
                                <div>
                                    <InputLabel for="port" value="Port" />
                                    <TextInput id="port" v-model="form.port" type="number" class="mt-1 w-full" />
                                    <InputError :message="form.errors.port" class="mt-1" />
                                </div>
                            </div>

                            <div>
                                <InputLabel for="encryption" value="Encryption" />
                                <SelectInput id="encryption" v-model="form.encryption" :options="encryptionOptions" class="mt-1 w-full" />
                                <InputError :message="form.errors.encryption" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="username" value="Username / Email" />
                                <TextInput id="username" v-model="form.username" class="mt-1 w-full" placeholder="support@example.com" autocomplete="off" />
                                <InputError :message="form.errors.username" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="password" value="Password" />
                                <div class="relative mt-1">
                                    <TextInput
                                        id="password"
                                        v-model="form.password"
                                        :type="showPassword ? 'text' : 'password'"
                                        class="w-full pr-10"
                                        autocomplete="new-password"
                                    />
                                    <button
                                        type="button"
                                        class="absolute inset-y-0 right-0 px-3 flex items-center text-muted hover:text-light"
                                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                        :aria-pressed="showPassword"
                                        @click="showPassword = !showPassword"
                                    >
                                        <svg v-if="showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                        </svg>
                                        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                        </svg>
                                    </button>
                                </div>
                                <InputError :message="form.errors.password" class="mt-1" />
                            </div>

                            <div>
                                <InputLabel for="folder" value="Folder" />
                                <TextInput id="folder" v-model="form.folder" class="mt-1 w-full" placeholder="INBOX" />
                                <InputError :message="form.errors.folder" class="mt-1" />
                            </div>

                            <div class="flex items-center gap-8">
                                <div class="flex items-center gap-3">
                                    <ToggleSwitch label="Mark messages as seen after processing" :is-active="form.mark_as_seen" @toggle="form.mark_as_seen = !form.mark_as_seen" />
                                    <span class="text-sm text-light">Mark messages as seen after processing</span>
                                </div>
                                <div class="flex items-center gap-3">
                                    <ToggleSwitch label="Mailbox active" :is-active="form.is_active" @toggle="form.is_active = !form.is_active" />
                                    <span class="text-sm text-light">Active</span>
                                </div>
                            </div>

                            <!-- Test result -->
                            <div v-if="testStatus" class="rounded-lg p-3 text-sm border" :class="testStatus.success ? 'bg-green-400/10 border-green-400/20 text-green-400' : 'bg-red-400/10 border-red-400/20 text-red-400'">
                                {{ testStatus.message }}
                            </div>

                            </div>
                            </FormSection>

                            <FormActionsBar
                                save-label="Save mailbox"
                                :cancel-href="route('settings.email-mailboxes.index')"
                                :dirty="form.isDirty"
                                :processing="form.processing"
                            >
                                <template #start>
                                    <SecondaryButton type="button" :disabled="testLoading" @click="testConnection">
                                        {{ testLoading ? 'Testing…' : 'Test connection' }}
                                    </SecondaryButton>
                                </template>
                            </FormActionsBar>
                        </form>
                    </div>

                    <!-- Help sidebar -->
                    <div class="space-y-4">
                        <div class="bg-dark-card rounded-lg border border-white/10 p-5">
                            <h3 class="text-sm font-semibold text-light mb-3">Common IMAP Settings</h3>
                            <dl class="space-y-3 text-sm">
                                <div>
                                    <dt class="text-muted font-medium">Gmail</dt>
                                    <dd class="text-light font-mono text-xs mt-1">imap.gmail.com · 993 · SSL</dd>
                                    <dd class="text-muted text-xs">Requires App Password if 2FA enabled</dd>
                                </div>
                                <div>
                                    <dt class="text-muted font-medium">Outlook / Office 365</dt>
                                    <dd class="text-light font-mono text-xs mt-1">outlook.office365.com · 993 · SSL</dd>
                                </div>
                                <div>
                                    <dt class="text-muted font-medium">cPanel / Hosting</dt>
                                    <dd class="text-light font-mono text-xs mt-1">mail.yourdomain.com · 993 · SSL</dd>
                                </div>
                            </dl>
                        </div>
                        <div class="bg-dark-card rounded-lg border border-white/10 p-5">
                            <h3 class="text-sm font-semibold text-light mb-3">After Saving</h3>
                            <p class="text-sm text-muted">Add routing rules in the Edit page to define which emails trigger Telegram notifications and how to extract fields from the email body.</p>
                        </div>
                        <div class="bg-dark-card rounded-lg border border-white/10 p-5">
                            <h3 class="text-sm font-semibold text-light mb-3">Security</h3>
                            <p class="text-sm text-muted">Credentials are encrypted at rest using Laravel's built-in encryption. The password is never shown in plain text after saving.</p>
                        </div>
                    </div>
                </div>
            </div>
        </SettingsShell>
    </AuthenticatedLayout>
</template>

<style scoped>
.bg-dark-card { background: var(--bg-card); }
</style>
