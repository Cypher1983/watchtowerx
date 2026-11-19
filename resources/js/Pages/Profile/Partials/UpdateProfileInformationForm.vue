<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps({
    mustVerifyEmail: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const user = usePage().props.auth.user;

const form = useForm({
    name: user.name,
    email: user.email,
    current_password: '',
});

// A new login email needs the current password, like a password change.
const emailChanged = computed(() => form.email !== user.email);

const submit = () => {
    form.patch(route('profile.update'), {
        onFinish: () => form.reset('current_password'),
    });
};
</script>

<template>
    <section class="h-full">
        <div class="bg-dark-card rounded-lg border border-white/10 p-6 h-full flex flex-col">
            <header class="mb-4">
                <h2 class="text-lg font-semibold text-light">Profile Information</h2>
                <p class="mt-1 text-sm text-muted">
                    Update your account's profile information and email address.
                </p>
            </header>
            <form
                @submit.prevent="submit"
                class="flex flex-col h-full"
            >
                <div class="space-y-6">
                    <div>
                        <InputLabel for="name" value="Name" />
                        <TextInput
                            id="name"
                            type="text"
                            class="mt-1 block w-full form-input"
                            v-model="form.name"
                            required
                            autofocus
                            autocomplete="name"
                        />
                        <InputError class="mt-2" :message="form.errors.name" />
                    </div>
                    <div>
                        <InputLabel for="email" value="Email" />
                        <TextInput
                            id="email"
                            type="email"
                            class="mt-1 block w-full form-input"
                            v-model="form.email"
                            required
                            autocomplete="username"
                        />
                        <InputError class="mt-2" :message="form.errors.email" />
                    </div>
                    <div v-if="emailChanged">
                        <InputLabel for="profile_current_password" value="Current Password" />
                        <TextInput
                            id="profile_current_password"
                            type="password"
                            class="mt-1 block w-full form-input"
                            v-model="form.current_password"
                            autocomplete="current-password"
                        />
                        <InputError class="mt-2" :message="form.errors.current_password" />
                    </div>
                    <div v-if="mustVerifyEmail && user.email_verified_at === null">
                        <p class="mt-2 text-sm text-muted">
                            Your email address is unverified.
                            <Link
                                :href="route('verification.send')"
                                method="post"
                                as="button"
                                class="rounded-md text-sm underline hover:text-primary focus:outline-hidden focus:ring-2 focus:ring-primary focus:ring-offset-2"
                            >
                                Click here to re-send the verification email.
                            </Link>
                        </p>
                        <div
                            v-show="status === 'verification-link-sent'"
                            class="mt-2 text-sm font-medium text-green-400"
                        >
                            A new verification link has been sent to your email address.
                        </div>
                    </div>
                </div>
                <div class="flex items-center gap-4 mt-auto pt-6">
                    <PrimaryButton :disabled="form.processing">Save</PrimaryButton>
                    <Transition
                        enter-active-class="transition ease-in-out"
                        enter-from-class="opacity-0"
                        leave-active-class="transition ease-in-out"
                        leave-to-class="opacity-0"
                    >
                        <p
                            v-if="form.recentlySuccessful"
                            class="text-sm text-muted"
                        >
                            Saved.
                        </p>
                    </Transition>
                </div>
            </form>
        </div>
    </section>
</template>

<style scoped>
.text-muted {
    color: var(--text-secondary);
}
.bg-dark-card {
    background: var(--bg-card);
}
.form-input {
    background: var(--bg-secondary);
    border: 1px solid var(--border-primary);
    border-radius: 6px;
    color: var(--text-primary);
    font-size: 1rem;
}
</style>
