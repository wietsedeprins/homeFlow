<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{
    personal: { id: string; name: string; address: string; relation: string }[];
    shared: { id: string; name: string; address: string; permission: string | null; expiresAt: string | null }[] | null;
}>();

const page = usePage();
const current = computed(() => page.props.currentOrganization);

const dateFormat = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });
</script>

<template>
    <AppLayout title="Woningen">
        <section>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">Mijn woningen</h2>
                <Link
                    href="/properties/create"
                    class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Woning toevoegen
                </Link>
            </div>
            <p
                v-if="personal.length === 0"
                class="rounded-lg border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600"
            >
                Je hebt nog geen woningen. Voeg je eigen woning toe, of vraag de eigenaar om je uit te nodigen.
            </p>
            <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                <li v-for="property in personal" :key="property.id">
                    <Link
                        :href="`/properties/${property.id}`"
                        class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">{{ property.name }}</span>
                            <span class="block truncate text-sm text-slate-600">{{ property.address }}</span>
                        </span>
                        <span class="text-sm text-slate-700">{{ property.relation }}</span>
                    </Link>
                </li>
            </ul>
        </section>

        <section v-if="current && shared !== null" class="mt-8">
            <h2 class="mb-3 font-semibold">Gedeeld met {{ current.name }}</h2>
            <p v-if="shared.length === 0" class="text-sm text-slate-600">
                Er zijn nog geen woningen met {{ current.name }} gedeeld. Een eigenaar kan een woning delen via het
                e-mailadres van een eigenaar of beheerder van je organisatie.
            </p>
            <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                <li v-for="property in shared" :key="property.id">
                    <Link
                        :href="`/properties/${property.id}`"
                        class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">{{ property.name }}</span>
                            <span class="block truncate text-sm text-slate-600">{{ property.address }}</span>
                        </span>
                        <span class="text-sm text-slate-700">
                            {{ property.permission }}
                            <template v-if="property.expiresAt">
                                · tot {{ dateFormat.format(new Date(property.expiresAt)) }}</template
                            >
                        </span>
                    </Link>
                </li>
            </ul>
        </section>
    </AppLayout>
</template>
