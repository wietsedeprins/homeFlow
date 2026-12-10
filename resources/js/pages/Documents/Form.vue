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
    document: {
        id: string;
        title: string;
        document_type: string;
        document_date: string;
        visibility: string;
        asset_id: string;
    } | null;
    defaultAssetId: string | null;
    maintenanceTask: { id: string; title: string; dueOn: string } | null;
    typeOptions: Option[];
    visibilityOptions: Option[];
    assetOptions: Option[];
    accept: string;
    allowedTypes: string;
    maxMb: number;
    isOwner: boolean;
}>();

const form = useForm({
    file: null as File | null,
    title: props.document?.title ?? '',
    document_type: props.document?.document_type ?? 'other',
    document_date: props.document?.document_date ?? '',
    visibility: props.document?.visibility ?? 'all',
    maintenance_task_id: props.maintenanceTask?.id ?? '',
    asset_id:
        props.document?.asset_id ??
        (props.assetOptions.some((option) => option.value === props.defaultAssetId) ? props.defaultAssetId : '') ??
        '',
});

const assetChoices = computed<Option[]>(() => [{ value: '', label: 'Geen (hele woning)' }, ...props.assetOptions]);
const tooLarge = computed(() => form.file !== null && form.file.size > props.maxMb * 1024 * 1024);
const base = `/properties/${props.property.id}/documents`;
const today = new Date().toISOString().slice(0, 10);

function chooseFile(event: Event): void {
    const input = event.target as HTMLInputElement;
    form.file = input.files?.[0] ?? null;
}

function submit(): void {
    if (props.document) {
        form.transform((data) => ({
            title: data.title,
            document_type: data.document_type,
            document_date: data.document_date,
            visibility: data.visibility,
            asset_id: data.asset_id,
        })).put(`${base}/${props.document.id}`);
    } else {
        form.post(base, { forceFormData: true });
    }
}
</script>

<template>
    <AppLayout :title="document ? 'Document bewerken' : 'Document opladen'">
        <p class="-mt-4 mb-6 text-slate-600">
            <Link :href="`/properties/${property.id}?tab=documents`" class="underline">{{ property.name }}</Link>
        </p>

        <form class="max-w-2xl space-y-6 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <p v-if="maintenanceTask" class="rounded-md bg-teal-50 px-3 py-2 text-sm text-teal-900">
                Bij onderhoud: {{ maintenanceTask.title }}
            </p>
            <div v-if="!document">
                <label for="file" class="block text-sm font-medium text-slate-700">Bestand</label>
                <input
                    id="file"
                    type="file"
                    :accept="accept"
                    required
                    aria-describedby="file-hint"
                    class="mt-1 block w-full text-sm text-slate-700 file:mr-4 file:rounded-md file:border-0 file:bg-slate-100 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-slate-800 hover:file:bg-slate-200"
                    @change="chooseFile"
                />
                <p id="file-hint" class="mt-1 text-xs text-slate-500">
                    {{ allowedTypes }}, maximaal {{ maxMb }} MB. Het bestand wordt privé bewaard.
                </p>
                <p v-if="tooLarge" class="mt-1 text-sm text-amber-800">
                    Dit bestand is groter dan {{ maxMb }} MB en zal geweigerd worden.
                </p>
                <p v-if="form.errors.file" class="mt-1 text-sm text-red-600">{{ form.errors.file }}</p>
                <progress
                    v-if="form.progress"
                    :value="form.progress.percentage"
                    max="100"
                    class="mt-2 w-full"
                    aria-label="Voortgang van het opladen"
                />
            </div>

            <div class="grid gap-4 sm:grid-cols-6">
                <TextInput
                    id="title"
                    v-model="form.title"
                    class="sm:col-span-6"
                    label="Titel"
                    :hint="document ? undefined : 'Laat leeg om de bestandsnaam te gebruiken.'"
                    :required="!!document"
                    :error="form.errors.title"
                />
                <SelectInput
                    id="document_type"
                    v-model="form.document_type"
                    class="sm:col-span-3"
                    label="Soort"
                    :options="typeOptions"
                    :error="form.errors.document_type"
                />
                <div class="sm:col-span-3">
                    <label for="document_date" class="block text-sm font-medium text-slate-700">
                        Datum <span class="font-normal text-slate-500">· optioneel</span>
                    </label>
                    <input
                        id="document_date"
                        v-model="form.document_date"
                        type="date"
                        :max="today"
                        class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none"
                    />
                    <p v-if="form.errors.document_date" class="mt-1 text-sm text-red-600">
                        {{ form.errors.document_date }}
                    </p>
                </div>
                <SelectInput
                    v-if="assetOptions.length > 0"
                    id="asset_id"
                    v-model="form.asset_id"
                    class="sm:col-span-6"
                    label="Over installatie"
                    :options="assetChoices"
                    :error="form.errors.asset_id"
                />
            </div>

            <fieldset>
                <legend class="text-sm font-medium text-slate-700">Wie mag dit document zien?</legend>
                <div class="mt-2 space-y-2">
                    <label
                        v-for="option in visibilityOptions"
                        :key="option.value"
                        class="flex items-start gap-2 text-sm text-slate-700"
                    >
                        <input
                            v-model="form.visibility"
                            type="radio"
                            name="visibility"
                            :value="option.value"
                            class="mt-0.5 border-slate-300"
                        />
                        <span>{{ option.label }}</span>
                    </label>
                </div>
                <p class="mt-2 text-xs text-slate-500">
                    "Alleen eigenaars" verbergt het document voor bewoners en bedrijven<template v-if="!isOwner"
                        >, behalve voor jouw organisatie omdat jullie het opladen</template
                    >.
                </p>
                <p v-if="form.errors.visibility" class="mt-1 text-sm text-red-600">{{ form.errors.visibility }}</p>
            </fieldset>

            <div class="flex flex-wrap items-center gap-3">
                <AppButton :disabled="form.processing">{{ document ? 'Opslaan' : 'Opladen' }}</AppButton>
                <Link
                    :href="document ? `${base}/${document.id}` : `/properties/${property.id}?tab=documents`"
                    class="text-sm text-slate-600 underline"
                    >Annuleren</Link
                >
            </div>
        </form>
    </AppLayout>
</template>
