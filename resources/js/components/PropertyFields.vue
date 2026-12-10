<script setup lang="ts">
import TextInput from '@/components/TextInput.vue';
import type { InertiaForm } from '@inertiajs/vue3';

export interface PropertyFormData {
    name: string;
    street: string;
    house_number: string;
    unit: string;
    postal_code: string;
    city: string;
    country_code: string;
}

const form = defineModel<InertiaForm<PropertyFormData>>('form', { required: true });
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-6">
        <TextInput
            id="name"
            v-model="form.name"
            class="sm:col-span-6"
            label="Naam van de woning"
            hint="Bijvoorbeeld 'Ons huis' of 'Appartement zee'."
            required
            :error="form.errors.name"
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
            class="sm:col-span-1"
            label="Nummer"
            required
            :error="form.errors.house_number"
        />
        <TextInput id="unit" v-model="form.unit" class="sm:col-span-1" label="Bus" :error="form.errors.unit" />
        <TextInput
            id="postal_code"
            v-model="form.postal_code"
            class="sm:col-span-2"
            label="Postcode"
            autocomplete="postal-code"
            required
            :error="form.errors.postal_code"
        />
        <TextInput
            id="city"
            v-model="form.city"
            class="sm:col-span-4"
            label="Gemeente"
            autocomplete="address-level2"
            required
            :error="form.errors.city"
        />
    </div>
</template>
