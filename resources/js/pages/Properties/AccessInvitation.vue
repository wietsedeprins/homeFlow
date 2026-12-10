<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SelectInput from '@/components/SelectInput.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    state: 'invalid' | 'guest' | 'wrong_account' | 'unverified' | 'no_organization' | 'ready';
    token: string;
    invitation?: {
        propertyName: string;
        ownerName: string | null;
        permission: string;
        expiresAt: string | null;
        invitationExpiresAt: string;
        email: string;
    };
    organizations?: { id: string; name: string }[];
}>();

const page = usePage();
const errors = computed(() => page.props.errors);
const options = computed(() =>
    (props.organizations ?? []).map((organization) => ({ value: organization.id, label: organization.name })),
);
const form = useForm({ organization_id: props.organizations?.[0]?.id ?? '' });

const dateTime = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium', timeStyle: 'short' });
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function accept(): void {
    form.post(`/access-invitations/${props.token}/accept`);
}
</script>

<template>
    <AuthLayout title="Woning gedeeld met je bedrijf">
        <div v-if="state === 'invalid' || !invitation" class="space-y-3 text-sm text-slate-700">
            <p>Deze uitnodiging is ongeldig, verlopen, ingetrokken of al gebruikt.</p>
            <p>Vraag de eigenaar om de woning opnieuw te delen.</p>
        </div>

        <div v-else class="space-y-4 text-sm text-slate-700">
            <p>
                <strong>{{ invitation.ownerName ?? 'Een eigenaar' }}</strong> deelt het woningdossier
                <strong>{{ invitation.propertyName }}</strong> met je bedrijf.
            </p>
            <dl class="grid grid-cols-[8rem_1fr] gap-1 text-slate-600">
                <dt>Rechten</dt>
                <dd>{{ invitation.permission }}</dd>
                <dt>Toegang tot</dt>
                <dd>
                    {{
                        invitation.expiresAt
                            ? date.format(new Date(invitation.expiresAt))
                            : 'tot de eigenaar ze intrekt'
                    }}
                </dd>
                <dt>Voor</dt>
                <dd>{{ invitation.email }}</dd>
                <dt>Geldig tot</dt>
                <dd>{{ dateTime.format(new Date(invitation.invitationExpiresAt)) }}</dd>
            </dl>

            <p
                v-if="errors.invitation || errors.organization_id"
                role="alert"
                class="rounded-md bg-red-50 px-3 py-2 text-red-800"
            >
                {{ errors.invitation ?? errors.organization_id }}
            </p>

            <template v-if="state === 'guest'">
                <p>Meld je aan met het e-mailadres waarop je deze uitnodiging ontving.</p>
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
                <AppButton type="button" variant="secondary" @click="router.post('/logout')">Afmelden</AppButton>
            </template>
            <template v-else-if="state === 'unverified'">
                <p>Bevestig eerst je e-mailadres. Daarna kun je de uitnodiging aanvaarden.</p>
                <Link href="/email/verify" class="font-medium text-teal-700 hover:underline"
                    >Naar e-mailbevestiging</Link
                >
            </template>
            <template v-else-if="state === 'no_organization'">
                <p>
                    Alleen een eigenaar of beheerder van een organisatie op HomeFlow kan dit aanvaarden. Maak eerst een
                    organisatie aan en open daarna deze link opnieuw.
                </p>
                <Link href="/organizations/create" class="font-medium text-teal-700 hover:underline"
                    >Organisatie aanmaken</Link
                >
            </template>
            <form v-else class="space-y-4" @submit.prevent="accept">
                <SelectInput
                    id="organization_id"
                    v-model="form.organization_id"
                    label="Aanvaarden voor"
                    :options="options"
                />
                <AppButton :disabled="form.processing">Toegang aanvaarden</AppButton>
            </form>
        </div>
    </AuthLayout>
</template>
