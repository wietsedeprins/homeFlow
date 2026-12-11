<script setup lang="ts">
import type { DocumentSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    propertyId: string;
    documents: DocumentSummary[];
    emptyText: string;
    /** Technicians do not see the document page (property context), only the file itself. */
    linkTitles?: boolean;
}>();

const base = `/properties/${props.propertyId}/documents`;
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function fileSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return `${Math.max(1, Math.round(bytes / 1024))} kB`;
    }

    return `${(bytes / (1024 * 1024)).toLocaleString('nl-BE', { maximumFractionDigits: 1 })} MB`;
}

function kind(document: DocumentSummary): string {
    return document.mimeType === 'application/pdf' ? 'PDF' : 'Foto';
}
</script>

<template>
    <p v-if="documents.length === 0" class="text-sm text-slate-600">{{ emptyText }}</p>
    <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
        <li v-for="document in documents" :key="document.id" :class="{ 'bg-slate-50': document.isArchived }">
            <div class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center">
                <component
                    :is="linkTitles === false ? 'div' : Link"
                    :href="linkTitles === false ? undefined : `${base}/${document.id}`"
                    class="min-w-0 flex-1"
                    :class="{ 'hover:underline': linkTitles !== false }"
                >
                    <span class="block font-medium break-words" :class="{ 'text-slate-500': document.isArchived }">
                        {{ document.title }}
                    </span>
                    <span class="block text-sm text-slate-600">
                        {{
                            [
                                document.typeLabel,
                                document.documentDate
                                    ? date.format(new Date(`${document.documentDate}T12:00:00`))
                                    : null,
                                `${kind(document)}, ${fileSize(document.sizeBytes)}`,
                            ]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </span>
                </component>
                <span class="flex items-center gap-3 text-sm">
                    <span v-if="document.isArchived" class="text-slate-500">Gearchiveerd</span>
                    <span
                        v-else-if="document.visibility === 'owners'"
                        class="rounded bg-amber-100 px-1.5 py-0.5 text-amber-900"
                        >Alleen eigenaars</span
                    >
                    <a
                        v-if="document.isAvailable"
                        :href="`${base}/${document.id}/download`"
                        class="font-medium text-teal-800 underline"
                        :aria-label="`${document.title} downloaden`"
                        >Downloaden</a
                    >
                    <span
                        v-else
                        class="rounded px-1.5 py-0.5"
                        :class="
                            document.scanStatus === 'pending'
                                ? 'bg-slate-100 text-slate-700'
                                : 'bg-red-100 text-red-900'
                        "
                        >{{ document.scanStatusLabel }}</span
                    >
                </span>
            </div>
        </li>
    </ul>
</template>
