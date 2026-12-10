<script setup lang="ts">
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import type { Option } from '@/types';
import type { InertiaForm } from '@inertiajs/vue3';

export interface PropertyFormData {
    name: string;
    property_type: string;
    construction_year: string;
    living_area_m2: string;
    street: string;
    house_number: string;
    unit: string;
    postal_code: string;
    city: string;
    country_code: string;
}

defineProps<{
    typeOptions: Option[];
    countryOptions: Option[];
}>();

const form = defineModel<InertiaForm<PropertyFormData>>('form', { required: true });

const postalHints: Record<string, string> = {
    BE: 'Bijvoorbeeld 9000',
    NL: 'Bijvoorbeeld 1234 AB',
    LU: 'Bijvoorbeeld 1234',
};
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-6">
        <TextInput
            id="name"
            v-model="form.name"
            class="sm:col-span-4"
            label="Naam van de woning"
            hint="Bijvoorbeeld 'Ons huis' of 'Appartement zee'."
            required
            :error="form.errors.name"
        />
        <SelectInput
            id="property_type"
            v-model="form.property_type"
            class="sm:col-span-2"
            label="Type"
            :options="typeOptions"
            :error="form.errors.property_type"
        />
        <SelectInput
            id="country_code"
            v-model="form.country_code"
            class="sm:col-span-2"
            label="Land"
            :options="countryOptions"
            :error="form.errors.country_code"
        />
        <TextInput
            id="street"
            v-model="form.street"
            class="sm:col-span-4"
            label="Straat"
            autocomplete="address-line1"
            required
            :error="form.errors.street"
        />
        <TextInput
            id="house_number"
            v-model="form.house_number"
            class="sm:col-span-2"
            label="Nummer"
            required
            :error="form.errors.house_number"
        />
        <TextInput id="unit" v-model="form.unit" class="sm:col-span-2" label="Bus" :error="form.errors.unit" />
        <TextInput
            id="postal_code"
            v-model="form.postal_code"
            class="sm:col-span-2"
            label="Postcode"
            autocomplete="postal-code"
            :hint="postalHints[form.country_code]"
            required
            :error="form.errors.postal_code"
        />
        <TextInput
            id="city"
            v-model="form.city"
            class="sm:col-span-6"
            label="Gemeente"
            autocomplete="address-level2"
            required
            :error="form.errors.city"
        />
        <TextInput
            id="construction_year"
            v-model="form.construction_year"
            class="sm:col-span-3"
            type="number"
            label="Bouwjaar (optioneel)"
            :error="form.errors.construction_year"
        />
        <TextInput
            id="living_area_m2"
            v-model="form.living_area_m2"
            class="sm:col-span-3"
            type="number"
            label="Bewoonbare oppervlakte in m² (optioneel)"
            :error="form.errors.living_area_m2"
        />
    </div>
</template>
