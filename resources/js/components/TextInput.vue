<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    type?: string;
    error?: string;
    autocomplete?: string;
    required?: boolean;
    autofocus?: boolean;
    hint?: string;
}>();

const model = defineModel<string>({ required: true });
</script>

<template>
    <div>
        <label :for="id" class="block text-sm font-medium text-slate-700">{{ label }}</label>
        <input
            :id="id"
            v-model="model"
            :type="type ?? 'text'"
            :autocomplete="autocomplete"
            :required="required"
            :autofocus="autofocus"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="error ? `${id}-error` : hint ? `${id}-hint` : undefined"
            class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none"
            :class="{ 'border-red-500': error }"
        />
        <p v-if="hint && !error" :id="`${id}-hint`" class="mt-1 text-xs text-slate-500">{{ hint }}</p>
        <p v-if="error" :id="`${id}-error`" class="mt-1 text-sm text-red-600">{{ error }}</p>
    </div>
</template>
