<script setup lang="ts">
import WorkOrderStatusBadge from '@/components/WorkOrderStatusBadge.vue';
import type { WorkOrderSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{
    workOrders: (WorkOrderSummary & {
        propertyName?: string;
        city?: string;
        assetName?: string | null;
        assigneeName?: string | null;
    })[];
    emptyText: string;
}>();

const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function formatDate(value: string): string {
    return date.format(new Date(`${value}T12:00:00`));
}
</script>

<template>
    <p v-if="workOrders.length === 0" class="text-sm text-slate-600">{{ emptyText }}</p>
    <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
        <li v-for="workOrder in workOrders" :key="workOrder.id">
            <Link
                :href="`/work-orders/${workOrder.id}`"
                class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center sm:gap-4"
            >
                <span class="min-w-0 flex-1">
                    <span class="block font-medium break-words">
                        <span class="text-slate-500">{{ workOrder.reference }}</span> · {{ workOrder.title }}
                    </span>
                    <span class="block text-sm text-slate-600">
                        {{
                            [
                                workOrder.propertyName
                                    ? `${workOrder.propertyName}${workOrder.city ? `, ${workOrder.city}` : ''}`
                                    : null,
                                workOrder.assetName,
                                workOrder.organizationName,
                                workOrder.assigneeName ? `Technicus: ${workOrder.assigneeName}` : null,
                                workOrder.scheduledOn ? `Gepland op ${formatDate(workOrder.scheduledOn)}` : null,
                            ]
                                .filter(Boolean)
                                .join(' · ')
                        }}
                    </span>
                </span>
                <span class="flex items-center gap-2">
                    <span
                        v-if="workOrder.isOpen && (workOrder.priority === 'urgent' || workOrder.priority === 'high')"
                        class="rounded bg-red-100 px-1.5 py-0.5 text-sm text-red-800"
                        >{{ workOrder.priorityLabel }}</span
                    >
                    <WorkOrderStatusBadge :status="workOrder.status" :label="workOrder.statusLabel" />
                </span>
            </Link>
        </li>
    </ul>
</template>
