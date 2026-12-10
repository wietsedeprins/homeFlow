<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import DocumentList from '@/components/DocumentList.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DocumentSummary } from '@/types';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps<{
    property: { id: string; name: string; isArchived: boolean };
    asset: {
        id: string;
        name: string;
        categoryName: string;
        description: string | null;
        brand: string | null;
        model: string | null;
        serialNumber: string | null;
        installationDate: string | null;
        warrantyUntil: string | null;
        hasValidWarranty: boolean;
        statusLabel: string;
        status: string;
        isArchived: boolean;
        archivedAt: string | null;
        fields: { label: string; value: string }[];
    };
    documents: DocumentSummary[];
    can: { createDocument: boolean; update: boolean; archive: boolean; restore: boolean };
}>();

const base = `/properties/${props.property.id}/assets/${props.asset.id}`;
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function formatDate(value: string | null): string {
    return value ? date.format(new Date(`${value}T12:00:00`)) : '—';
}

function archive(): void {
    if (window.confirm(`${props.asset.name} archiveren? Gebruik dit voor een vervangen of verwijderd toestel.`)) {
        router.post(`${base}/archive`, {}, { preserveScroll: true });
    }
}

function restore(): void {
    router.post(`${base}/restore`, {}, { preserveScroll: true });
}
</script>

<template>
    <AppLayout :title="asset.name">
        <p class="-mt-4 mb-6 text-slate-600">
            {{ asset.categoryName }} ·
            <Link :href="`/properties/${property.id}`" class="underline">{{ property.name }}</Link>
        </p>

        <div
            v-if="asset.isArchived"
            role="status"
            class="mb-6 flex flex-col gap-3 rounded-md bg-slate-100 px-4 py-3 text-sm text-slate-800 sm:flex-row sm:items-center"
        >
            <p class="flex-1">
                Deze installatie is gearchiveerd<template v-if="asset.archivedAt">
                    op {{ date.format(new Date(asset.archivedAt)) }}</template
                >. De gegevens blijven bewaard.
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
            <dl class="grid gap-2 text-sm sm:grid-cols-[12rem_1fr]">
                <dt class="text-slate-600">Status</dt>
                <dd>
                    <span
                        :class="
                            asset.status === 'in_use'
                                ? 'rounded bg-teal-50 px-1.5 py-0.5 text-teal-900'
                                : 'rounded bg-amber-100 px-1.5 py-0.5 text-amber-900'
                        "
                        >{{ asset.statusLabel }}</span
                    >
                </dd>
                <dt class="text-slate-600">Merk en model</dt>
                <dd>{{ [asset.brand, asset.model].filter(Boolean).join(' ') || '—' }}</dd>
                <dt class="text-slate-600">Serienummer</dt>
                <dd class="break-all">{{ asset.serialNumber ?? '—' }}</dd>
                <dt class="text-slate-600">Installatiedatum</dt>
                <dd>{{ formatDate(asset.installationDate) }}</dd>
                <dt class="text-slate-600">Garantie tot</dt>
                <dd>
                    {{ formatDate(asset.warrantyUntil) }}
                    <span v-if="asset.warrantyUntil && asset.hasValidWarranty" class="text-teal-800"> · geldig</span>
                    <span v-else-if="asset.warrantyUntil" class="text-slate-500"> · verlopen</span>
                </dd>
                <template v-for="field in asset.fields" :key="field.label">
                    <dt class="text-slate-600">{{ field.label }}</dt>
                    <dd>{{ field.value }}</dd>
                </template>
            </dl>
            <p v-if="asset.description" class="mt-4 text-sm whitespace-pre-line text-slate-700">
                {{ asset.description }}
            </p>
        </section>

        <section class="mt-8 max-w-2xl">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Documenten</h2>
                <Link
                    v-if="can.createDocument"
                    :href="`/properties/${property.id}/documents/create?asset=${asset.id}`"
                    class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Document opladen
                </Link>
            </div>
            <DocumentList
                :property-id="property.id"
                :documents="documents"
                empty-text="Er zijn nog geen documenten bij deze installatie, zoals een factuur, handleiding of garantiebewijs."
            />
        </section>

        <section v-if="can.archive" class="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="font-semibold">Archiveren</h2>
            <p class="mt-1 text-sm text-slate-600">
                Voor een toestel dat vervangen of verwijderd is. Niets wordt verwijderd en je kan de installatie later
                herstellen. Is het toestel tijdelijk defect, zet dan de status op "Buiten gebruik".
            </p>
            <AppButton type="button" variant="secondary" class="mt-4" @click="archive"
                >Installatie archiveren</AppButton
            >
        </section>
    </AppLayout>
</template>
