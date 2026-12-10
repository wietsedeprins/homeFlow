<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

interface CategoryField {
    key: string;
    label: string;
    type: 'text' | 'integer' | 'decimal' | 'select' | 'boolean' | 'date';
    unit: string | null;
    options: string[];
    min: number | null;
    max: number | null;
    required: boolean;
}

interface Category {
    id: string;
    name: string;
    fields: CategoryField[];
}

type FieldValue = string | number | boolean;

const props = defineProps<{
    property: { id: string; name: string };
    asset: {
        id: string;
        asset_category_id: string;
        name: string;
        description: string;
        brand: string;
        model: string;
        serial_number: string;
        installation_date: string;
        warranty_until: string;
        status: string;
        field_values: Record<string, FieldValue>;
    } | null;
    categories: Category[];
    statusOptions: Option[];
}>();

const form = useForm({
    asset_category_id: props.asset?.asset_category_id ?? '',
    name: props.asset?.name ?? '',
    description: props.asset?.description ?? '',
    brand: props.asset?.brand ?? '',
    model: props.asset?.model ?? '',
    serial_number: props.asset?.serial_number ?? '',
    installation_date: props.asset?.installation_date ?? '',
    warranty_until: props.asset?.warranty_until ?? '',
    status: props.asset?.status ?? 'in_use',
    field_values: { ...(props.asset?.field_values ?? {}) } as Record<string, FieldValue>,
});

const categoryOptions = computed<Option[]>(() => [
    { value: '', label: 'Kies een categorie' },
    ...props.categories.map((category) => ({ value: category.id, label: category.name })),
]);

// The form only renders the fields; validation happens on the server.
const fields = computed(
    () => props.categories.find((category) => category.id === form.asset_category_id)?.fields ?? [],
);

const base = `/properties/${props.property.id}/assets`;
const today = new Date().toISOString().slice(0, 10);
const inputClass =
    'mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none';

function fieldError(key: string): string | undefined {
    return (form.errors as Record<string, string | undefined>)[`field_values.${key}`];
}

function submit(): void {
    if (props.asset) {
        form.put(`${base}/${props.asset.id}`);
    } else {
        form.post(base);
    }
}
</script>

<template>
    <AppLayout :title="asset ? 'Installatie bewerken' : 'Installatie toevoegen'">
        <p class="-mt-4 mb-6 text-slate-600">
            <Link :href="`/properties/${property.id}?tab=assets`" class="underline">{{ property.name }}</Link>
        </p>

        <form class="max-w-2xl space-y-6 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-6">
                <SelectInput
                    id="asset_category_id"
                    v-model="form.asset_category_id"
                    class="sm:col-span-3"
                    label="Categorie"
                    :options="categoryOptions"
                    :error="form.errors.asset_category_id"
                />
                <SelectInput
                    id="status"
                    v-model="form.status"
                    class="sm:col-span-3"
                    label="Status"
                    :options="statusOptions"
                    :error="form.errors.status"
                />
                <TextInput
                    id="name"
                    v-model="form.name"
                    class="sm:col-span-6"
                    label="Naam"
                    hint="Bijvoorbeeld 'Warmtepomp' of 'Laadpaal oprit'."
                    required
                    :error="form.errors.name"
                />
                <TextInput
                    id="brand"
                    v-model="form.brand"
                    class="sm:col-span-2"
                    label="Merk"
                    :error="form.errors.brand"
                />
                <TextInput
                    id="model"
                    v-model="form.model"
                    class="sm:col-span-2"
                    label="Model"
                    :error="form.errors.model"
                />
                <TextInput
                    id="serial_number"
                    v-model="form.serial_number"
                    class="sm:col-span-2"
                    label="Serienummer"
                    :error="form.errors.serial_number"
                />
                <div class="sm:col-span-3">
                    <label for="installation_date" class="block text-sm font-medium text-slate-700"
                        >Installatiedatum</label
                    >
                    <input
                        id="installation_date"
                        v-model="form.installation_date"
                        type="date"
                        :max="today"
                        :class="inputClass"
                    />
                    <p v-if="form.errors.installation_date" class="mt-1 text-sm text-red-600">
                        {{ form.errors.installation_date }}
                    </p>
                </div>
                <div class="sm:col-span-3">
                    <label for="warranty_until" class="block text-sm font-medium text-slate-700">Garantie tot</label>
                    <input
                        id="warranty_until"
                        v-model="form.warranty_until"
                        type="date"
                        :min="form.installation_date || undefined"
                        :class="inputClass"
                    />
                    <p v-if="form.errors.warranty_until" class="mt-1 text-sm text-red-600">
                        {{ form.errors.warranty_until }}
                    </p>
                </div>
            </div>

            <fieldset v-if="fields.length > 0" class="grid gap-4 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-semibold text-slate-700">Technische gegevens</legend>
                <div v-for="field in fields" :key="field.key">
                    <template v-if="field.type === 'boolean'">
                        <label class="mt-6 flex items-center gap-2 text-sm text-slate-700">
                            <input
                                :id="`field_${field.key}`"
                                v-model="form.field_values[field.key]"
                                type="checkbox"
                                class="rounded border-slate-300"
                            />
                            {{ field.label }}
                        </label>
                    </template>
                    <template v-else>
                        <label :for="`field_${field.key}`" class="block text-sm font-medium text-slate-700">
                            {{ field.label }}<template v-if="field.unit"> ({{ field.unit }})</template>
                            <span v-if="!field.required" class="font-normal text-slate-500"> · optioneel</span>
                        </label>
                        <select
                            v-if="field.type === 'select'"
                            :id="`field_${field.key}`"
                            v-model="form.field_values[field.key]"
                            :class="inputClass"
                        >
                            <option value="">—</option>
                            <option v-for="option in field.options" :key="option" :value="option">{{ option }}</option>
                        </select>
                        <input
                            v-else
                            :id="`field_${field.key}`"
                            v-model="form.field_values[field.key]"
                            :type="field.type === 'date' ? 'date' : field.type === 'text' ? 'text' : 'number'"
                            :step="field.type === 'decimal' ? '0.01' : field.type === 'integer' ? '1' : undefined"
                            :min="field.min ?? undefined"
                            :max="field.max ?? undefined"
                            :required="field.required"
                            :class="inputClass"
                        />
                    </template>
                    <p v-if="fieldError(field.key)" class="mt-1 text-sm text-red-600">{{ fieldError(field.key) }}</p>
                </div>
            </fieldset>

            <div>
                <label for="description" class="block text-sm font-medium text-slate-700">Opmerkingen</label>
                <textarea id="description" v-model="form.description" rows="3" maxlength="5000" :class="inputClass" />
                <p v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</p>
            </div>

            <div class="flex items-center gap-3">
                <AppButton :disabled="form.processing">{{ asset ? 'Opslaan' : 'Installatie toevoegen' }}</AppButton>
                <Link
                    :href="asset ? `${base}/${asset.id}` : `/properties/${property.id}?tab=assets`"
                    class="text-sm text-slate-600 underline"
                >
                    Annuleren
                </Link>
            </div>
        </form>
    </AppLayout>
</template>
