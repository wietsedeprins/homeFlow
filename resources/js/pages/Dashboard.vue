<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

interface HomeCard {
    id: string;
    name: string;
    city: string;
    isOwner: boolean;
    relation: string;
    isArchived: boolean;
    assetCount: number;
    documentCount: number;
    openWorkOrderCount: number;
    overdueTaskCount: number;
    nextTask: { title: string; dueOn: string; isOverdue: boolean } | null;
}

interface HomeInvitation {
    id: string;
    propertyName: string;
    roleLabel: string;
    isOwnerInvitation: boolean;
    invitedBy: string | null;
    expiresAt: string;
}

defineProps<{
    homes: HomeCard[];
    invitations: HomeInvitation[];
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const current = computed(() => page.props.currentOrganization);
const invitationError = computed(() => (page.props.errors as Record<string, string | undefined>).invitation);
const busy = ref<string | null>(null);

function formatDate(value: string): string {
    return new Date(value).toLocaleDateString('nl-BE', { day: 'numeric', month: 'long', year: 'numeric' });
}

function respond(invitation: HomeInvitation, answer: 'accept' | 'decline'): void {
    if (answer === 'decline' && !window.confirm(`De uitnodiging voor ${invitation.propertyName} weigeren?`)) {
        return;
    }

    busy.value = invitation.id;
    router.post(`/my-invitations/${invitation.id}/${answer}`, {}, { onFinish: () => (busy.value = null) });
}
</script>

<template>
    <AppLayout title="Overzicht">
        <p class="text-slate-700">Welkom, {{ user?.name }}.</p>

        <p
            v-if="invitationError"
            role="alert"
            class="mt-4 rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
        >
            {{ invitationError }}
        </p>

        <section v-if="invitations.length" class="mt-6" aria-labelledby="invitations-heading">
            <h2 id="invitations-heading" class="text-lg font-semibold">Uitnodigingen</h2>
            <ul class="mt-3 space-y-3">
                <li
                    v-for="invitation in invitations"
                    :key="invitation.id"
                    class="rounded-lg border border-teal-200 bg-teal-50 p-4"
                >
                    <p class="font-medium text-slate-900">{{ invitation.propertyName }}</p>
                    <p class="mt-1 text-sm text-slate-700">
                        <template v-if="invitation.invitedBy">{{ invitation.invitedBy }} nodigt je uit als </template>
                        <template v-else>Je bent uitgenodigd als </template>
                        <span class="font-medium">{{ invitation.roleLabel.toLowerCase() }}</span>. Geldig tot
                        {{ formatDate(invitation.expiresAt) }}.
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <AppButton
                            type="button"
                            :disabled="busy === invitation.id"
                            @click="respond(invitation, 'accept')"
                        >
                            Aanvaarden
                        </AppButton>
                        <AppButton
                            type="button"
                            variant="secondary"
                            :disabled="busy === invitation.id"
                            @click="respond(invitation, 'decline')"
                        >
                            Weigeren
                        </AppButton>
                    </div>
                </li>
            </ul>
        </section>

        <section class="mt-6" aria-labelledby="homes-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="homes-heading" class="text-lg font-semibold">Mijn woningen</h2>
                <Link
                    v-if="homes.length"
                    href="/properties/create"
                    class="text-sm font-medium text-teal-700 hover:underline"
                >
                    Woning toevoegen
                </Link>
            </div>

            <p v-if="!homes.length && current" class="mt-3 text-sm text-slate-600">
                Je hebt geen eigen woning in HomeFlow.
                <Link href="/properties/create" class="font-medium text-teal-700 hover:underline"
                    >Woning toevoegen</Link
                >
            </p>

            <div v-else-if="!homes.length" class="mt-3 rounded-lg border border-dashed border-slate-300 bg-white p-6">
                <p class="font-medium">Je hebt nog geen woning.</p>
                <p class="mt-1 text-sm text-slate-600">
                    Voeg je woning toe om installaties, documenten en onderhoud op één plek bij te houden. Werd je
                    uitgenodigd? Dan verschijnt de uitnodiging hierboven zodra je e-mailadres overeenkomt.
                </p>
                <Link
                    href="/properties/create"
                    class="mt-4 inline-flex rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                >
                    Woning toevoegen
                </Link>
            </div>

            <ul v-else class="mt-3 grid gap-4 sm:grid-cols-2">
                <li v-for="home in homes" :key="home.id">
                    <Link
                        :href="`/properties/${home.id}`"
                        class="block h-full rounded-lg border border-slate-200 bg-white p-4 hover:border-teal-400"
                        :class="home.isArchived && 'opacity-70'"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate font-semibold text-slate-900">{{ home.name }}</p>
                                <p class="text-sm text-slate-600">{{ home.city }} · {{ home.relation }}</p>
                            </div>
                            <span
                                v-if="home.isArchived"
                                class="shrink-0 rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600"
                            >
                                Gearchiveerd
                            </span>
                        </div>

                        <p
                            v-if="home.nextTask"
                            class="mt-3 rounded-md px-3 py-2 text-sm"
                            :class="home.nextTask.isOverdue ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-900'"
                        >
                            <span class="font-medium">{{
                                home.nextTask.isOverdue ? 'Te laat:' : 'Volgend onderhoud:'
                            }}</span>
                            {{ home.nextTask.title }} · {{ formatDate(home.nextTask.dueOn) }}
                            <span v-if="home.overdueTaskCount > 1" class="block text-xs">
                                {{ home.overdueTaskCount }} onderhoudstaken zijn te laat.
                            </span>
                        </p>
                        <p v-else class="mt-3 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-600">
                            Geen gepland onderhoud.
                        </p>

                        <dl class="mt-3 grid grid-cols-3 gap-2 text-center text-sm">
                            <div class="rounded-md bg-slate-50 py-2">
                                <dt class="text-xs text-slate-600">Installaties</dt>
                                <dd class="font-semibold">{{ home.assetCount }}</dd>
                            </div>
                            <div class="rounded-md bg-slate-50 py-2">
                                <dt class="text-xs text-slate-600">Documenten</dt>
                                <dd class="font-semibold">{{ home.documentCount }}</dd>
                            </div>
                            <div class="rounded-md bg-slate-50 py-2">
                                <dt class="text-xs text-slate-600">Open werk</dt>
                                <dd class="font-semibold">{{ home.openWorkOrderCount }}</dd>
                            </div>
                        </dl>
                    </Link>
                </li>
            </ul>
        </section>

        <section v-if="current" class="mt-8 rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="text-lg font-semibold">{{ current.name }}</h2>
            <p class="mt-1 text-sm text-slate-600">Je rol: {{ current.roleLabel }}</p>
            <div class="mt-4 flex flex-wrap gap-3 text-sm">
                <Link href="/properties" class="font-medium text-teal-700 hover:underline">Gedeelde woningen</Link>
                <Link href="/work-orders" class="font-medium text-teal-700 hover:underline">
                    {{ current.can.viewAllWorkOrders ? 'Werkorders' : 'Mijn werk' }}
                </Link>
                <Link href="/organization/members" class="font-medium text-teal-700 hover:underline">Medewerkers</Link>
                <Link href="/organization/settings" class="font-medium text-teal-700 hover:underline">Organisatie</Link>
                <Link href="/organizations/create" class="font-medium text-teal-700 hover:underline">
                    Nog een organisatie aanmaken
                </Link>
            </div>
        </section>

        <p v-else class="mt-10 text-sm text-slate-500">
            Werk je voor een installatie- of renovatiebedrijf?
            <Link href="/organizations/create" class="font-medium text-teal-700 hover:underline">
                Maak een bedrijfsaccount aan
            </Link>
        </p>
    </AppLayout>
</template>
