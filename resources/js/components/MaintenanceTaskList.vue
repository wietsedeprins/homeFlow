<script setup lang="ts">
import type { MaintenanceTaskSummary } from '@/types';
import { Link } from '@inertiajs/vue3';

const props = defineProps<{
    propertyId: string;
    tasks: MaintenanceTaskSummary[];
    emptyText: string;
}>();

const base = `/properties/${props.propertyId}/maintenance-tasks`;
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

function formatDate(value: string): string {
    return date.format(new Date(`${value}T12:00:00`));
}
</script>

<template>
    <p v-if="tasks.length === 0" class="text-sm text-slate-600">{{ emptyText }}</p>
    <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
        <li v-for="task in tasks" :key="task.id">
            <Link
                :href="`${base}/${task.id}`"
                class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center"
            >
                <span class="min-w-0 flex-1">
                    <span class="block font-medium break-words">{{ task.title }}</span>
                    <span class="block text-sm text-slate-600">{{ task.frequency }}</span>
                </span>
                <span class="text-sm">
                    <span v-if="task.status === 'completed'" class="text-teal-800"
                        >Uitgevoerd op {{ formatDate(task.completedOn ?? task.dueOn) }}</span
                    >
                    <span v-else-if="task.status === 'cancelled'" class="text-slate-500"
                        >Geannuleerd ({{ formatDate(task.dueOn) }})</span
                    >
                    <span v-else-if="task.isOverdue" class="rounded bg-red-100 px-1.5 py-0.5 text-red-800"
                        >Te laat · {{ formatDate(task.dueOn) }}</span
                    >
                    <span v-else class="text-slate-700">Gepland op {{ formatDate(task.dueOn) }}</span>
                </span>
            </Link>
        </li>
    </ul>
</template>
