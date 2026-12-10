<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import DocumentList from '@/components/DocumentList.vue';
import SelectInput from '@/components/SelectInput.vue';
import WorkOrderStatusBadge from '@/components/WorkOrderStatusBadge.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DocumentSummary, Option, WorkOrderSummary } from '@/types';
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    mode: 'company' | 'household';
    workOrder: WorkOrderSummary & {
        description: string | null;
        report: string | null;
        organizationName: string;
        startedAt: string | null;
        completedAt: string | null;
        cancelledAt: string | null;
        createdAt: string;
        assignee: { id: string; name: string } | null;
    };
    property: { id: string; name: string; address: string | null; canOpen: boolean };
    asset: {
        id: string;
        name: string;
        categoryName: string;
        brand: string | null;
        model: string | null;
        serialNumber: string | null;
        installationDate: string | null;
        warrantyUntil: string | null;
        canOpen: boolean;
    } | null;
    documents: DocumentSummary[];
    logs: {
        id: string;
        type: 'created' | 'updated' | 'assigned' | 'unassigned' | 'status' | 'note' | 'document';
        userName: string | null;
        assignedUserName: string | null;
        fromStatus: string | null;
        toStatus: string | null;
        body: string | null;
        changes: string[];
        createdAt: string;
    }[];
    can: {
        update: boolean;
        cancel: boolean;
        start: boolean;
        complete: boolean;
        addNote: boolean;
        attachDocument: boolean;
    };
    members: { id: string; name: string; roleLabel: string }[];
}>();

const base = `/work-orders/${props.workOrder.id}`;
const day = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });
const moment = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium', timeStyle: 'short' });
const inputClass =
    'mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none';

const assignForm = useForm({ assigned_to_user_id: props.workOrder.assignee?.id ?? '' });
const completeForm = useForm({ report: '' });
const noteForm = useForm({ body: '' });
const fileForm = useForm<{ file: File | null; title: string }>({ file: null, title: '' });

const memberChoices = computed<Option[]>(() => [
    { value: '', label: 'Nog niemand' },
    ...props.members.map((member) => ({ value: member.id, label: `${member.name} (${member.roleLabel})` })),
]);

const fieldLabels: Record<string, string> = {
    title: 'titel',
    description: 'omschrijving',
    priority: 'prioriteit',
    scheduled_on: 'datum',
    asset_id: 'installatie',
    status: 'status',
};

function formatDay(value: string | null): string {
    return value ? day.format(new Date(`${value.slice(0, 10)}T12:00:00`)) : '—';
}

function logText(log: (typeof props.logs)[number]): string {
    switch (log.type) {
        case 'created':
            return 'Werkorder aangemaakt';
        case 'updated':
            return `Gewijzigd: ${log.changes.map((field) => fieldLabels[field] ?? field).join(', ')}`;
        case 'assigned':
            return `Toegewezen aan ${log.assignedUserName ?? 'een vroegere medewerker'}`;
        case 'unassigned':
            return `Niet langer toegewezen aan ${log.assignedUserName ?? 'een vroegere medewerker'}`;
        case 'status':
            return `Status: ${log.fromStatus} → ${log.toStatus}`;
        case 'document':
            return 'Foto of document toegevoegd';
        default:
            return log.body ?? '';
    }
}

function assign(): void {
    assignForm.post(`${base}/assign`, { preserveScroll: true });
}

function start(): void {
    router.post(`${base}/start`, {}, { preserveScroll: true });
}

function complete(): void {
    completeForm.post(`${base}/complete`, { preserveScroll: true });
}

function cancel(): void {
    if (window.confirm(`${props.workOrder.reference} annuleren?`)) {
        router.post(`${base}/cancel`, {}, { preserveScroll: true });
    }
}

function addNote(): void {
    noteForm.post(`${base}/notes`, { preserveScroll: true, onSuccess: () => noteForm.reset() });
}

function pickFile(event: Event): void {
    fileForm.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function upload(): void {
    fileForm.post(`${base}/documents`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            fileForm.reset();
            const input = document.getElementById('file') as HTMLInputElement | null;
            if (input) {
                input.value = '';
            }
        },
    });
}
</script>

<template>
    <AppLayout :title="`${workOrder.reference} · ${workOrder.title}`">
        <p class="-mt-4 mb-6 text-slate-600">
            {{ workOrder.organizationName }} ·
            <Link v-if="property.canOpen" :href="`/properties/${property.id}`" class="underline">{{
                property.name
            }}</Link>
            <template v-else>{{ property.name }}</template>
        </p>

        <div class="grid gap-8 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="min-w-0 space-y-8">
                <section class="rounded-lg border border-slate-200 bg-white p-6">
                    <dl class="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
                        <dt class="text-slate-600">Status</dt>
                        <dd><WorkOrderStatusBadge :status="workOrder.status" :label="workOrder.statusLabel" /></dd>
                        <dt class="text-slate-600">Prioriteit</dt>
                        <dd>{{ workOrder.priorityLabel }}</dd>
                        <dt class="text-slate-600">Gepland op</dt>
                        <dd>{{ formatDay(workOrder.scheduledOn) }}</dd>
                        <template v-if="workOrder.completedAt">
                            <dt class="text-slate-600">Uitgevoerd op</dt>
                            <dd>{{ formatDay(workOrder.completedAt) }}</dd>
                        </template>
                        <template v-if="workOrder.cancelledAt">
                            <dt class="text-slate-600">Geannuleerd op</dt>
                            <dd>{{ formatDay(workOrder.cancelledAt) }}</dd>
                        </template>
                        <template v-if="mode === 'company'">
                            <dt class="text-slate-600">Technicus</dt>
                            <dd>{{ workOrder.assignee?.name ?? 'Nog niemand' }}</dd>
                            <dt class="text-slate-600">Adres</dt>
                            <dd class="break-words">{{ property.address }}</dd>
                        </template>
                    </dl>
                    <p v-if="workOrder.description" class="mt-4 text-sm break-words whitespace-pre-line text-slate-700">
                        {{ workOrder.description }}
                    </p>
                    <div v-if="workOrder.report" class="mt-4 rounded-md bg-teal-50 p-4 text-sm">
                        <h2 class="font-semibold text-teal-900">Verslag</h2>
                        <p class="mt-1 break-words whitespace-pre-line text-teal-900">{{ workOrder.report }}</p>
                    </div>
                </section>

                <section v-if="asset" class="rounded-lg border border-slate-200 bg-white p-6">
                    <h2 class="mb-3 font-semibold">Installatie</h2>
                    <dl class="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
                        <dt class="text-slate-600">Naam</dt>
                        <dd>
                            <Link
                                v-if="asset.canOpen"
                                :href="`/properties/${property.id}/assets/${asset.id}`"
                                class="underline"
                                >{{ asset.name }}</Link
                            >
                            <template v-else>{{ asset.name }}</template>
                        </dd>
                        <dt class="text-slate-600">Categorie</dt>
                        <dd>{{ asset.categoryName }}</dd>
                        <template v-if="asset.brand || asset.model">
                            <dt class="text-slate-600">Merk en model</dt>
                            <dd>{{ [asset.brand, asset.model].filter(Boolean).join(' ') }}</dd>
                        </template>
                        <template v-if="asset.serialNumber">
                            <dt class="text-slate-600">Serienummer</dt>
                            <dd class="break-words">{{ asset.serialNumber }}</dd>
                        </template>
                        <template v-if="asset.installationDate">
                            <dt class="text-slate-600">Geïnstalleerd op</dt>
                            <dd>{{ formatDay(asset.installationDate) }}</dd>
                        </template>
                        <template v-if="asset.warrantyUntil">
                            <dt class="text-slate-600">Garantie tot</dt>
                            <dd>{{ formatDay(asset.warrantyUntil) }}</dd>
                        </template>
                    </dl>
                </section>

                <form
                    v-if="can.complete"
                    class="space-y-4 rounded-lg border border-slate-200 bg-white p-6"
                    @submit.prevent="complete"
                >
                    <h2 class="font-semibold">Afronden</h2>
                    <div>
                        <label for="report" class="block text-sm font-medium text-slate-700">
                            Verslag voor de eigenaar <span class="font-normal text-slate-500">· optioneel</span>
                        </label>
                        <textarea id="report" v-model="completeForm.report" rows="4" :class="inputClass" />
                        <p class="mt-1 text-sm text-slate-500">
                            De eigenaars en bewoners zien dit verslag. Interne notities zien ze niet.
                        </p>
                        <p v-if="completeForm.errors.report" class="mt-1 text-sm text-red-600">
                            {{ completeForm.errors.report }}
                        </p>
                    </div>
                    <AppButton :disabled="completeForm.processing">Als uitgevoerd markeren</AppButton>
                </form>

                <section>
                    <h2 class="mb-3 font-semibold">Foto's en documenten</h2>
                    <form
                        v-if="can.attachDocument"
                        class="mb-4 grid gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                        @submit.prevent="upload"
                    >
                        <div>
                            <label for="file" class="block text-sm font-medium text-slate-700">Foto of bestand</label>
                            <input
                                id="file"
                                type="file"
                                accept="image/*,application/pdf"
                                class="mt-1 block w-full text-sm"
                                required
                                @change="pickFile"
                            />
                            <p v-if="fileForm.errors.file" class="mt-1 text-sm text-red-600">
                                {{ fileForm.errors.file }}
                            </p>
                        </div>
                        <div>
                            <label for="file_title" class="block text-sm font-medium text-slate-700">
                                Titel <span class="font-normal text-slate-500">· optioneel</span>
                            </label>
                            <input id="file_title" v-model="fileForm.title" type="text" :class="inputClass" />
                            <p v-if="fileForm.errors.title" class="mt-1 text-sm text-red-600">
                                {{ fileForm.errors.title }}
                            </p>
                        </div>
                        <AppButton :disabled="fileForm.processing || !fileForm.file">Toevoegen</AppButton>
                    </form>
                    <DocumentList
                        :property-id="property.id"
                        :documents="documents"
                        :link-titles="property.canOpen"
                        empty-text="Nog geen foto's of documenten."
                    />
                </section>

                <section v-if="mode === 'company'">
                    <h2 class="mb-3 font-semibold">Historiek en notities</h2>
                    <p class="mb-3 text-sm text-slate-600">Alleen zichtbaar voor je organisatie.</p>
                    <form v-if="can.addNote" class="mb-4 space-y-3" @submit.prevent="addNote">
                        <label for="body" class="sr-only">Notitie</label>
                        <textarea
                            id="body"
                            v-model="noteForm.body"
                            rows="2"
                            :class="inputClass"
                            placeholder="Interne notitie"
                            required
                        />
                        <p v-if="noteForm.errors.body" class="text-sm text-red-600">{{ noteForm.errors.body }}</p>
                        <AppButton variant="secondary" :disabled="noteForm.processing">Notitie toevoegen</AppButton>
                    </form>
                    <ol class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white text-sm">
                        <li v-for="log in logs" :key="log.id" class="p-4">
                            <p
                                class="break-words whitespace-pre-line"
                                :class="{ 'text-slate-900': log.type === 'note' }"
                            >
                                {{ logText(log) }}
                            </p>
                            <p class="mt-1 text-slate-500">
                                {{ [log.userName, moment.format(new Date(log.createdAt))].filter(Boolean).join(' · ') }}
                            </p>
                        </li>
                    </ol>
                </section>
            </div>

            <aside v-if="can.update || can.start || can.cancel" class="space-y-4">
                <div class="space-y-3 rounded-lg border border-slate-200 bg-white p-4">
                    <h2 class="font-semibold">Acties</h2>
                    <AppButton v-if="can.start" type="button" class="w-full" @click="start">Start werk</AppButton>
                    <Link
                        v-if="can.update"
                        :href="`${base}/edit`"
                        class="block rounded-md border border-slate-300 px-4 py-2 text-center text-sm font-medium text-slate-700 hover:bg-slate-50"
                        >Bewerken</Link
                    >
                    <AppButton v-if="can.cancel" type="button" variant="secondary" class="w-full" @click="cancel"
                        >Annuleren</AppButton
                    >
                </div>
                <form
                    v-if="can.update"
                    class="space-y-3 rounded-lg border border-slate-200 bg-white p-4"
                    @submit.prevent="assign"
                >
                    <SelectInput
                        id="assigned_to_user_id"
                        v-model="assignForm.assigned_to_user_id"
                        label="Technicus"
                        :options="memberChoices"
                        :error="assignForm.errors.assigned_to_user_id"
                    />
                    <AppButton variant="secondary" class="w-full" :disabled="assignForm.processing"
                        >Toewijzen</AppButton
                    >
                </form>
            </aside>
        </div>
    </AppLayout>
</template>
