<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps<{
    property: { id: string };
    asset: { id: string; name: string; categoryName: string };
    qr: { image: string };
}>();

const back = `/properties/${props.property.id}/assets/${props.asset.id}`;

function print(): void {
    window.print();
}
</script>

<template>
    <Head :title="`QR-code ${asset.name}`" />

    <div class="mx-auto max-w-md px-4 py-8">
        <div class="mb-6 flex items-center justify-between gap-3 print:hidden">
            <Link :href="back" class="text-sm text-slate-600 underline">Terug naar de installatie</Link>
            <button
                type="button"
                class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                @click="print"
            >
                Afdrukken
            </button>
        </div>
        <p class="mb-4 text-sm text-slate-600 print:hidden">
            Tip: kies in het afdrukvenster "Bewaar als PDF" om een PDF te maken.
        </p>

        <!-- The label: only the category and the installation name you chose, no address. -->
        <figure class="mx-auto w-72 rounded-lg border-2 border-slate-900 bg-white p-4 text-center">
            <img :src="qr.image" alt="QR-code" class="mx-auto h-56 w-56" />
            <figcaption class="mt-2">
                <span class="block text-base font-bold">{{ asset.name }}</span>
                <span class="block text-sm text-slate-600"
                    ><template v-if="asset.categoryName !== asset.name">{{ asset.categoryName }} · </template>scan met
                    HomeFlow</span
                >
            </figcaption>
        </figure>
    </div>
</template>
