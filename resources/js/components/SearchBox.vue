<script setup lang="ts">
const model = defineModel<string>({ required: true });

defineProps<{ id: string; label: string; placeholder?: string }>();
defineEmits<{ submit: [] }>();
</script>

<template>
    <form role="search" class="flex gap-2" @submit.prevent="$emit('submit')">
        <label :for="id" class="sr-only">{{ label }}</label>
        <input
            :id="id"
            v-model="model"
            type="search"
            maxlength="100"
            :placeholder="placeholder ?? label"
            class="block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none sm:w-72"
        />
        <button
            type="submit"
            class="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
        >
            Zoeken
        </button>
    </form>
</template>
