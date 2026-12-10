<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

defineProps<{
    status?: string | null;
}>();

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

function submit(): void {
    form.post('/login', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <AuthLayout title="Aanmelden">
        <p v-if="status" role="status" class="mb-4 rounded-md bg-teal-50 px-3 py-2 text-sm text-teal-900">
            {{ status }}
        </p>

        <form class="space-y-4" @submit.prevent="submit">
            <TextInput
                id="email"
                v-model="form.email"
                label="E-mailadres"
                type="email"
                autocomplete="username"
                required
                autofocus
                :error="form.errors.email"
            />
            <TextInput
                id="password"
                v-model="form.password"
                label="Wachtwoord"
                type="password"
                autocomplete="current-password"
                required
                :error="form.errors.password"
            />

            <div class="flex items-center justify-between text-sm">
                <label class="flex items-center gap-2">
                    <input v-model="form.remember" type="checkbox" class="rounded border-slate-300" />
                    Aangemeld blijven
                </label>
                <Link href="/forgot-password" class="text-teal-700 hover:underline">Wachtwoord vergeten?</Link>
            </div>

            <AppButton class="w-full" :disabled="form.processing">Aanmelden</AppButton>
        </form>

        <template #footer>
            Nog geen account?
            <Link href="/register" class="font-medium text-teal-700 hover:underline">Registreren</Link>
        </template>
    </AuthLayout>
</template>
