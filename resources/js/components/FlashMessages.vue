<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const success = computed(() => page.props.flash.success);
// Plan limits and read-only refusals come back as the "billing" error, from any form.
const error = computed(
    () => page.props.flash.error ?? (page.props.errors as Record<string, string | undefined>).billing,
);
</script>

<template>
    <div class="space-y-2">
        <div
            v-if="success"
            role="status"
            class="rounded-md border border-teal-200 bg-teal-50 px-4 py-3 text-sm text-teal-900"
        >
            {{ success }}
        </div>
        <div
            v-if="error"
            role="alert"
            class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900"
        >
            {{ error }}
        </div>
    </div>
</template>
