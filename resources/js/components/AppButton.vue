<script setup lang="ts">
withDefaults(
    defineProps<{
        type?: 'button' | 'submit';
        variant?: 'primary' | 'secondary' | 'danger';
        disabled?: boolean;
    }>(),
    { type: 'submit', variant: 'primary', disabled: false },
);
</script>

<template>
    <button
        :type="type"
        :disabled="disabled"
        class="inline-flex items-center justify-center rounded-md px-4 py-2 text-sm font-semibold shadow-sm transition focus:ring-2 focus:ring-offset-2 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
        :class="{
            'bg-teal-700 text-white hover:bg-teal-800 focus:ring-teal-600': variant === 'primary',
            'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 focus:ring-slate-400':
                variant === 'secondary',
            'bg-red-600 text-white hover:bg-red-700 focus:ring-red-500': variant === 'danger',
        }"
    >
        <slot />
    </button>
</template>
