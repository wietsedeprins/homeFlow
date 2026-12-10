<script setup lang="ts">
import type { WorkOrderStatus } from '@/types';

defineProps<{ status: WorkOrderStatus; label: string }>();

const classes: Record<WorkOrderStatus, string> = {
    new: 'bg-sky-100 text-sky-900',
    scheduled: 'bg-indigo-100 text-indigo-900',
    in_progress: 'bg-amber-100 text-amber-900',
    completed: 'bg-teal-100 text-teal-900',
    cancelled: 'bg-slate-100 text-slate-600',
};
</script>

<template>
    <span class="rounded px-1.5 py-0.5 text-sm whitespace-nowrap" :class="classes[status]">{{ label }}</span>
</template>
