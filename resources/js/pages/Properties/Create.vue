<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import PropertyFields, { type PropertyFormData } from '@/components/PropertyFields.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

const form = useForm<PropertyFormData>({
    name: '',
    street: '',
    house_number: '',
    unit: '',
    postal_code: '',
    city: '',
    country_code: 'BE',
});

function submit(): void {
    form.post('/properties');
}
</script>

<template>
    <AppLayout title="Woning toevoegen">
        <form class="max-w-2xl space-y-4 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <p class="text-sm text-slate-600">
                Je wordt eigenaar van deze woning in HomeFlow. HomeFlow controleert geen eigendomsakte: je bevestigt
                zelf dat je de woning beheert.
            </p>
            <PropertyFields v-model:form="form" />
            <AppButton :disabled="form.processing">Woning toevoegen</AppButton>
        </form>
    </AppLayout>
</template>
