<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useForm } from '@inertiajs/vue3';

const form = useForm({ password: '' });

function submit(): void {
    form.post('/user/confirm-password', { onFinish: () => form.reset() });
}
</script>

<template>
    <AuthLayout title="Wachtwoord bevestigen" description="Dit is een beveiligde pagina. Bevestig eerst je wachtwoord.">
        <form class="space-y-4" @submit.prevent="submit">
            <TextInput
                id="password"
                v-model="form.password"
                label="Wachtwoord"
                type="password"
                autocomplete="current-password"
                required
                autofocus
                :error="form.errors.password"
            />
            <AppButton class="w-full" :disabled="form.processing">Bevestigen</AppButton>
        </form>
    </AuthLayout>
</template>
