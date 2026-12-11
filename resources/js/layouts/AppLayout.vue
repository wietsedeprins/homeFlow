<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

defineProps<{
    title: string;
}>();

const page = usePage();
const user = computed(() => page.props.auth.user);
const organizations = computed(() => page.props.organizations);
const current = computed(() => page.props.currentOrganization);

function switchOrganization(event: Event): void {
    const id = (event.target as HTMLSelectElement).value;

    if (id && id !== current.value?.id) {
        router.put(`/organizations/${id}/switch`);
    }
}

function logout(): void {
    router.post('/logout');
}

// Days left before changes stop (trial, grace or cancelled). The server enforces it regardless.
const billingNotice = computed(() => {
    const billing = current.value?.billing;

    if (!billing) {
        return null;
    }

    const until = billing.usableUntil ? new Date(billing.usableUntil) : null;
    const days = until ? Math.max(0, Math.ceil((until.getTime() - Date.now()) / 86_400_000)) : null;
    const date = until ? until.toLocaleDateString('nl-BE', { day: 'numeric', month: 'long' }) : '';

    if (billing.readOnly) {
        return {
            tone: 'red',
            text: `${current.value?.name} staat op alleen-lezen: je kan alles bekijken, maar niets toevoegen of wijzigen.`,
        };
    }

    if (billing.state === 'grace') {
        return {
            tone: 'red',
            text: `De betaling van je abonnement is mislukt. Zonder betaling wordt alles alleen-lezen op ${date}.`,
        };
    }

    if (billing.state === 'cancelling') {
        return {
            tone: 'amber',
            text: `Je abonnement is opgezegd en loopt tot ${date}. Daarna wordt alles alleen-lezen.`,
        };
    }

    if (billing.state === 'trial' && days !== null && days <= 7) {
        return {
            tone: 'amber',
            text: `Je proefperiode loopt nog ${days} ${days === 1 ? 'dag' : 'dagen'} (tot ${date}).`,
        };
    }

    return null;
});

const navLinkClass = 'rounded-md px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100';
const activeClass = 'bg-slate-100 text-slate-900';
</script>

<template>
    <Head :title="title" />

    <div class="min-h-screen">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                <Link href="/dashboard" class="text-lg font-bold text-teal-700">{{ page.props.appName }}</Link>

                <nav class="flex flex-wrap items-center gap-1" aria-label="Hoofdnavigatie">
                    <Link href="/dashboard" :class="[navLinkClass, page.url === '/dashboard' && activeClass]">
                        Overzicht
                    </Link>
                    <Link href="/properties" :class="[navLinkClass, page.url.startsWith('/properties') && activeClass]">
                        {{ current ? 'Woningen' : 'Mijn woningen' }}
                    </Link>
                    <Link
                        v-if="page.props.currentOrganization?.can.viewCustomers"
                        href="/customers"
                        :class="[navLinkClass, page.url.startsWith('/customers') && activeClass]"
                    >
                        Klanten
                    </Link>
                    <template v-if="current">
                        <Link
                            href="/work-orders"
                            :class="[navLinkClass, page.url.startsWith('/work-orders') && activeClass]"
                        >
                            {{ current.can.viewAllWorkOrders ? 'Werkorders' : 'Mijn werk' }}
                        </Link>
                        <Link
                            href="/organization/members"
                            :class="[navLinkClass, page.url.startsWith('/organization/members') && activeClass]"
                        >
                            Medewerkers
                        </Link>
                        <Link
                            v-if="current.can.manageBilling"
                            href="/organization/billing"
                            :class="[navLinkClass, page.url.startsWith('/organization/billing') && activeClass]"
                        >
                            Abonnement
                        </Link>
                        <Link
                            href="/organization/settings"
                            :class="[navLinkClass, page.url.startsWith('/organization/settings') && activeClass]"
                        >
                            Organisatie
                        </Link>
                    </template>
                </nav>

                <div class="ml-auto flex flex-wrap items-center gap-2">
                    <label v-if="organizations.length > 1" class="flex items-center gap-2 text-sm">
                        <span class="sr-only">Organisatie kiezen</span>
                        <select
                            :value="current?.id"
                            class="rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm"
                            @change="switchOrganization"
                        >
                            <option
                                v-for="organization in organizations"
                                :key="organization.id"
                                :value="organization.id"
                            >
                                {{ organization.name }}
                            </option>
                        </select>
                    </label>
                    <span v-else-if="current" class="text-sm text-slate-600">{{ current.name }}</span>

                    <Link href="/settings/profile" :class="navLinkClass">{{ user?.name }}</Link>
                    <Link href="/settings/security" :class="navLinkClass">Beveiliging</Link>
                    <button type="button" :class="navLinkClass" @click="logout">Afmelden</button>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-8">
            <div
                v-if="billingNotice"
                role="status"
                class="mb-6 flex flex-col gap-2 rounded-md border px-4 py-3 text-sm sm:flex-row sm:items-center"
                :class="
                    billingNotice.tone === 'red'
                        ? 'border-red-200 bg-red-50 text-red-900'
                        : 'border-amber-200 bg-amber-50 text-amber-900'
                "
            >
                <p class="flex-1">{{ billingNotice.text }}</p>
                <Link
                    v-if="current?.can.manageBilling && !page.url.startsWith('/organization/billing')"
                    href="/organization/billing"
                    class="font-semibold underline"
                >
                    Abonnement regelen
                </Link>
                <p v-else-if="!current?.can.manageBilling" class="text-xs">
                    Een eigenaar of beheerder kan dit regelen.
                </p>
            </div>
            <FlashMessages class="mb-6" />
            <h1 class="mb-6 text-2xl font-semibold">{{ title }}</h1>
            <slot />
        </main>
    </div>
</template>
