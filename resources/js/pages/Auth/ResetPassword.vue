<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps<{
    token: string;
    email?: string | null;
}>();

const form = useForm({
    token: props.token,
    email: props.email ?? '',
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AuthLayout title="Nieuw wachtwoord instellen">
        <form class="space-y-4" @submit.prevent="submit">
            <TextInput
                id="email"
                v-model="form.email"
                label="E-mailadres"
                type="email"
                autocomplete="username"
                required
                :error="form.errors.email"
            />
            <TextInput
                id="password"
                v-model="form.password"
                label="Nieuw wachtwoord"
                type="password"
                autocomplete="new-password"
                required
                autofocus
                hint="Minstens 12 tekens."
                :error="form.errors.password"
            />
            <TextInput
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Nieuw wachtwoord bevestigen"
                type="password"
                autocomplete="new-password"
                required
                :error="form.errors.password_confirmation"
            />
            <AppButton class="w-full" :disabled="form.processing">Wachtwoord opslaan</AppButton>
        </form>
    </AuthLayout>
</template>
