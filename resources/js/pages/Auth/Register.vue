<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

function submit(): void {
    form.post('/register', { onFinish: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AuthLayout
        title="Account aanmaken"
        description="Maak een persoonlijke account. Een organisatie voor je bedrijf kan je daarna aanmaken."
    >
        <form class="space-y-4" @submit.prevent="submit">
            <TextInput
                id="name"
                v-model="form.name"
                label="Naam"
                autocomplete="name"
                required
                autofocus
                :error="form.errors.name"
            />
            <TextInput
                id="email"
                v-model="form.email"
                label="E-mailadres"
                type="email"
                autocomplete="email"
                required
                :error="form.errors.email"
            />
            <TextInput
                id="password"
                v-model="form.password"
                label="Wachtwoord"
                type="password"
                autocomplete="new-password"
                required
                hint="Minstens 12 tekens. Een zin van enkele woorden werkt goed."
                :error="form.errors.password"
            />
            <TextInput
                id="password_confirmation"
                v-model="form.password_confirmation"
                label="Wachtwoord bevestigen"
                type="password"
                autocomplete="new-password"
                required
                :error="form.errors.password_confirmation"
            />

            <AppButton class="w-full" :disabled="form.processing">Account aanmaken</AppButton>
        </form>

        <template #footer>
            Heb je al een account?
            <Link href="/login" class="font-medium text-teal-700 hover:underline">Aanmelden</Link>
        </template>
    </AuthLayout>
</template>
