<script setup lang="ts">
import PaginationLinks from '@/components/PaginationLinks.vue';
import WorkOrderList from '@/components/WorkOrderList.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { Paginated, WorkOrderSummary } from '@/types';
import { router } from '@inertiajs/vue3';

const props = defineProps<{
    workOrders: Paginated<
        WorkOrderSummary & { propertyName: string; city: string; assetName: string | null; assigneeName: string | null }
    >;
    filter: 'open' | 'closed' | 'all';
    mine: boolean;
    seesAll: boolean;
}>();

function load(changes: { status?: string; mine?: boolean }): void {
    const params = { status: props.filter, mine: props.mine, ...changes };

    router.get(
        '/work-orders',
        { ...(params.status !== 'open' ? { status: params.status } : {}), ...(params.mine ? { mine: 1 } : {}) },
        { preserveState: true, replace: true },
    );
}

const filterClass = (active: boolean): string =>
    active
        ? 'rounded-full bg-teal-700 px-3 py-1 text-sm font-medium text-white'
        : 'rounded-full border border-slate-300 bg-white px-3 py-1 text-sm text-slate-700 hover:bg-slate-50';
</script>

<template>
    <AppLayout :title="seesAll ? 'Werkorders' : 'Mijn werk'">
        <p class="-mt-4 mb-6 text-slate-600">
            <template v-if="seesAll"
                >Alle werkorders van je organisatie. Een nieuwe werkorder maak je vanaf een woning.</template
            >
            <template v-else>De werkorders die aan jou zijn toegewezen.</template>
        </p>

        <div class="mb-4 flex flex-wrap gap-2">
            <button type="button" :class="filterClass(filter === 'open')" @click="load({ status: 'open' })">
                Open
            </button>
            <button type="button" :class="filterClass(filter === 'closed')" @click="load({ status: 'closed' })">
                Afgesloten
            </button>
            <button type="button" :class="filterClass(filter === 'all')" @click="load({ status: 'all' })">Alle</button>
            <button v-if="seesAll" type="button" :class="filterClass(mine)" @click="load({ mine: !mine })">
                Alleen mijn werk
            </button>
        </div>

        <WorkOrderList :work-orders="workOrders.data" empty-text="Geen werkorders gevonden." />
        <PaginationLinks :paginator="workOrders" />
    </AppLayout>
</template>
