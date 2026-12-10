<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    options: { value: string; label: string }[];
    error?: string;
    srOnlyLabel?: boolean;
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div>
        <label :for="id" class="block text-sm font-medium text-slate-700" :class="{ 'sr-only': srOnlyLabel }">
            {{ label }}
        </label>
        <select
            :id="id"
            v-model="model"
            class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none"
            :class="{ 'border-red-500': error, 'mt-0': srOnlyLabel }"
        >
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
        <p v-if="error" class="mt-1 text-sm text-red-600">{{ error }}</p>
    </div>
</template>
