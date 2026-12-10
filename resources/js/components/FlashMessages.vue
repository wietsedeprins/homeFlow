<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const success = computed(() => page.props.flash.success);
const error = computed(() => page.props.flash.error);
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
