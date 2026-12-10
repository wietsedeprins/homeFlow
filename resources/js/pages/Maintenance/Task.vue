<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import DocumentList from '@/components/DocumentList.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DocumentSummary, MaintenanceTaskSummary } from '@/types';
import { Link, router, useForm } from '@inertiajs/vue3';

const props = defineProps<{
    property: { id: string; name: string };
    task: MaintenanceTaskSummary & {
        notes: string | null;
        completedBy: string | null;
        plan: {
            id: string;
            frequency: string;
            nextDueOn: string | null;
            asset: { id: string; name: string } | null;
        };
    };
    documents: DocumentSummary[];
    can: { complete: boolean; cancel: boolean; attachDocument: boolean };
}>();

const base = `/properties/${props.property.id}/maintenance-tasks/${props.task.id}`;
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });
const today = new Date().toISOString().slice(0, 10);
const form = useForm({ completed_on: today, notes: '' });
const inputClass =
    'mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none';

function formatDate(value: string | null): string {
    return value ? date.format(new Date(`${value}T12:00:00`)) : '—';
}

function complete(): void {
    form.post(`${base}/complete`, { preserveScroll: true });
}

function cancel(): void {
    if (window.confirm('Deze taak annuleren? De volgende datum wordt berekend vanaf de geplande datum.')) {
        router.post(`${base}/cancel`, {}, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout :title="task.title">
        <p class="-mt-4 mb-6 text-slate-600">
            Onderhoud ·
            <Link :href="`/properties/${property.id}?tab=maintenance`" class="underline">{{ property.name }}</Link>
        </p>

        <section class="max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <dl class="grid gap-2 text-sm sm:grid-cols-[12rem_1fr]">
                <dt class="text-slate-600">Status</dt>
                <dd>
                    <span v-if="task.isOverdue" class="rounded bg-red-100 px-1.5 py-0.5 text-red-800">Te laat</span>
                    <span v-else>{{ task.statusLabel }}</span>
                </dd>
                <dt class="text-slate-600">Gepland op</dt>
                <dd>{{ formatDate(task.dueOn) }}</dd>
                <template v-if="task.status === 'completed'">
                    <dt class="text-slate-600">Uitgevoerd op</dt>
                    <dd>
                        {{ formatDate(task.completedOn)
                        }}<template v-if="task.completedBy"> door {{ task.completedBy }}</template>
                    </dd>
                </template>
                <dt class="text-slate-600">Plan</dt>
                <dd>
                    <Link :href="`/properties/${property.id}/maintenance-plans/${task.plan.id}`" class="underline">{{
                        task.plan.frequency
                    }}</Link>
                    <template v-if="task.plan.nextDueOn"> · volgende {{ formatDate(task.plan.nextDueOn) }}</template>
                </dd>
                <dt class="text-slate-600">Installatie</dt>
                <dd>
                    <Link
                        v-if="task.plan.asset"
                        :href="`/properties/${property.id}/assets/${task.plan.asset.id}`"
                        class="underline"
                        >{{ task.plan.asset.name }}</Link
                    >
                    <template v-else>Hele woning</template>
                </dd>
            </dl>
            <p v-if="task.notes" class="mt-4 text-sm whitespace-pre-line text-slate-700">{{ task.notes }}</p>
        </section>

        <form
            v-if="can.complete"
            class="mt-8 max-w-2xl space-y-4 rounded-lg border border-slate-200 bg-white p-6"
            @submit.prevent="complete"
        >
            <h2 class="font-semibold">Als uitgevoerd markeren</h2>
            <div>
                <label for="completed_on" class="block text-sm font-medium text-slate-700">Uitgevoerd op</label>
                <input
                    id="completed_on"
                    v-model="form.completed_on"
                    type="date"
                    :max="today"
                    required
                    :class="inputClass"
                />
                <p v-if="form.errors.completed_on" class="mt-1 text-sm text-red-600">{{ form.errors.completed_on }}</p>
            </div>
            <div>
                <label for="notes" class="block text-sm font-medium text-slate-700">
                    Notities <span class="font-normal text-slate-500">· optioneel</span>
                </label>
                <textarea id="notes" v-model="form.notes" rows="3" :class="inputClass" />
                <p v-if="form.errors.notes" class="mt-1 text-sm text-red-600">{{ form.errors.notes }}</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <AppButton :disabled="form.processing">Uitgevoerd</AppButton>
                <AppButton v-if="can.cancel" type="button" variant="secondary" @click="cancel">Annuleren</AppButton>
            </div>
        </form>

        <section class="mt-8 max-w-2xl">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Documenten</h2>
                <Link
                    v-if="can.attachDocument"
                    :href="`/properties/${property.id}/documents/create?task=${task.id}`"
                    class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                    >Document toevoegen</Link
                >
            </div>
            <DocumentList
                :property-id="property.id"
                :documents="documents"
                empty-text="Nog geen documenten, zoals een factuur of keuringsverslag."
            />
        </section>
    </AppLayout>
</template>
