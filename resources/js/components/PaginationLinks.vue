<script setup lang="ts">
import type { Paginated } from '@/types';
import { Link } from '@inertiajs/vue3';

defineProps<{ paginator: Paginated<unknown> }>();

function label(text: string): string {
    return text.replace('&laquo;', '«').replace('&raquo;', '»');
}
</script>

<template>
    <nav v-if="paginator.last_page > 1" class="mt-4 flex flex-wrap items-center gap-1" aria-label="Paginering">
        <template v-for="link in paginator.links" :key="link.label">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                class="rounded-md border px-3 py-1 text-sm"
                :class="
                    link.active
                        ? 'border-teal-700 bg-teal-700 text-white'
                        : 'border-slate-300 bg-white hover:bg-slate-50'
                "
                :aria-current="link.active ? 'page' : undefined"
            >
                {{ label(link.label) }}
            </Link>
            <span v-else class="px-3 py-1 text-sm text-slate-400">{{ label(link.label) }}</span>
        </template>
        <span class="ml-auto text-sm text-slate-600"
            >{{ paginator.from }}–{{ paginator.to }} van {{ paginator.total }}</span
        >
    </nav>
</template>
