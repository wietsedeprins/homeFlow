<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import MaintenanceTaskList from '@/components/MaintenanceTaskList.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { MaintenanceTaskSummary } from '@/types';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps<{
    property: { id: string; name: string };
    plan: {
        id: string;
        title: string;
        description: string | null;
        frequency: string;
        nextDueOn: string | null;
        isActive: boolean;
        stoppedAt: string | null;
        asset: { id: string; name: string } | null;
    };
    tasks: MaintenanceTaskSummary[];
    can: { update: boolean; stop: boolean };
}>();

const base = `/properties/${props.property.id}/maintenance-plans/${props.plan.id}`;
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function stop(): void {
    if (window.confirm(`${props.plan.title} stopzetten? Er worden geen nieuwe taken meer aangemaakt.`)) {
        router.post(`${base}/stop`, {}, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout :title="plan.title">
        <p class="-mt-4 mb-6 text-slate-600">
            Onderhoudsplan ·
            <Link :href="`/properties/${property.id}?tab=maintenance`" class="underline">{{ property.name }}</Link>
        </p>

        <div v-if="!plan.isActive" role="status" class="mb-6 rounded-md bg-slate-100 px-4 py-3 text-sm text-slate-800">
            {{ plan.stoppedAt ? 'Dit plan is stopgezet.' : 'Dit eenmalige onderhoud is afgerond.' }} De historiek blijft
            bewaard.
        </div>

        <section class="max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Plan</h2>
                <Link v-if="can.update" :href="`${base}/edit`" class="text-sm font-medium text-teal-800 underline"
                    >Bewerken</Link
                >
            </div>
            <dl class="grid gap-2 text-sm sm:grid-cols-[12rem_1fr]">
                <dt class="text-slate-600">Herhaling</dt>
                <dd>{{ plan.frequency }}</dd>
                <dt class="text-slate-600">Volgende onderhoud</dt>
                <dd>{{ plan.nextDueOn ? date.format(new Date(`${plan.nextDueOn}T12:00:00`)) : '—' }}</dd>
                <dt class="text-slate-600">Installatie</dt>
                <dd>
                    <Link
                        v-if="plan.asset"
                        :href="`/properties/${property.id}/assets/${plan.asset.id}`"
                        class="underline"
                        >{{ plan.asset.name }}</Link
                    >
                    <template v-else>Hele woning</template>
                </dd>
            </dl>
            <p v-if="plan.description" class="mt-4 text-sm whitespace-pre-line text-slate-700">
                {{ plan.description }}
            </p>
        </section>

        <section class="mt-8 max-w-2xl">
            <h2 class="mb-3 font-semibold">Taken</h2>
            <MaintenanceTaskList :property-id="property.id" :tasks="tasks" empty-text="Nog geen taken." />
        </section>

        <section v-if="can.stop" class="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="font-semibold">Stopzetten</h2>
            <p class="mt-1 text-sm text-slate-600">
                Bijvoorbeeld als het toestel vervangen is. De open taak wordt geannuleerd; uitgevoerde taken blijven
                bewaard.
            </p>
            <AppButton type="button" variant="secondary" class="mt-4" @click="stop">Plan stopzetten</AppButton>
        </section>
    </AppLayout>
</template>
