<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    state: 'invalid' | 'guest' | 'wrong_account' | 'unverified' | 'ready';
    token: string;
    invitation?: {
        organizationName: string;
        roleLabel: string;
        email: string;
        expiresAt: string;
    };
}>();

const page = usePage();
const errors = computed(() => page.props.errors);
const form = useForm({});

const expiresAt = computed(() =>
    props.invitation
        ? new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium', timeStyle: 'short' }).format(
              new Date(props.invitation.expiresAt),
          )
        : '',
);

function accept(): void {
    form.post(`/invitations/${props.token}/accept`);
}

function logout(): void {
    router.post('/logout');
}
</script>

<template>
    <AuthLayout title="Uitnodiging">
        <div v-if="state === 'invalid' || !invitation" class="space-y-3 text-sm text-slate-700">
            <p>Deze uitnodiging is ongeldig, verlopen, ingetrokken of al gebruikt.</p>
            <p>Vraag de persoon die je uitnodigde om een nieuwe uitnodiging te sturen.</p>
        </div>

        <div v-else class="space-y-4 text-sm text-slate-700">
            <p>
                Je bent uitgenodigd om lid te worden van <strong>{{ invitation.organizationName }}</strong> als
                <strong>{{ invitation.roleLabel }}</strong>.
            </p>
            <p class="text-slate-600">Voor {{ invitation.email }} · geldig tot {{ expiresAt }}</p>

            <p v-if="errors.invitation" role="alert" class="rounded-md bg-red-50 px-3 py-2 text-red-800">
                {{ errors.invitation }}
            </p>

            <template v-if="state === 'guest'">
                <p>Meld je aan of maak een account met het e-mailadres waarop je de uitnodiging ontving.</p>
                <div class="flex flex-wrap gap-3">
                    <Link
                        href="/login"
                        class="rounded-md bg-teal-700 px-4 py-2 font-semibold text-white hover:bg-teal-800"
                        >Aanmelden</Link
                    >
                    <Link
                        href="/register"
                        class="rounded-md border border-slate-300 px-4 py-2 font-semibold hover:bg-slate-50"
                    >
                        Account aanmaken
                    </Link>
                </div>
            </template>

            <template v-else-if="state === 'wrong_account'">
                <p>Je bent aangemeld met een ander e-mailadres dan waarvoor deze uitnodiging bedoeld is.</p>
                <AppButton type="button" variant="secondary" @click="logout">Afmelden</AppButton>
            </template>

            <template v-else-if="state === 'unverified'">
                <p>Bevestig eerst je e-mailadres. Daarna kun je de uitnodiging aanvaarden.</p>
                <Link href="/email/verify" class="font-medium text-teal-700 hover:underline"
                    >Naar e-mailbevestiging</Link
                >
            </template>

            <AppButton v-else type="button" :disabled="form.processing" @click="accept"
                >Uitnodiging aanvaarden</AppButton
            >
        </div>
    </AuthLayout>
</template>
