<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';

defineProps<{
    status?: string | null;
}>();

const form = useForm({ email: '' });

function submit(): void {
    form.post('/forgot-password');
}
</script>

<template>
    <AuthLayout
        title="Wachtwoord vergeten"
        description="Vul je e-mailadres in. Als er een account bestaat, sturen we je een link om een nieuw wachtwoord in te stellen."
    >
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
            <AppButton class="w-full" :disabled="form.processing">Link versturen</AppButton>
        </form>

        <template #footer>
            <Link href="/login" class="font-medium text-teal-700 hover:underline">Terug naar aanmelden</Link>
        </template>
    </AuthLayout>
</template>
