<script setup lang="ts">
import AuthLayout from '@/layouts/AuthLayout.vue';

defineProps<{
    valid: boolean;
    noAccess?: boolean;
    categoryName?: string;
    openUrl?: string | null;
    isLoggedIn?: boolean;
}>();
</script>

<template>
    <AuthLayout v-if="!valid" title="QR-code niet geldig">
        <p class="text-sm text-slate-700">
            Deze QR-code bestaat niet of werkt niet meer. Ze kan vervangen of ingetrokken zijn.
        </p>
    </AuthLayout>

    <AuthLayout v-else :title="categoryName ?? 'Installatie'" description="Een installatie geregistreerd in HomeFlow.">
        <div class="space-y-4 text-sm text-slate-700">
            <p v-if="noAccess" role="status" class="rounded-md bg-amber-50 px-3 py-2 text-amber-900">
                Je bent aangemeld, maar je hebt geen toegang tot deze woning. Vraag de eigenaar om toegang.
            </p>
            <template v-else>
                <p>
                    Het dossier van deze installatie (gegevens, documenten en onderhoud) is privé. Meld je aan om het te
                    bekijken als je toegang hebt tot de woning.
                </p>
                <a
                    v-if="openUrl"
                    :href="openUrl"
                    class="block rounded-md bg-teal-700 px-4 py-2 text-center font-semibold text-white hover:bg-teal-800"
                    >{{ isLoggedIn ? 'Installatie openen' : 'Aanmelden en openen' }}</a
                >
            </template>
        </div>
    </AuthLayout>
</template>
