<script setup lang="ts">
import PaginationLinks from '@/components/PaginationLinks.vue';
import SearchBox from '@/components/SearchBox.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Option, Paginated } from '@/types';
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps<{
    customers: Paginated<{
        id: string;
        displayName: string;
        companyName: string | null;
        typeLabel: string;
        email: string | null;
        phone: string | null;
        city: string | null;
    }>;
    filters: { q: string; type: string; status: 'active' | 'archived' };
    typeOptions: Option[];
    can: { create: boolean };
}>();

const query = ref(props.filters.q);

function load(changes: Partial<typeof props.filters>): void {
    const params = { ...props.filters, q: query.value, ...changes };
    const clean = Object.fromEntries(
        Object.entries(params).filter(([key, value]) => value !== '' && !(key === 'status' && value === 'active')),
    );

    router.get('/customers', clean, { preserveState: true, replace: true });
}

const filterClass = (active: boolean): string =>
    active
        ? 'rounded-full bg-teal-700 px-3 py-1 text-sm font-medium text-white'
        : 'rounded-full border border-slate-300 bg-white px-3 py-1 text-sm text-slate-700 hover:bg-slate-50';
</script>

<template>
    <AppLayout title="Klanten">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <SearchBox
                id="customer_search"
                v-model="query"
                label="Zoek op naam, e-mail, telefoon of gemeente"
                @submit="load({})"
            />
            <Link
                v-if="can.create"
                href="/customers/create"
                class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
            >
                Klant toevoegen
            </Link>
        </div>

        <div class="mb-4 flex flex-wrap gap-2" aria-label="Filters">
            <button type="button" :class="filterClass(filters.type === '')" @click="load({ type: '' })">Alle</button>
            <button
                v-for="option in typeOptions"
                :key="option.value"
                type="button"
                :class="filterClass(filters.type === option.value)"
                @click="load({ type: option.value })"
            >
                {{ option.label }}
            </button>
            <span class="mx-1 border-l border-slate-300" aria-hidden="true" />
            <button
                type="button"
                :class="filterClass(filters.status === 'archived')"
                :aria-pressed="filters.status === 'archived'"
                @click="load({ status: filters.status === 'archived' ? 'active' : 'archived' })"
            >
                Gearchiveerd
            </button>
        </div>

        <p
            v-if="customers.data.length === 0"
            class="rounded-lg border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-600"
        >
            Geen klanten gevonden.
        </p>
        <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
            <li v-for="customer in customers.data" :key="customer.id">
                <Link
                    :href="`/customers/${customer.id}`"
                    class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center"
                >
                    <span class="min-w-0 flex-1">
                        <span class="block font-medium">{{ customer.displayName }}</span>
                        <span class="block truncate text-sm text-slate-600">
                            {{ [customer.companyName, customer.email, customer.phone].filter(Boolean).join(' · ') }}
                        </span>
                    </span>
                    <span class="text-sm text-slate-700">
                        {{ customer.typeLabel }}<template v-if="customer.city"> · {{ customer.city }}</template>
                    </span>
                </Link>
            </li>
        </ul>
        <PaginationLinks :paginator="customers" />
    </AppLayout>
</template>
