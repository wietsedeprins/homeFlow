<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { useForm } from '@inertiajs/vue3';

const form = useForm({
    name: '',
    legal_name: '',
    vat_number: '',
});

function submit(): void {
    form.post('/organizations');
}
</script>

<template>
    <AppLayout title="Organisatie aanmaken">
        <form class="max-w-xl space-y-4 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <p class="text-sm text-slate-600">Je wordt automatisch eigenaar van de nieuwe organisatie.</p>
            <TextInput id="name" v-model="form.name" label="Naam" required autofocus :error="form.errors.name" />
            <TextInput
                id="legal_name"
                v-model="form.legal_name"
                label="Juridische naam (optioneel)"
                :error="form.errors.legal_name"
            />
            <TextInput
                id="vat_number"
                v-model="form.vat_number"
                label="Btw-nummer (optioneel)"
                hint="Bijvoorbeeld BE0123456789"
                :error="form.errors.vat_number"
            />
            <AppButton :disabled="form.processing">Organisatie aanmaken</AppButton>
        </form>
    </AppLayout>
</template>
