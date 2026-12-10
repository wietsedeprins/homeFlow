<script setup lang="ts">
import PaginationLinks from '@/components/PaginationLinks.vue';
import SearchBox from '@/components/SearchBox.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Paginated } from '@/types';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface Summary {
    id: string;
    name: string;
    address: string;
    typeLabel: string;
    isArchived: boolean;
}

const props = defineProps<{
    personal: (Summary & { relation: string })[];
    shared: Paginated<Summary & { permission: string | null; expiresAt: string | null; hasOwner: boolean }> | null;
    stewardedArchive: Summary[];
    filters: { q: string };
    can: { registerForOrganization: boolean };
}>();

const page = usePage();
const current = computed(() => page.props.currentOrganization);
const query = ref(props.filters.q);

const activePersonal = computed(() => props.personal.filter((property) => !property.isArchived));
const archivedPersonal = computed(() => props.personal.filter((property) => property.isArchived));

const dateFormat = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function search(): void {
    router.get('/properties', query.value ? { q: query.value } : {}, { preserveState: true, replace: true });
}
</script>

<template>
    <AppLayout title="Woningen">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <SearchBox
                id="property_search"
                v-model="query"
                label="Zoek op naam, straat, postcode of gemeente"
                @submit="search"
            />
            <Link
                href="/properties/create"
                class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
            >
                Woning toevoegen
            </Link>
        </div>

        <section>
            <h2 class="mb-3 font-semibold">Mijn woningen</h2>
            <p
                v-if="activePersonal.length === 0"
                class="rounded-lg border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600"
            >
                <template v-if="filters.q">Geen woningen gevonden voor "{{ filters.q }}".</template>
                <template v-else>
                    Je hebt nog geen woningen. Voeg je eigen woning toe, of vraag de eigenaar om je uit te nodigen.
                </template>
            </p>
            <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                <li v-for="property in activePersonal" :key="property.id">
                    <Link
                        :href="`/properties/${property.id}`"
                        class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">{{ property.name }}</span>
                            <span class="block truncate text-sm text-slate-600">{{ property.address }}</span>
                        </span>
                        <span class="text-sm text-slate-700">{{ property.typeLabel }} · {{ property.relation }}</span>
                    </Link>
                </li>
            </ul>
        </section>

        <section v-if="current && shared !== null" class="mt-8">
            <h2 class="mb-3 font-semibold">Gedeeld met {{ current.name }}</h2>
            <p v-if="shared.data.length === 0" class="text-sm text-slate-600">
                <template v-if="filters.q">Geen gedeelde woningen gevonden voor "{{ filters.q }}".</template>
                <template v-else>
                    Er zijn nog geen woningen met {{ current.name }} gedeeld. Een eigenaar kan een woning delen via het
                    e-mailadres van een eigenaar of beheerder van je organisatie<template
                        v-if="can.registerForOrganization"
                        >, of je registreert zelf een woning voor een klant</template
                    >.
                </template>
            </p>
            <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                <li v-for="property in shared.data" :key="property.id">
                    <Link
                        :href="`/properties/${property.id}`"
                        class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">
                                {{ property.name }}
                                <span
                                    v-if="!property.hasOwner"
                                    class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-900"
                                    >Nog geen eigenaar</span
                                >
                            </span>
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
            <PaginationLinks :paginator="shared" />
        </section>

        <section v-if="archivedPersonal.length > 0 || stewardedArchive.length > 0" class="mt-8">
            <h2 class="mb-1 font-semibold">Archief</h2>
            <p class="mb-3 text-sm text-slate-600">
                Gearchiveerde woningen kan je bekijken en herstellen, niet wijzigen.
            </p>
            <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-slate-50">
                <li v-for="property in [...archivedPersonal, ...stewardedArchive]" :key="property.id">
                    <Link :href="`/properties/${property.id}`" class="block p-4 text-slate-700 hover:bg-slate-100">
                        <span class="block font-medium">{{ property.name }}</span>
                        <span class="block truncate text-sm text-slate-600">{{ property.address }}</span>
                    </Link>
                </li>
            </ul>
        </section>
    </AppLayout>
</template>
