<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import ToggleSwitch from '@/Components/ToggleSwitch.vue';

// The daily digest email: the last 24 hours of outages, what is down now,
// certificates and domains expiring soon and cron jobs needing attention.
const page = usePage();
const subscribed = computed(() => Boolean(page.props.auth.user?.daily_digest));
const saving = ref(false);

const toggle = () => {
    if (saving.value) return;
    saving.value = true;
    router.patch(route('profile.daily-digest.update'), { daily_digest: !subscribed.value }, {
        preserveScroll: true,
        onFinish: () => { saving.value = false; },
    });
};
</script>

<template>
    <section>
        <div class="bg-dark-card rounded-lg border border-(--border-primary) p-6">
            <header class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-light">Daily digest</h2>
                    <p class="mt-1 text-sm text-muted">
                        Every morning, an email with the last 24 hours of outages, the sites still down,
                        certificates and domains expiring soon and cron jobs needing attention.
                    </p>
                </div>
                <ToggleSwitch
                    label="Daily digest"
                    :is-active="subscribed"
                    :disabled="saving"
                    @toggle="toggle"
                />
            </header>
        </div>
    </section>
</template>
