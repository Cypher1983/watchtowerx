<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';

// On call: paged when an outage stays unacknowledged past its environment's
// escalation time (Settings › Alerts by environment).
const props = defineProps({
    telegramLinked: { type: Boolean, default: false },
});

const page = usePage();
const onCall = computed(() => Boolean(page.props.auth.user?.on_call));
const saving = ref(false);

const toggle = () => {
    if (saving.value) return;
    saving.value = true;
    router.patch(route('profile.on-call.update'), { on_call: !onCall.value }, {
        preserveScroll: true,
        onFinish: () => { saving.value = false; },
    });
};
</script>

<template>
    <section>
        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
            <header class="mb-4 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-light">On call</h2>
                    <p class="mt-1 text-sm text-muted">
                        While you are on call, an outage nobody acknowledges in time pages you by email,
                        and by a private Telegram message with an Acknowledge button.
                    </p>
                </div>
                <ToggleSwitch
                    label="On call"
                    :is-active="onCall"
                    :disabled="saving"
                    @toggle="toggle"
                />
            </header>
            <p v-if="onCall && !props.telegramLinked" class="text-xs text-muted">
                Link Telegram above to get pages there too.
            </p>
        </div>
    </section>
</template>
