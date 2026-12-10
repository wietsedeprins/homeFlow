<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    paymentId: string;
    amountCents: number;
    currency: string;
}>();

const form = useForm({ status: 'paid' });
const amount = new Intl.NumberFormat('nl-BE', { style: 'currency', currency: props.currency }).format(
    props.amountCents / 100,
);

function settle(status: 'paid' | 'failed' | 'canceled'): void {
    form.status = status;
    form.post(`/billing/fake-checkout/${props.paymentId}`);
}
</script>

<template>
    <Head title="Testbetaling" />
    <main class="mx-auto max-w-md px-4 py-16">
        <div class="rounded-lg border-2 border-dashed border-amber-400 bg-white p-6">
            <p class="text-xs font-semibold tracking-wide text-amber-700 uppercase">
                Testomgeving · geen echte betaling
            </p>
            <h1 class="mt-2 text-xl font-semibold">Testbetaling van {{ amount }}</h1>
            <p class="mt-2 text-sm text-slate-600">
                Deze pagina vervangt de betaalpagina van Mollie in de lokale ontwikkelomgeving. Kies wat er met de
                betaling gebeurt.
            </p>
            <div class="mt-6 flex flex-wrap gap-2">
                <AppButton type="button" :disabled="form.processing" @click="settle('paid')">Betalen</AppButton>
                <AppButton type="button" variant="danger" :disabled="form.processing" @click="settle('failed')">
                    Mislukt
                </AppButton>
                <AppButton type="button" variant="secondary" :disabled="form.processing" @click="settle('canceled')">
                    Annuleren
                </AppButton>
            </div>
        </div>
    </main>
</template>
