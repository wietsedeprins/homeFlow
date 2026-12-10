<script setup lang="ts">
import { appUrl, fetchPlans, type Plan, type PublicPlans } from '@/api';
import { onMounted, ref } from 'vue';

// Prices come from the app's plan records (the same ones it bills with), never from this site.
const data = ref<PublicPlans | null>(null);
const failed = ref(false);

onMounted(async () => {
    try {
        data.value = await fetchPlans();
    } catch {
        failed.value = true;
    }
});

function money(cents: number | null, currency: string): string | null {
    if (cents === null) {
        return null;
    }

    return new Intl.NumberFormat('nl-BE', { style: 'currency', currency, minimumFractionDigits: 0 }).format(
        cents / 100,
    );
}

function limitText(plan: Plan, key: string): string {
    const limit = plan.limits.find((item) => item.key === key);

    if (!limit || limit.value === null) {
        return 'Onbeperkt';
    }

    if (key === 'storage_bytes') {
        return `${Math.round(limit.value / 1024 ** 3)} GB`;
    }

    return String(limit.value);
}
</script>

<template>
    <div>
        <p v-if="!data && !failed" class="text-center text-slate-600" role="status">Prijzen laden…</p>

        <p v-else-if="failed" class="text-center text-slate-700">
            De prijzen kunnen nu niet geladen worden. Je vindt ze ook na het
            <a :href="`${appUrl}/register`" class="font-semibold text-teal-800 underline">aanmaken van een account</a>.
        </p>

        <template v-else-if="data">
            <div class="grid gap-6 md:grid-cols-2">
                <article
                    v-for="plan in data.plans"
                    :key="plan.key"
                    class="flex flex-col rounded-2xl border border-slate-200 bg-white p-8 shadow-sm"
                >
                    <h3 class="text-xl font-bold text-slate-900">{{ plan.name }}</h3>
                    <p v-if="plan.description" class="mt-2 text-slate-600">{{ plan.description }}</p>
                    <p class="mt-6">
                        <span class="text-4xl font-bold text-slate-900">{{
                            money(plan.monthlyPriceCents, plan.currency)
                        }}</span>
                        <span class="text-slate-600"> per maand</span>
                    </p>
                    <p v-if="plan.yearlyPriceCents !== null" class="mt-1 text-sm text-slate-600">
                        of {{ money(plan.yearlyPriceCents, plan.currency) }} per jaar
                    </p>
                    <dl class="mt-6 space-y-2 text-sm">
                        <div
                            v-for="limit in plan.limits"
                            :key="limit.key"
                            class="flex justify-between border-b border-slate-100 pb-2"
                        >
                            <dt class="text-slate-600">{{ limit.label }}</dt>
                            <dd class="font-semibold text-slate-900">{{ limitText(plan, limit.key) }}</dd>
                        </div>
                    </dl>
                    <a
                        :href="data.registerUrl"
                        class="mt-8 rounded-lg bg-teal-700 px-5 py-3 text-center font-semibold text-white hover:bg-teal-800"
                        >{{ data.trialDays }} dagen gratis proberen</a
                    >
                </article>
            </div>
            <p class="mt-6 text-center text-sm text-slate-600">
                Proefperiode van {{ data.trialDays }} dagen, zonder betaalgegevens. Opzeggen kan altijd: je abonnement
                loopt dan tot het einde van de betaalde periode.
                <template v-if="data.priceNote"> {{ data.priceNote }}</template>
            </p>
        </template>
    </div>
</template>
