<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import DocumentList from '@/components/DocumentList.vue';
import MaintenanceTaskList from '@/components/MaintenanceTaskList.vue';
import WorkOrderList from '@/components/WorkOrderList.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DocumentSummary, MaintenanceTaskSummary, WorkOrderSummary } from '@/types';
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
    maintenanceTasks: MaintenanceTaskSummary[];
    workOrders: WorkOrderSummary[];
    qrCode: { image: string; url: string; createdAt: string; scanCount: number; lastScannedAt: string | null } | null;
    can: {
        createMaintenancePlan: boolean;
        createWorkOrder: boolean;
        manageQrCode: boolean;
        issueQrCode: boolean;
        createDocument: boolean;
        update: boolean;
        archive: boolean;
        restore: boolean;
    };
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

function issueQrCode(): void {
    if (!props.qrCode || window.confirm('Een nieuwe QR-code maken? De huidige sticker werkt daarna niet meer.')) {
        router.post(`${base}/qr-code`, {}, { preserveScroll: true });
    }
}

function revokeQrCode(): void {
    if (window.confirm('De QR-code intrekken? Wie de sticker scant, ziet daarna "niet meer geldig".')) {
        router.delete(`${base}/qr-code`, { preserveScroll: true });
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
            <Link :href="`/properties/${property.id}?tab=assets`" class="underline">{{ property.name }}</Link>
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

        <section v-if="can.manageQrCode" class="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="font-semibold">QR-code</h2>
            <template v-if="qrCode">
                <div class="mt-4 flex flex-col gap-6 sm:flex-row sm:items-start">
                    <img
                        :src="qrCode.image"
                        alt="QR-code van deze installatie"
                        class="h-40 w-40 shrink-0 rounded border border-slate-200"
                    />
                    <div class="min-w-0 flex-1 space-y-3 text-sm">
                        <p class="text-slate-600">
                            Wie de code scant, ziet zonder aanmelden alleen dat dit een HomeFlow-installatie is en de
                            categorie. De rest vraagt aanmelden en toegang tot de woning.
                        </p>
                        <p class="text-slate-700">
                            Aangemaakt op {{ date.format(new Date(qrCode.createdAt)) }} · {{ qrCode.scanCount }}
                            {{ qrCode.scanCount === 1 ? 'scan' : 'scans'
                            }}<template v-if="qrCode.lastScannedAt">
                                · laatst op {{ date.format(new Date(qrCode.lastScannedAt)) }}</template
                            >
                        </p>
                        <div class="flex flex-wrap gap-3">
                            <a
                                :href="`${base}/qr-code/print`"
                                class="rounded-md bg-teal-700 px-4 py-2 font-semibold text-white hover:bg-teal-800"
                                >Afdrukken</a
                            >
                            <a
                                :href="`${base}/qr-code.svg`"
                                class="rounded-md border border-slate-300 px-4 py-2 font-semibold text-slate-800 hover:bg-slate-50"
                                >Download SVG</a
                            >
                            <a
                                :href="qrCode.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="self-center text-teal-800 underline"
                                >Scanpagina bekijken</a
                            >
                        </div>
                        <div class="flex flex-wrap gap-3 border-t border-slate-200 pt-3">
                            <AppButton v-if="can.issueQrCode" type="button" variant="secondary" @click="issueQrCode"
                                >Vernieuwen</AppButton
                            >
                            <AppButton type="button" variant="danger" @click="revokeQrCode">Intrekken</AppButton>
                        </div>
                    </div>
                </div>
            </template>
            <template v-else>
                <p class="mt-1 text-sm text-slate-600">
                    Kleef een QR-code op het toestel. Een technicus of nieuwe bewoner vindt zo snel de juiste
                    installatie terug; zonder aanmelden ziet niemand privégegevens.
                </p>
                <AppButton v-if="can.issueQrCode" type="button" class="mt-4" @click="issueQrCode"
                    >QR-code aanmaken</AppButton
                >
            </template>
        </section>

        <section class="mt-8 max-w-2xl">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Onderhoud</h2>
                <Link
                    v-if="can.createMaintenancePlan"
                    :href="`/properties/${property.id}/maintenance-plans/create?asset=${asset.id}`"
                    class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Onderhoud plannen
                </Link>
            </div>
            <MaintenanceTaskList
                :property-id="property.id"
                :tasks="maintenanceTasks"
                empty-text="Er is geen onderhoud gepland voor deze installatie."
            />
        </section>

        <section v-if="workOrders.length > 0 || can.createWorkOrder" class="mt-8 max-w-2xl">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Werkorders</h2>
                <Link
                    v-if="can.createWorkOrder"
                    :href="`/properties/${property.id}/work-orders/create?asset=${asset.id}`"
                    class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Werkorder aanmaken
                </Link>
            </div>
            <WorkOrderList :work-orders="workOrders" empty-text="Er zijn geen werkorders voor deze installatie." />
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
