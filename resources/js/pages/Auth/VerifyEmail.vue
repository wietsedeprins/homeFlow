<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{
    status?: string | null;
}>();

const page = usePage();
const form = useForm({});
const email = computed(() => page.props.auth.user?.email);

function resend(): void {
    form.post('/email/verification-notification');
}

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <AuthLayout title="Bevestig je e-mailadres">
        <p class="text-sm text-slate-700">
            We hebben een bevestigingslink gestuurd naar <strong>{{ email }}</strong>. Klik op de link in die e-mail om
            verder te gaan.
        </p>

        <p
            v-if="status === 'verification-link-sent'"
            role="status"
            class="mt-4 rounded-md bg-teal-50 px-3 py-2 text-sm text-teal-900"
        >
            Er is een nieuwe bevestigingslink verstuurd.
        </p>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <form @submit.prevent="resend">
                <AppButton :disabled="form.processing">Link opnieuw versturen</AppButton>
            </form>
            <AppButton type="button" variant="secondary" @click="logout">Afmelden</AppButton>
        </div>
    </AuthLayout>
</template>
