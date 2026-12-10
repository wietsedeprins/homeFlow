<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <Head title="Welkom" />

    <main class="mx-auto flex min-h-screen max-w-3xl flex-col justify-center px-6 py-16">
        <p class="text-sm font-semibold tracking-wide text-teal-700 uppercase">{{ page.props.appName }}</p>
        <h1 class="mt-2 text-3xl font-bold sm:text-4xl">Alles rond je woning, op één plek.</h1>
        <p class="mt-4 text-base text-slate-600">
            Woningdossiers, installaties, documenten en onderhoud voor eigenaars en vakmensen.
        </p>
        <div class="mt-8 flex flex-wrap gap-3">
            <Link
                v-if="user"
                href="/dashboard"
                class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
            >
                Naar je dashboard
            </Link>
            <template v-else>
                <Link
                    href="/login"
                    class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Aanmelden
                </Link>
                <Link
                    href="/register"
                    class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                >
                    Account aanmaken
                </Link>
            </template>
        </div>
    </main>
</template>
