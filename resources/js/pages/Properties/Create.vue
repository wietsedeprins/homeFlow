<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import PropertyFields, { type PropertyFormData } from '@/components/PropertyFields.vue';
import SelectInput from '@/components/SelectInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option } from '@/types';
import { useForm } from '@inertiajs/vue3';

const props = defineProps<{
    typeOptions: Option[];
    countryOptions: Option[];
    /** Name of the current organization when the user may register properties for it. */
    organization: string | null;
    customers: Option[];
    preselectedCustomer: string | null;
}>();

const form = useForm<PropertyFormData & { register_as: 'owner' | 'organization'; customer_id: string }>({
    name: '',
    property_type: 'house',
    construction_year: '',
    living_area_m2: '',
    street: '',
    house_number: '',
    unit: '',
    postal_code: '',
    city: '',
    country_code: 'BE',
    register_as: props.preselectedCustomer ? 'organization' : 'owner',
    customer_id: props.preselectedCustomer ?? '',
});

const customerOptions: Option[] = [{ value: '', label: 'Geen klant koppelen' }, ...props.customers];

function submit(): void {
    form.transform((data) => ({
        ...data,
        customer_id: data.register_as === 'organization' ? data.customer_id : '',
    })).post('/properties');
}
</script>

<template>
    <AppLayout title="Woning toevoegen">
        <form class="max-w-2xl space-y-6 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <fieldset v-if="organization" class="space-y-2">
                <legend class="text-sm font-medium text-slate-700">Voor wie registreer je deze woning?</legend>
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="form.register_as" type="radio" value="owner" class="mt-1" />
                    <span>Voor mezelf: ik ben de eigenaar.</span>
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input v-model="form.register_as" type="radio" value="organization" class="mt-1" />
                    <span>
                        Voor een klant van {{ organization }}. De woning heeft nog geen eigenaar;
                        {{ organization }} krijgt bewerkrechten en nodigt daarna de eigenaar uit.
                    </span>
                </label>
                <p v-if="form.errors.register_as" class="text-sm text-red-600">{{ form.errors.register_as }}</p>
            </fieldset>
            <p v-if="form.register_as === 'owner'" class="text-sm text-slate-600">
                Je wordt eigenaar van deze woning in HomeFlow. HomeFlow controleert geen eigendomsakte: je bevestigt
                zelf dat je de woning beheert.
            </p>
            <SelectInput
                v-else-if="customers.length > 0"
                id="customer_id"
                v-model="form.customer_id"
                label="Klant (optioneel)"
                :options="customerOptions"
                :error="form.errors.customer_id"
            />
            <PropertyFields v-model:form="form" :type-options="typeOptions" :country-options="countryOptions" />
            <AppButton :disabled="form.processing">Woning toevoegen</AppButton>
        </form>
    </AppLayout>
</template>
