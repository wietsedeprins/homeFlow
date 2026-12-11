<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const useRecoveryCode = ref(false);

const form = useForm({
    code: '',
    recovery_code: '',
});

function toggle(): void {
    useRecoveryCode.value = !useRecoveryCode.value;
    form.reset();
    form.clearErrors();
}

function submit(): void {
    form.transform((data) => (useRecoveryCode.value ? { recovery_code: data.recovery_code } : { code: data.code }));
    form.post('/two-factor-challenge', { onFinish: () => form.reset() });
}
</script>

<template>
    <AuthLayout
        title="Tweestapsverificatie"
        :description="
            useRecoveryCode
                ? 'Geef een van je herstelcodes in. Elke code werkt maar één keer.'
                : 'Geef de code van 6 cijfers uit je authenticator-app in.'
        "
    >
        <form class="space-y-4" @submit.prevent="submit">
            <TextInput
                v-if="!useRecoveryCode"
                id="code"
                v-model="form.code"
                label="Code"
                autocomplete="one-time-code"
                required
                autofocus
                :error="form.errors.code"
            />
            <TextInput
                v-else
                id="recovery_code"
                v-model="form.recovery_code"
                label="Herstelcode"
                autocomplete="off"
                required
                autofocus
                :error="form.errors.recovery_code"
            />

            <AppButton class="w-full" :disabled="form.processing">Bevestigen</AppButton>
        </form>

        <template #footer>
            <button type="button" class="font-medium text-teal-700 hover:underline" @click="toggle">
                {{ useRecoveryCode ? 'Een code uit de app gebruiken' : 'Een herstelcode gebruiken' }}
            </button>
            <span class="mx-2 text-slate-400">·</span>
            <Link href="/login" class="text-teal-700 hover:underline">Terug naar aanmelden</Link>
        </template>
    </AuthLayout>
</template>
