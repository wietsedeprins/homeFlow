<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    property: { id: string; name: string };
    plan: {
        id: string;
        title: string;
        description: string;
        interval_unit: string;
        interval_value: string;
        due_on: string;
        asset_id: string;
    } | null;
    defaultAssetId: string | null;
    unitOptions: Option[];
    assetOptions: Option[];
}>();

const form = useForm({
    title: props.plan?.title ?? '',
    description: props.plan?.description ?? '',
    interval_unit: props.plan?.interval_unit ?? 'year',
    interval_value: props.plan?.interval_value ?? '1',
    due_on: props.plan?.due_on ?? '',
    asset_id:
        props.plan?.asset_id ??
        (props.assetOptions.some((option) => option.value === props.defaultAssetId) ? props.defaultAssetId : '') ??
        '',
});

const assetChoices = computed<Option[]>(() => [{ value: '', label: 'Geen (hele woning)' }, ...props.assetOptions]);
const base = `/properties/${props.property.id}/maintenance-plans`;
const inputClass =
    'mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none';

function submit(): void {
    if (props.plan) {
        form.put(`${base}/${props.plan.id}`);
    } else {
        form.post(base);
    }
}
</script>

<template>
    <AppLayout :title="plan ? 'Onderhoudsplan bewerken' : 'Onderhoud plannen'">
        <p class="-mt-4 mb-6 text-slate-600">
            <Link :href="`/properties/${property.id}?tab=maintenance`" class="underline">{{ property.name }}</Link>
        </p>

        <form class="max-w-2xl space-y-6 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-6">
                <TextInput
                    id="title"
                    v-model="form.title"
                    class="sm:col-span-6"
                    label="Wat moet er gebeuren?"
                    hint="Bijvoorbeeld 'Onderhoud verwarmingsketel' of 'Dakgoten reinigen'."
                    required
                    :error="form.errors.title"
                />
                <SelectInput
                    v-if="assetOptions.length > 0"
                    id="asset_id"
                    v-model="form.asset_id"
                    class="sm:col-span-6"
                    label="Installatie"
                    :options="assetChoices"
                    :error="form.errors.asset_id"
                />
                <SelectInput
                    id="interval_unit"
                    v-model="form.interval_unit"
                    class="sm:col-span-3"
                    label="Herhaling"
                    :options="unitOptions"
                    :error="form.errors.interval_unit"
                />
                <div v-if="form.interval_unit" class="sm:col-span-3">
                    <label for="interval_value" class="block text-sm font-medium text-slate-700">
                        Elke hoeveel {{ form.interval_unit === 'month' ? 'maanden' : 'jaar' }}?
                    </label>
                    <input
                        id="interval_value"
                        v-model="form.interval_value"
                        type="number"
                        min="1"
                        max="120"
                        required
                        :class="inputClass"
                    />
                    <p v-if="form.errors.interval_value" class="mt-1 text-sm text-red-600">
                        {{ form.errors.interval_value }}
                    </p>
                </div>
                <div class="sm:col-span-3">
                    <label for="due_on" class="block text-sm font-medium text-slate-700">
                        {{ plan ? 'Volgende onderhoud' : 'Eerste onderhoud' }}
                    </label>
                    <input id="due_on" v-model="form.due_on" type="date" required :class="inputClass" />
                    <p v-if="form.errors.due_on" class="mt-1 text-sm text-red-600">{{ form.errors.due_on }}</p>
                </div>
                <div class="sm:col-span-6">
                    <label for="description" class="block text-sm font-medium text-slate-700">
                        Toelichting <span class="font-normal text-slate-500">· optioneel</span>
                    </label>
                    <textarea id="description" v-model="form.description" rows="3" :class="inputClass" />
                    <p v-if="form.errors.description" class="mt-1 text-sm text-red-600">
                        {{ form.errors.description }}
                    </p>
                </div>
            </div>

            <p class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
                HomeFlow vult geen wettelijke frequenties in. Kijk zelf na wat voor jouw toestel of woning geldt,
                bijvoorbeeld bij je installateur of in de handleiding.
            </p>
            <p class="text-xs text-slate-500">
                Na uitvoering wordt de volgende datum berekend vanaf de dag van uitvoering. De eigenaars krijgen een
                herinnering per e-mail.
            </p>

            <div class="flex flex-wrap items-center gap-3">
                <AppButton :disabled="form.processing">{{ plan ? 'Opslaan' : 'Onderhoud plannen' }}</AppButton>
                <Link
                    :href="plan ? `${base}/${plan.id}` : `/properties/${property.id}?tab=maintenance`"
                    class="text-sm text-slate-600 underline"
                    >Annuleren</Link
                >
            </div>
        </form>
    </AppLayout>
</template>
