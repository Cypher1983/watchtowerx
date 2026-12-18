<script setup>
import { ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppBadge from '@/Components/AppBadge.vue';
import Checkbox from '@/Components/Checkbox.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { useConfirm } from '@/composables/useConfirm.js';
import { useDateTime } from '@/composables/useDateTime.js';

// The person's own API tokens (Resolv's status reads, deploy pipelines'
// maintenance windows). A new token's secret comes back once, flashed, and is
// shown here until dismissed; the list never holds secrets.
const props = defineProps({
    apiTokens: { type: Object, required: true },
});

const { confirm } = useConfirm();
const { formatDateTime, formatRelative } = useDateTime();

const form = useForm({
    name: '',
    abilities: [],
    expires_in_days: 90,
});

const newToken = ref(props.apiTokens.new_token ?? null);
const copied = ref(false);

watch(() => props.apiTokens.new_token, (token) => {
    if (token) {
        newToken.value = token;
        copied.value = false;
    }
});

const create = () => {
    form.post(route('profile.api-tokens.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset('name', 'abilities'),
    });
};

const copy = async () => {
    await navigator.clipboard.writeText(newToken.value);
    copied.value = true;
};

const revoke = async (token) => {
    const confirmed = await confirm({
        title: 'Revoke API token',
        message: `Revoke "${token.name}"? Anything still using it is refused from now on.`,
        confirmText: 'Revoke',
    });
    if (confirmed) {
        router.delete(route('profile.api-tokens.destroy', token.id), { preserveScroll: true });
    }
};

const expiryLabel = (days) => (days === null ? 'Never' : `${days} days`);
</script>

<template>
    <section>
        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
            <header class="mb-4">
                <h2 class="text-lg font-semibold text-light">API tokens</h2>
                <p class="mt-1 text-sm text-muted">
                    Tokens let other systems call WatchTowerX as you: Resolv reading system status,
                    or a deploy pipeline muting alerts while it deploys. Each token does only what you tick,
                    and never more than your own access allows.
                </p>
            </header>

            <div
                v-if="newToken"
                class="mb-5 rounded-md border border-(--border-primary) bg-(--surface-subtle) p-4"
                role="status"
            >
                <p class="text-sm font-medium text-light">Copy your new token now. It is shown only once.</p>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    <code class="flex-1 select-all break-all rounded bg-(--surface-strong) px-2 py-1 text-xs text-light">{{ newToken }}</code>
                    <SecondaryButton type="button" @click="copy">{{ copied ? 'Copied' : 'Copy' }}</SecondaryButton>
                    <SecondaryButton type="button" @click="newToken = null">Done</SecondaryButton>
                </div>
            </div>

            <form class="space-y-4" @submit.prevent="create">
                <div>
                    <InputLabel for="api-token-name" value="Name" />
                    <TextInput
                        id="api-token-name"
                        v-model="form.name"
                        class="mt-1 block w-full max-w-md"
                        maxlength="100"
                        placeholder="e.g. Resolv production, GitLab deploys"
                        required
                    />
                    <InputError class="mt-1" :message="form.errors.name" />
                </div>

                <fieldset>
                    <legend class="text-sm font-medium text-light">What it may do</legend>
                    <label
                        v-for="(description, ability) in apiTokens.abilities"
                        :key="ability"
                        class="mt-2 flex items-start gap-2 text-sm"
                    >
                        <Checkbox v-model:checked="form.abilities" :value="ability" class="mt-0.5" />
                        <span>
                            <code class="text-light">{{ ability }}</code>
                            <span class="block text-muted">{{ description }}</span>
                        </span>
                    </label>
                    <InputError class="mt-1" :message="form.errors.abilities ?? form.errors['abilities.0']" />
                </fieldset>

                <div>
                    <InputLabel for="api-token-expiry" value="Expires after" />
                    <select id="api-token-expiry" v-model="form.expires_in_days" class="select-input mt-1 w-48">
                        <option v-for="days in apiTokens.expiry_days" :key="days" :value="days">{{ expiryLabel(days) }}</option>
                        <option :value="null">{{ expiryLabel(null) }}</option>
                    </select>
                    <InputError class="mt-1" :message="form.errors.expires_in_days" />
                </div>

                <PrimaryButton :disabled="form.processing || form.abilities.length === 0">Create token</PrimaryButton>
            </form>

            <div class="mt-6">
                <h3 class="text-sm font-medium text-light">Your tokens</h3>
                <p v-if="apiTokens.tokens.length === 0" class="mt-2 text-sm text-muted">You have no API tokens.</p>
                <ul v-else class="mt-2 divide-y divide-(--border-primary)">
                    <li
                        v-for="token in apiTokens.tokens"
                        :key="token.id"
                        class="flex flex-wrap items-start justify-between gap-3 py-3"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-light">
                                {{ token.name }}
                                <AppBadge v-if="token.expired" tone="error" class="ml-1">Expired</AppBadge>
                            </p>
                            <p class="mt-1 flex flex-wrap gap-1">
                                <AppBadge v-if="token.full_access" tone="warning">Full access</AppBadge>
                                <AppBadge v-for="ability in token.abilities" v-else :key="ability" tone="neutral">{{ ability }}</AppBadge>
                            </p>
                            <p class="mt-1 text-xs text-muted">
                                Created {{ formatDateTime(token.created_at) }}
                                · last used <span :title="formatDateTime(token.last_used_at)">{{ token.last_used_at ? formatRelative(token.last_used_at) : 'never' }}</span>
                                · {{ token.expires_at ? `${token.expired ? 'expired' : 'expires'} ${formatDateTime(token.expires_at)}` : 'never expires' }}
                            </p>
                        </div>
                        <DangerButton type="button" @click="revoke(token)">Revoke</DangerButton>
                    </li>
                </ul>
            </div>
        </div>
    </section>
</template>
