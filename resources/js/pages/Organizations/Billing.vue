<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface LimitValue {
    key: string;
    label: string;
    value: number | null;
}

interface PlanOption {
    id: string;
    key: string;
    name: string;
    description: string | null;
    monthlyPriceCents: number | null;
    yearlyPriceCents: number | null;
    currency: string;
    isCurrent: boolean;
    limits: LimitValue[];
    exceeded: string[];
}

const props = defineProps<{
    subscription: {
        planName: string;
        planKey: string;
        state: 'trial' | 'active' | 'grace' | 'cancelling' | 'read_only';
        stateLabel: string;
        isTrial: boolean;
        interval: 'month' | 'year' | null;
        intervalLabel: string | null;
        trialEndsAt: string | null;
        currentPeriodEndsAt: string | null;
        graceEndsAt: string | null;
        cancelledAt: string | null;
        usableUntil: string | null;
        isRenewing: boolean;
    };
    usage: { key: string; label: string; used: number; limit: number | null }[];
    plans: PlanOption[];
    payments: {
        id: string;
        date: string;
        planName: string;
        amountCents: number;
        currency: string;
        status: string;
        statusLabel: string;
    }[];
    intervalOptions: { value: 'month' | 'year'; label: string }[];
    can: { checkout: boolean; changePlan: boolean; cancel: boolean };
}>();

const page = usePage();
const planError = computed(() => (page.props.errors as Record<string, string | undefined>).plan);
const chosenInterval = ref<'month' | 'year'>('month');
// A plan change keeps the running subscription's period; a new checkout uses the chosen one.
const interval = computed(() => (props.can.changePlan && props.subscription.interval) || chosenInterval.value);
const checkout = useForm({ plan: '', interval: 'month' });
const busy = ref(false);

const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'long' });

function money(cents: number | null, currency: string): string {
    if (cents === null) {
        return '–';
    }

    return new Intl.NumberFormat('nl-BE', { style: 'currency', currency }).format(cents / 100);
}

function formatLimit(key: string, value: number | null): string {
    if (value === null) {
        return 'onbeperkt';
    }

    return key === 'storage_bytes' ? bytes(value) : value.toLocaleString('nl-BE');
}

function bytes(value: number): string {
    const gb = value / 1024 ** 3;

    return gb >= 1
        ? `${gb.toLocaleString('nl-BE', { maximumFractionDigits: 1 })} GB`
        : `${(value / 1024 ** 2).toLocaleString('nl-BE', { maximumFractionDigits: 1 })} MB`;
}

function percentage(used: number, limit: number | null): number {
    return limit ? Math.min(100, Math.round((used / limit) * 100)) : 0;
}

const statusText = computed(() => {
    const s = props.subscription;
    const until = s.usableUntil ? date.format(new Date(s.usableUntil)) : null;

    switch (s.state) {
        case 'trial':
            return `Proefperiode met de limieten van ${s.planName}, tot ${until}. Kies een abonnement om daarna verder te werken.`;
        case 'active':
            return `${s.planName} ${s.intervalLabel ?? ''}. Volgende betaling op ${s.currentPeriodEndsAt ? date.format(new Date(s.currentPeriodEndsAt)) : '–'}.`;
        case 'grace':
            return `De laatste betaling is mislukt of nog niet binnen. Je kan normaal verder werken tot ${until}.`;
        case 'cancelling':
            return `Opgezegd. Je kan verder werken tot ${until}; daarna wordt alles alleen-lezen.`;
        default:
            return 'Alleen-lezen: je kan alles bekijken en exporteren, maar niets toevoegen of wijzigen. Kies een abonnement om verder te werken.';
    }
});

function choose(plan: PlanOption): void {
    checkout.plan = plan.key;
    checkout.interval = interval.value;
    checkout.post('/organization/billing/checkout', { preserveScroll: true });
}

function changePlan(plan: PlanOption): void {
    if (
        !window.confirm(
            `Overschakelen naar ${plan.name}? De nieuwe limieten gelden meteen, de nieuwe prijs vanaf de volgende betaling.`,
        )
    ) {
        return;
    }

    busy.value = true;
    router.post(
        '/organization/billing/plan',
        { plan: plan.key },
        { preserveScroll: true, onFinish: () => (busy.value = false) },
    );
}

function cancel(): void {
    if (
        !window.confirm(
            'Je abonnement opzeggen? Je kan verder werken tot het einde van de betaalde periode, daarna wordt alles alleen-lezen.',
        )
    ) {
        return;
    }

    busy.value = true;
    router.post('/organization/billing/cancel', {}, { preserveScroll: true, onFinish: () => (busy.value = false) });
}
</script>

<template>
    <AppLayout title="Abonnement">
        <p
            v-if="planError"
            role="alert"
            class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
        >
            {{ planError }}
        </p>

        <section class="max-w-3xl rounded-lg border border-slate-200 bg-white p-6">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="font-semibold">{{ subscription.planName }}</h2>
                <span
                    class="rounded px-2 py-0.5 text-xs font-medium"
                    :class="{
                        'bg-teal-100 text-teal-800': subscription.state === 'active',
                        'bg-amber-100 text-amber-900': ['trial', 'cancelling'].includes(subscription.state),
                        'bg-red-100 text-red-800': ['grace', 'read_only'].includes(subscription.state),
                    }"
                >
                    {{ subscription.stateLabel }}
                </span>
            </div>
            <p class="mt-2 text-sm text-slate-700">{{ statusText }}</p>

            <dl class="mt-5 grid gap-4 sm:grid-cols-3">
                <div v-for="item in usage" :key="item.key">
                    <dt class="text-sm text-slate-600">{{ item.label }}</dt>
                    <dd class="mt-1 text-sm font-medium">
                        {{ formatLimit(item.key, item.used) }} van {{ formatLimit(item.key, item.limit) }}
                    </dd>
                    <div v-if="item.limit" class="mt-1 h-1.5 rounded bg-slate-100" aria-hidden="true">
                        <div
                            class="h-1.5 rounded"
                            :class="percentage(item.used, item.limit) >= 90 ? 'bg-red-500' : 'bg-teal-600'"
                            :style="{ width: `${percentage(item.used, item.limit)}%` }"
                        />
                    </div>
                </div>
            </dl>

            <div v-if="can.cancel" class="mt-6 border-t border-slate-100 pt-4">
                <AppButton type="button" variant="secondary" :disabled="busy" @click="cancel"
                    >Abonnement opzeggen</AppButton
                >
            </div>
        </section>

        <section class="mt-8 max-w-3xl">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">
                    {{
                        can.changePlan
                            ? 'Plan wijzigen'
                            : subscription.state === 'grace'
                              ? 'Opnieuw betalen'
                              : 'Abonnement kiezen'
                    }}
                </h2>
                <div
                    v-if="can.checkout"
                    role="radiogroup"
                    aria-label="Betaalperiode"
                    class="flex rounded-md border border-slate-300 bg-white p-0.5 text-sm"
                >
                    <button
                        v-for="option in intervalOptions"
                        :key="option.value"
                        type="button"
                        role="radio"
                        :aria-checked="interval === option.value"
                        class="rounded px-3 py-1"
                        :class="interval === option.value ? 'bg-teal-700 text-white' : 'text-slate-700'"
                        @click="chosenInterval = option.value"
                    >
                        {{ option.label }}
                    </button>
                </div>
            </div>

            <ul class="grid gap-4 sm:grid-cols-2">
                <li
                    v-for="plan in plans"
                    :key="plan.id"
                    class="flex flex-col rounded-lg border bg-white p-5"
                    :class="plan.isCurrent && !subscription.isTrial ? 'border-teal-500' : 'border-slate-200'"
                >
                    <p class="font-semibold">{{ plan.name }}</p>
                    <p v-if="plan.description" class="text-sm text-slate-600">{{ plan.description }}</p>
                    <p class="mt-2 text-2xl font-semibold">
                        {{
                            money(interval === 'month' ? plan.monthlyPriceCents : plan.yearlyPriceCents, plan.currency)
                        }}
                        <span class="text-sm font-normal text-slate-600">{{
                            interval === 'month' ? 'per maand' : 'per jaar'
                        }}</span>
                    </p>
                    <ul class="mt-3 flex-1 space-y-1 text-sm text-slate-700">
                        <li v-for="limit in plan.limits" :key="limit.key">
                            {{ limit.label }}: {{ formatLimit(limit.key, limit.value) }}
                        </li>
                    </ul>
                    <p v-if="plan.exceeded.length" class="mt-3 text-xs text-red-700">
                        Je huidige gebruik past niet in dit plan ({{ plan.exceeded.join(', ').toLowerCase() }}).
                    </p>
                    <div class="mt-4">
                        <template v-if="can.changePlan">
                            <p v-if="plan.isCurrent" class="text-sm font-medium text-teal-800">Je huidige plan</p>
                            <AppButton
                                v-else
                                type="button"
                                variant="secondary"
                                :disabled="busy || plan.exceeded.length > 0"
                                @click="changePlan(plan)"
                            >
                                Overschakelen naar {{ plan.name }}
                            </AppButton>
                        </template>
                        <AppButton
                            v-else-if="can.checkout"
                            type="button"
                            :disabled="checkout.processing || plan.exceeded.length > 0"
                            @click="choose(plan)"
                        >
                            Kies {{ plan.name }}
                        </AppButton>
                    </div>
                </li>
            </ul>
            <p class="mt-3 text-xs text-slate-500">
                Je betaalt veilig via Mollie (Bancontact, kaart of SEPA-domiciliëring). HomeFlow bewaart geen kaart- of
                bankgegevens. Opzeggen kan altijd, tot het einde van de betaalde periode.
            </p>
        </section>

        <section v-if="payments.length" class="mt-8 max-w-3xl">
            <h2 class="mb-3 font-semibold">Betalingen</h2>
            <ul class="divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white text-sm">
                <li
                    v-for="payment in payments"
                    :key="payment.id"
                    class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3"
                >
                    <span class="w-32 text-slate-600">{{ date.format(new Date(payment.date)) }}</span>
                    <span class="flex-1">{{ payment.planName }}</span>
                    <span>{{ money(payment.amountCents, payment.currency) }}</span>
                    <span
                        class="rounded px-2 py-0.5 text-xs"
                        :class="payment.status === 'paid' ? 'bg-teal-50 text-teal-800' : 'bg-slate-100 text-slate-700'"
                    >
                        {{ payment.statusLabel }}
                    </span>
                </li>
            </ul>
        </section>

        <section class="mt-8 max-w-3xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="font-semibold">Gegevens exporteren</h2>
            <p class="mt-1 text-sm text-slate-600">
                Download je klanten, gedeelde woningen, installaties en werkorders als CSV-bestanden in een ZIP. Dit kan
                altijd, ook na opzeggen. Documenten zitten er niet in. Woningdossiers blijven bij de eigenaars.
            </p>
            <a
                href="/organization/billing/export"
                class="mt-4 inline-flex rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
            >
                Export downloaden
            </a>
        </section>
    </AppLayout>
</template>
