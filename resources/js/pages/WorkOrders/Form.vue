<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option, WorkOrderSummary } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    property: { id: string; name: string };
    workOrder: (WorkOrderSummary & { description: string | null; assetId: string | null }) | null;
    defaultAssetId: string | null;
    assets: Option[];
    priorities: Option[];
    members: { id: string; name: string; roleLabel: string }[];
}>();

const form = useForm({
    title: props.workOrder?.title ?? '',
    description: props.workOrder?.description ?? '',
    priority: props.workOrder?.priority ?? 'normal',
    scheduled_on: props.workOrder?.scheduledOn ?? '',
    asset_id:
        props.workOrder?.assetId ??
        (props.assets.some((option) => option.value === props.defaultAssetId) ? props.defaultAssetId : '') ??
        '',
    assigned_to_user_id: '',
});

const assetChoices = computed<Option[]>(() => [{ value: '', label: 'Geen (hele woning)' }, ...props.assets]);
const memberChoices = computed<Option[]>(() => [
    { value: '', label: 'Nog niemand' },
    ...props.members.map((member) => ({ value: member.id, label: `${member.name} (${member.roleLabel})` })),
]);
const inputClass =
    'mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none';
const back = computed(() =>
    props.workOrder ? `/work-orders/${props.workOrder.id}` : `/properties/${props.property.id}`,
);

function submit(): void {
    if (props.workOrder) {
        form.put(`/work-orders/${props.workOrder.id}`);
    } else {
        form.post(`/properties/${props.property.id}/work-orders`);
    }
}
</script>

<template>
    <AppLayout :title="workOrder ? `${workOrder.reference} bewerken` : 'Nieuwe werkorder'">
        <p class="-mt-4 mb-6 text-slate-600">
            <Link :href="`/properties/${property.id}?tab=work-orders`" class="underline">{{ property.name }}</Link>
        </p>

        <form class="max-w-2xl space-y-6 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-6">
                <TextInput
                    id="title"
                    v-model="form.title"
                    class="sm:col-span-6"
                    label="Titel"
                    hint="Bijvoorbeeld 'Storing warmtepomp' of 'Jaarlijks nazicht'."
                    required
                    :error="form.errors.title"
                />
                <div class="sm:col-span-6">
                    <label for="description" class="block text-sm font-medium text-slate-700">
                        Omschrijving <span class="font-normal text-slate-500">· optioneel</span>
                    </label>
                    <textarea id="description" v-model="form.description" rows="4" :class="inputClass" />
                    <p v-if="form.errors.description" class="mt-1 text-sm text-red-600">
                        {{ form.errors.description }}
                    </p>
                </div>
                <SelectInput
                    v-if="assets.length > 0"
                    id="asset_id"
                    v-model="form.asset_id"
                    class="sm:col-span-6"
                    label="Installatie"
                    :options="assetChoices"
                    :error="form.errors.asset_id"
                />
                <SelectInput
                    id="priority"
                    v-model="form.priority"
                    class="sm:col-span-3"
                    label="Prioriteit"
                    :options="priorities"
                    :error="form.errors.priority"
                />
                <div class="sm:col-span-3">
                    <label for="scheduled_on" class="block text-sm font-medium text-slate-700">
                        Gepland op <span class="font-normal text-slate-500">· optioneel</span>
                    </label>
                    <input id="scheduled_on" v-model="form.scheduled_on" type="date" :class="inputClass" />
                    <p v-if="form.errors.scheduled_on" class="mt-1 text-sm text-red-600">
                        {{ form.errors.scheduled_on }}
                    </p>
                </div>
                <SelectInput
                    v-if="!workOrder"
                    id="assigned_to_user_id"
                    v-model="form.assigned_to_user_id"
                    class="sm:col-span-6"
                    label="Toewijzen aan"
                    :options="memberChoices"
                    :error="form.errors.assigned_to_user_id"
                />
            </div>

            <p class="text-sm text-slate-600">
                Een werkorder geeft de technicus alleen toegang tot deze werkorder en de gekoppelde installatie, niet
                tot de rest van de woning.
            </p>

            <div class="flex flex-wrap gap-3">
                <AppButton :disabled="form.processing">{{ workOrder ? 'Opslaan' : 'Werkorder aanmaken' }}</AppButton>
                <Link
                    :href="back"
                    class="rounded-md border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    >Annuleren</Link
                >
            </div>
        </form>
    </AppLayout>
</template>
