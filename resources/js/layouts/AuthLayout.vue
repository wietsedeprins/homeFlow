<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';

defineProps<{
    title: string;
    description?: string;
}>();

const page = usePage();
</script>

<template>
    <Head :title="title" />

    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-12">
        <Link href="/" class="mb-6 text-lg font-bold text-teal-700">{{ page.props.appName }}</Link>

        <main class="w-full max-w-md rounded-lg border border-slate-200 bg-white p-6 shadow-sm sm:p-8">
            <h1 class="text-xl font-semibold">{{ title }}</h1>
            <p v-if="description" class="mt-1 text-sm text-slate-600">{{ description }}</p>

            <div class="mt-6">
                <slot />
            </div>
        </main>

        <div class="mt-6 text-sm text-slate-600">
            <slot name="footer" />
        </div>
    </div>
</template>
