<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SelectInput from '@/components/SelectInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option } from '@/types';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    customer: {
        id: string;
        display_name: string;
        company_name: string | null;
        vat_number: string | null;
        email: string | null;
        phone: string | null;
        typeLabel: string;
        address: string | null;
        isArchived: boolean;
        archivedAt: string | null;
    };
    properties: { id: string; name: string; address: string }[];
    linkableProperties: Option[];
    can: { update: boolean; archive: boolean; restore: boolean; createProperty: boolean };
}>();

const base = computed(() => `/customers/${props.customer.id}`);
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

const link = useForm({ property_id: props.linkableProperties[0]?.value ?? '' });

function linkProperty(): void {
    link.post(`${base.value}/properties`, { preserveScroll: true, onSuccess: () => link.reset() });
}

function unlink(propertyId: string, name: string): void {
    if (window.confirm(`Koppeling met ${name} verwijderen? De woning zelf blijft bestaan.`)) {
        router.delete(`${base.value}/properties/${propertyId}`, { preserveScroll: true });
    }
}

function archive(): void {
    if (window.confirm(`${props.customer.display_name} archiveren?`)) {
        router.post(`${base.value}/archive`);
    }
}

function restore(): void {
    router.post(`${base.value}/restore`);
}
</script>

<template>
    <AppLayout :title="customer.display_name">
        <p class="-mt-4 mb-6 text-slate-600">{{ customer.typeLabel }}</p>

        <div
            v-if="customer.isArchived"
            role="status"
            class="mb-6 flex flex-col gap-3 rounded-md bg-slate-100 px-4 py-3 text-sm text-slate-800 sm:flex-row sm:items-center"
        >
            <p class="flex-1">
                Deze klant is gearchiveerd<template v-if="customer.archivedAt">
                    op {{ date.format(new Date(customer.archivedAt)) }}</template
                >.
            </p>
            <AppButton v-if="can.restore" type="button" variant="secondary" @click="restore">Herstellen</AppButton>
        </div>

        <section class="max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Gegevens</h2>
                <Link v-if="can.update" :href="`${base}/edit`" class="text-sm font-medium text-teal-800 underline">
                    Bewerken
                </Link>
            </div>
            <dl class="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
                <template v-if="customer.company_name">
                    <dt class="text-slate-600">Bedrijf</dt>
                    <dd>{{ customer.company_name }}</dd>
                </template>
                <template v-if="customer.vat_number">
                    <dt class="text-slate-600">Btw-nummer</dt>
                    <dd>{{ customer.vat_number }}</dd>
                </template>
                <dt class="text-slate-600">E-mail</dt>
                <dd class="break-all">{{ customer.email ?? '—' }}</dd>
                <dt class="text-slate-600">Telefoon</dt>
                <dd>{{ customer.phone ?? '—' }}</dd>
                <dt class="text-slate-600">Adres</dt>
                <dd>{{ customer.address ?? '—' }}</dd>
            </dl>
        </section>

        <section class="mt-8 max-w-2xl">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Woningen</h2>
                <Link
                    v-if="can.createProperty"
                    :href="`/properties/create?customer=${customer.id}`"
                    class="text-sm font-medium text-teal-800 underline"
                >
                    Nieuwe woning registreren
                </Link>
            </div>
            <p class="mb-3 text-sm text-slate-600">
                Een koppeling is een notitie voor je organisatie: ze geeft geen toegang. Je ziet hier alleen woningen
                waartoe je organisatie toegang heeft.
            </p>
            <p v-if="properties.length === 0" class="text-sm text-slate-600">Er zijn geen woningen gekoppeld.</p>
            <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                <li
                    v-for="property in properties"
                    :key="property.id"
                    class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                >
                    <Link :href="`/properties/${property.id}`" class="min-w-0 flex-1 hover:underline">
                        <span class="block font-medium">{{ property.name }}</span>
                        <span class="block truncate text-sm text-slate-600">{{ property.address }}</span>
                    </Link>
                    <AppButton
                        v-if="can.update"
                        type="button"
                        variant="secondary"
                        @click="unlink(property.id, property.name)"
                    >
                        Ontkoppelen
                    </AppButton>
                </li>
            </ul>

            <form
                v-if="can.update && linkableProperties.length > 0"
                class="mt-4 grid gap-4 rounded-lg border border-slate-200 bg-white p-6 sm:grid-cols-[1fr_auto] sm:items-start"
                @submit.prevent="linkProperty"
            >
                <SelectInput
                    id="property_id"
                    v-model="link.property_id"
                    label="Woning koppelen"
                    :options="linkableProperties"
                    :error="link.errors.property_id"
                />
                <AppButton class="sm:mt-6" :disabled="link.processing || !link.property_id">Koppelen</AppButton>
            </form>
        </section>

        <section v-if="can.archive" class="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="font-semibold">Archiveren</h2>
            <p class="mt-1 text-sm text-slate-600">
                Een gearchiveerde klant verdwijnt uit de lijst, maar blijft bewaard en kan hersteld worden.
            </p>
            <AppButton type="button" variant="secondary" class="mt-4" @click="archive">Klant archiveren</AppButton>
        </section>
    </AppLayout>
</template>
