<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option } from '@/types';
import { Link, useForm } from '@inertiajs/vue3';

type CustomerFields =
    | 'customer_type'
    | 'display_name'
    | 'company_name'
    | 'vat_number'
    | 'email'
    | 'phone'
    | 'street'
    | 'house_number'
    | 'unit'
    | 'postal_code'
    | 'city'
    | 'country_code';

const props = defineProps<{
    customer: (Record<CustomerFields, string | null> & { id: string }) | null;
    typeOptions: Option[];
    countryOptions: Option[];
}>();

const form = useForm<Record<CustomerFields, string>>({
    customer_type: props.customer?.customer_type ?? 'private',
    display_name: props.customer?.display_name ?? '',
    company_name: props.customer?.company_name ?? '',
    vat_number: props.customer?.vat_number ?? '',
    email: props.customer?.email ?? '',
    phone: props.customer?.phone ?? '',
    street: props.customer?.street ?? '',
    house_number: props.customer?.house_number ?? '',
    unit: props.customer?.unit ?? '',
    postal_code: props.customer?.postal_code ?? '',
    city: props.customer?.city ?? '',
    country_code: props.customer?.country_code ?? 'BE',
});

function submit(): void {
    if (props.customer) {
        form.put(`/customers/${props.customer.id}`);
    } else {
        form.post('/customers');
    }
}
</script>

<template>
    <AppLayout :title="customer ? 'Klant bewerken' : 'Klant toevoegen'">
        <form class="max-w-2xl space-y-6 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <div class="grid gap-4 sm:grid-cols-6">
                <SelectInput
                    id="customer_type"
                    v-model="form.customer_type"
                    class="sm:col-span-2"
                    label="Soort klant"
                    :options="typeOptions"
                    :error="form.errors.customer_type"
                />
                <TextInput
                    id="display_name"
                    v-model="form.display_name"
                    class="sm:col-span-4"
                    :label="form.customer_type === 'business' ? 'Naam contactpersoon of weergavenaam' : 'Naam'"
                    required
                    :error="form.errors.display_name"
                />
                <template v-if="form.customer_type === 'business'">
                    <TextInput
                        id="company_name"
                        v-model="form.company_name"
                        class="sm:col-span-4"
                        label="Bedrijfsnaam"
                        required
                        :error="form.errors.company_name"
                    />
                    <TextInput
                        id="vat_number"
                        v-model="form.vat_number"
                        class="sm:col-span-2"
                        label="Btw-nummer"
                        :error="form.errors.vat_number"
                    />
                </template>
                <TextInput
                    id="email"
                    v-model="form.email"
                    class="sm:col-span-3"
                    type="email"
                    label="E-mailadres"
                    :error="form.errors.email"
                />
                <TextInput
                    id="phone"
                    v-model="form.phone"
                    class="sm:col-span-3"
                    type="tel"
                    label="Telefoon"
                    :error="form.errors.phone"
                />
            </div>

            <fieldset class="grid gap-4 sm:grid-cols-6">
                <legend class="mb-2 text-sm font-semibold text-slate-700 sm:col-span-6">
                    Adres <span class="font-normal text-slate-500">(optioneel, maar volledig)</span>
                </legend>
                <TextInput
                    id="street"
                    v-model="form.street"
                    class="sm:col-span-4"
                    label="Straat"
                    :error="form.errors.street"
                />
                <TextInput
                    id="house_number"
                    v-model="form.house_number"
                    class="sm:col-span-1"
                    label="Nummer"
                    :error="form.errors.house_number"
                />
                <TextInput id="unit" v-model="form.unit" class="sm:col-span-1" label="Bus" :error="form.errors.unit" />
                <TextInput
                    id="postal_code"
                    v-model="form.postal_code"
                    class="sm:col-span-2"
                    label="Postcode"
                    :error="form.errors.postal_code"
                />
                <TextInput
                    id="city"
                    v-model="form.city"
                    class="sm:col-span-2"
                    label="Gemeente"
                    :error="form.errors.city"
                />
                <SelectInput
                    id="country_code"
                    v-model="form.country_code"
                    class="sm:col-span-2"
                    label="Land"
                    :options="countryOptions"
                    :error="form.errors.country_code"
                />
            </fieldset>

            <div class="flex items-center gap-3">
                <AppButton :disabled="form.processing">{{ customer ? 'Opslaan' : 'Klant toevoegen' }}</AppButton>
                <Link
                    :href="customer ? `/customers/${customer.id}` : '/customers'"
                    class="text-sm text-slate-600 underline"
                >
                    Annuleren
                </Link>
            </div>
        </form>
    </AppLayout>
</template>
