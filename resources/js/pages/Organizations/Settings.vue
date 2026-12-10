<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    organization: {
        name: string;
        legal_name: string | null;
        vat_number: string | null;
        country_code: string;
    };
    canUpdate: boolean;
}>();

const page = usePage();
const current = computed(() => page.props.currentOrganization);

const form = useForm({
    name: props.organization.name,
    legal_name: props.organization.legal_name ?? '',
    vat_number: props.organization.vat_number ?? '',
});

function submit(): void {
    form.put('/organization/settings', { preserveScroll: true });
}

function leave(): void {
    if (window.confirm(`Wil je ${current.value?.name} echt verlaten? Je verliest meteen de toegang.`)) {
        router.post('/organization/leave');
    }
}
</script>

<template>
    <AppLayout title="Organisatie">
        <form class="max-w-xl space-y-4 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="submit">
            <fieldset :disabled="!canUpdate" class="space-y-4">
                <TextInput id="name" v-model="form.name" label="Naam" required :error="form.errors.name" />
                <TextInput
                    id="legal_name"
                    v-model="form.legal_name"
                    label="Juridische naam"
                    :error="form.errors.legal_name"
                />
                <TextInput
                    id="vat_number"
                    v-model="form.vat_number"
                    label="Btw-nummer"
                    hint="Bijvoorbeeld BE0123456789"
                    :error="form.errors.vat_number"
                />
            </fieldset>
            <AppButton v-if="canUpdate" :disabled="form.processing">Opslaan</AppButton>
            <p v-else class="text-sm text-slate-600">Alleen een eigenaar of beheerder kan deze gegevens wijzigen.</p>
        </form>

        <section class="mt-8 max-w-xl rounded-lg border border-red-200 bg-white p-6">
            <h2 class="font-semibold">Organisatie verlaten</h2>
            <p class="mt-1 text-sm text-slate-600">
                Je verliest meteen de toegang. Ben je de laatste eigenaar, maak dan eerst iemand anders eigenaar.
            </p>
            <AppButton type="button" variant="danger" class="mt-4" @click="leave">Organisatie verlaten</AppButton>
            <p v-if="page.props.errors.member" class="mt-2 text-sm text-red-600">{{ page.props.errors.member }}</p>
        </section>
    </AppLayout>
</template>
