<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DocumentSummary } from '@/types';
import { Link, router } from '@inertiajs/vue3';

const props = defineProps<{
    property: { id: string; name: string; isArchived: boolean };
    document: DocumentSummary & {
        originalFilename: string;
        uploadedBy: string;
        asset: { id: string; name: string; isArchived: boolean } | null;
        maintenanceTask: { id: string; title: string } | null;
        archivedAt: string | null;
    };
    can: { update: boolean; archive: boolean; restore: boolean; purge: boolean };
}>();

const base = `/properties/${props.property.id}/documents/${props.document.id}`;
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function formatDate(value: string | null): string {
    return value ? date.format(new Date(`${value}T12:00:00`)) : '—';
}

function fileSize(bytes: number): string {
    return bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} kB`
        : `${(bytes / (1024 * 1024)).toLocaleString('nl-BE', { maximumFractionDigits: 1 })} MB`;
}

function archive(): void {
    if (window.confirm(`${props.document.title} archiveren? Je kan het later herstellen.`)) {
        router.post(`${base}/archive`, {}, { preserveScroll: true });
    }
}

function restore(): void {
    router.post(`${base}/restore`, {}, { preserveScroll: true });
}

function purge(): void {
    if (
        window.confirm(
            `${props.document.title} definitief verwijderen? Het bestand wordt gewist en kan niet worden teruggehaald.`,
        )
    ) {
        router.delete(base);
    }
}
</script>

<template>
    <AppLayout :title="document.title">
        <p class="-mt-4 mb-6 text-slate-600">
            {{ document.typeLabel }} ·
            <Link :href="`/properties/${property.id}?tab=documents`" class="underline">{{ property.name }}</Link>
        </p>

        <div
            v-if="document.isArchived"
            role="status"
            class="mb-6 flex flex-col gap-3 rounded-md bg-slate-100 px-4 py-3 text-sm text-slate-800 sm:flex-row sm:items-center"
        >
            <p class="flex-1">
                Dit document is gearchiveerd<template v-if="document.archivedAt">
                    op {{ date.format(new Date(document.archivedAt)) }}</template
                >. Het bestand blijft bewaard.
            </p>
            <AppButton v-if="can.restore" type="button" variant="secondary" @click="restore">Herstellen</AppButton>
        </div>

        <div class="grid max-w-4xl gap-6 lg:grid-cols-[1fr_18rem]">
            <section class="rounded-lg border border-slate-200 bg-white p-6">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Gegevens</h2>
                    <Link v-if="can.update" :href="`${base}/edit`" class="text-sm font-medium text-teal-800 underline">
                        Bewerken
                    </Link>
                </div>
                <dl class="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
                    <dt class="text-slate-600">Soort</dt>
                    <dd>{{ document.typeLabel }}</dd>
                    <dt class="text-slate-600">Datum</dt>
                    <dd>{{ formatDate(document.documentDate) }}</dd>
                    <dt class="text-slate-600">Installatie</dt>
                    <dd>
                        <Link
                            v-if="document.asset"
                            :href="`/properties/${property.id}/assets/${document.asset.id}`"
                            class="underline"
                            >{{ document.asset.name }}</Link
                        >
                        <template v-else>Hele woning</template>
                    </dd>
                    <template v-if="document.maintenanceTask">
                        <dt class="text-slate-600">Onderhoud</dt>
                        <dd>
                            <Link
                                :href="`/properties/${property.id}/maintenance-tasks/${document.maintenanceTask.id}`"
                                class="underline"
                                >{{ document.maintenanceTask.title }}</Link
                            >
                        </dd>
                    </template>
                    <dt class="text-slate-600">Zichtbaar voor</dt>
                    <dd>{{ document.visibilityLabel }}</dd>
                    <dt class="text-slate-600">Bestand</dt>
                    <dd class="break-all">{{ document.originalFilename }} ({{ fileSize(document.sizeBytes) }})</dd>
                    <dt class="text-slate-600">Opgeladen</dt>
                    <dd>{{ date.format(new Date(document.uploadedAt)) }} door {{ document.uploadedBy }}</dd>
                </dl>
            </section>

            <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="font-semibold">Bekijken</h2>
                <img
                    v-if="document.isImage && document.isPreviewable"
                    :src="`${base}/preview`"
                    :alt="document.title"
                    class="max-h-72 w-full rounded border border-slate-200 object-contain"
                />
                <a
                    v-if="document.isPreviewable && !document.isImage"
                    :href="`${base}/preview`"
                    target="_blank"
                    rel="noopener"
                    class="block rounded-md border border-slate-300 px-4 py-2 text-center text-sm font-semibold text-slate-800 hover:bg-slate-50"
                    >Openen in nieuw tabblad</a
                >
                <p
                    v-if="document.scanStatus === 'pending'"
                    role="status"
                    class="rounded-md bg-slate-100 px-3 py-2 text-sm text-slate-700"
                >
                    We controleren dit bestand op malware. Dat duurt meestal minder dan een minuut; vernieuw de pagina
                    straks.
                </p>
                <p
                    v-else-if="document.scanStatus === 'infected'"
                    role="alert"
                    class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-900"
                >
                    In dit bestand is malware gevonden. We hebben het bestand verwijderd; niemand kan het openen.
                </p>
                <p
                    v-else-if="document.scanStatus === 'failed'"
                    role="alert"
                    class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900"
                >
                    De malwarecontrole van dit bestand is mislukt. Het blijft geblokkeerd tot een nieuwe controle lukt.
                </p>
                <p v-else-if="!document.isPreviewable" class="text-sm text-slate-600">
                    Voor dit bestandstype is geen voorbeeld beschikbaar. Download het om het te bekijken.
                </p>
                <a
                    v-if="document.isAvailable"
                    :href="`${base}/download`"
                    class="block rounded-md bg-teal-700 px-4 py-2 text-center text-sm font-semibold text-white hover:bg-teal-800"
                    >Downloaden</a
                >
            </section>
        </div>

        <section v-if="can.archive" class="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="font-semibold">Archiveren</h2>
            <p class="mt-1 text-sm text-slate-600">
                Zet het document opzij zonder iets te verwijderen; het blijft onderaan de lijst staan. Je kan het later
                herstellen.
            </p>
            <AppButton type="button" variant="secondary" class="mt-4" @click="archive">Document archiveren</AppButton>
        </section>

        <section v-if="can.purge" class="mt-8 max-w-2xl rounded-lg border border-red-200 bg-white p-6">
            <h2 class="font-semibold text-red-800">Definitief verwijderen</h2>
            <p class="mt-1 text-sm text-slate-600">
                Wist het bestand voorgoed. In het logboek blijft bewaard dat het document bestond en wie het
                verwijderde.
            </p>
            <AppButton type="button" variant="danger" class="mt-4" @click="purge">Definitief verwijderen</AppButton>
        </section>
    </AppLayout>
</template>
