<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const current = computed(() => page.props.currentOrganization);
</script>

<template>
    <AppLayout title="Dashboard">
        <p class="text-slate-700">Welkom, {{ user?.name }}.</p>

        <section v-if="current" class="mt-6 rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold">{{ current.name }}</h2>
            <p class="mt-1 text-sm text-slate-600">Je rol: {{ current.roleLabel }}</p>
            <div class="mt-4 flex flex-wrap gap-3 text-sm">
                <Link href="/organization/members" class="font-medium text-teal-700 hover:underline">Medewerkers</Link>
                <Link href="/organization/settings" class="font-medium text-teal-700 hover:underline">Organisatie</Link>
                <Link href="/organizations/create" class="font-medium text-teal-700 hover:underline">
                    Nog een organisatie aanmaken
                </Link>
            </div>
        </section>

        <section v-else class="mt-6 rounded-lg border border-dashed border-slate-300 bg-white p-6">
            <h2 class="text-lg font-semibold">Je bent nog geen lid van een organisatie</h2>
            <p class="mt-1 text-sm text-slate-600">
                Werk je voor een installatie- of renovatiebedrijf? Maak een organisatie aan, of vraag een collega om je
                uit te nodigen.
            </p>
            <Link
                href="/organizations/create"
                class="mt-4 inline-flex rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
            >
                Organisatie aanmaken
            </Link>
        </section>
    </AppLayout>
</template>
