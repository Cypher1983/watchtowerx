<script setup>
import { ref } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { useDateTime } from '@/composables/useDateTime.js';

// Linking happens in Telegram: the button opens the bot with a one-time
// token, and pressing Start there links the account. This page only learns
// of it on its next load.
const props = defineProps({
    telegram: { type: Object, required: true },
});

const { formatDateTime } = useDateTime();
const linkUrl = ref(null);
const error = ref('');
const busy = ref(false);

const startLink = async () => {
    busy.value = true;
    error.value = '';
    try {
        const { data } = await axios.post(route('profile.telegram.store'));
        linkUrl.value = data.url;
        window.open(data.url, '_blank', 'noopener');
    } catch (e) {
        error.value = e.response?.data?.error ?? 'Could not start linking. Try again.';
    } finally {
        busy.value = false;
    }
};

const unlink = () => {
    router.delete(route('profile.telegram.destroy'), { preserveScroll: true });
};

const refresh = () => router.reload({ only: ['telegram'] });
</script>

<template>
    <section>
        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
            <header class="mb-4">
                <h2 class="text-lg font-semibold text-light">Telegram</h2>
                <p class="mt-1 text-sm text-muted">
                    Link your Telegram account so the WatchTowerX bot knows who you are.
                </p>
            </header>

            <div v-if="props.telegram.linked" class="flex flex-wrap items-center justify-between gap-4">
                <p class="text-sm text-light">
                    Linked<template v-if="props.telegram.username"> as <span class="font-medium">@{{ props.telegram.username }}</span></template>
                    <span v-if="props.telegram.linked_at" class="text-muted"> · {{ formatDateTime(props.telegram.linked_at) }}</span>
                </p>
                <SecondaryButton @click="unlink">Unlink</SecondaryButton>
            </div>

            <div v-else class="space-y-3">
                <div class="flex flex-wrap items-center gap-3">
                    <PrimaryButton :disabled="busy" @click="startLink">Link Telegram</PrimaryButton>
                    <SecondaryButton v-if="linkUrl" @click="refresh">I pressed Start</SecondaryButton>
                </div>
                <p v-if="linkUrl" class="text-xs text-muted" role="status">
                    Telegram should have opened: press <span class="font-medium">Start</span> there. The link works once, for 15 minutes.
                    If nothing opened, <a :href="linkUrl" target="_blank" rel="noopener" class="underline">open the bot</a>.
                </p>
                <p v-if="error" class="text-xs text-red-400" role="alert">{{ error }}</p>
            </div>
        </div>
    </section>
</template>
