<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{
    appName: string;
}>();
</script>

<template>
    <Head title="Welkom" />

    <main class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center px-6 py-16">
        <p class="text-sm font-semibold tracking-wide text-teal-700 uppercase">{{ appName }}</p>
        <h1 class="mt-2 text-3xl font-bold sm:text-4xl">Alles rond je woning, op één plek.</h1>
        <p class="mt-4 text-base text-slate-600">
            De ontwikkelomgeving draait. Deze pagina is een tijdelijke placeholder uit Sprint 0.
        </p>
    </main>
</template>
