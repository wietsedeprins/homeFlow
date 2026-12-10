<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import DocumentList from '@/components/DocumentList.vue';
import MaintenanceTaskList from '@/components/MaintenanceTaskList.vue';
import PropertyFields, { type PropertyFormData } from '@/components/PropertyFields.vue';
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import WorkOrderList from '@/components/WorkOrderList.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { DocumentSummary, MaintenanceTaskSummary, Option, WorkOrderSummary } from '@/types';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

interface Person {
    id: string;
    name: string;
    email: string | null;
    isYou: boolean;
    roleLabel?: string;
}

const props = defineProps<{
    property: Omit<PropertyFormData, 'construction_year' | 'living_area_m2' | 'unit'> & {
        id: string;
        address: string;
        unit: string | null;
        typeLabel: string;
        construction_year: number | null;
        living_area_m2: number | null;
        isArchived: boolean;
        archivedAt: string | null;
        hasOwner: boolean;
    };
    relation: 'owner' | 'member' | 'organization';
    can: {
        update: boolean;
        manageAccess: boolean;
        inviteOwner: boolean;
        archive: boolean;
        restore: boolean;
        createAsset: boolean;
        createDocument: boolean;
        createMaintenancePlan: boolean;
        createWorkOrder: boolean;
    };
    documents: DocumentSummary[];
    maintenanceTasks: MaintenanceTaskSummary[];
    workOrders: WorkOrderSummary[];
    assets: {
        id: string;
        name: string;
        categoryName: string;
        brandModel: string | null;
        statusLabel: string;
        isOutOfService: boolean;
        warrantyUntil: string | null;
        hasValidWarranty: boolean;
        isArchived: boolean;
    }[];
    ownerInvitations?: { id: string; email: string; expiresAt: string; isExpired: boolean }[];
    customers: { id: string; name: string; isArchived: boolean }[] | null;
    typeOptions: Option[];
    countryOptions: Option[];
    sharedVia: { organizationName: string | null; permission: string; expiresAt: string | null } | null;
    people: { owners: Person[]; members: Person[] } | null;
    invitations?: { id: string; email: string; roleLabel: string; expiresAt: string; isExpired: boolean }[];
    grants?: {
        id: string;
        organizationName: string | null;
        invitedEmail: string;
        permission: string;
        expiresAt: string | null;
        status: string;
        statusLabel: string;
        isActive: boolean;
    }[];
    roleOptions?: Option[];
    permissionOptions?: Option[];
    invitationExpireHours?: number;
}>();

const page = usePage();
const errors = computed(() => page.props.errors);
const base = computed(() => `/properties/${props.property.id}`);

const dateTime = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium', timeStyle: 'short' });
const date = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium' });

const details = useForm<PropertyFormData>({
    name: props.property.name,
    property_type: props.property.property_type,
    construction_year: props.property.construction_year?.toString() ?? '',
    living_area_m2: props.property.living_area_m2?.toString() ?? '',
    street: props.property.street,
    house_number: props.property.house_number,
    unit: props.property.unit ?? '',
    postal_code: props.property.postal_code,
    city: props.property.city,
    country_code: props.property.country_code,
});

const invite = useForm({ email: '', role: 'family' });
const ownerInvite = useForm({ email: '', role: 'owner' });
const share = useForm({ email: '', permission: 'view', expires_on: '' });

type TabKey = 'overview' | 'assets' | 'documents' | 'maintenance' | 'work-orders' | 'access';

// Each tab only exists when the user has something to see there; the server decides what that is.
const tabs = computed(() => {
    const list: { key: TabKey; label: string; count?: number }[] = [
        { key: 'overview', label: 'Overzicht' },
        { key: 'assets', label: 'Installaties', count: props.assets.filter((asset) => !asset.isArchived).length },
        { key: 'documents', label: 'Documenten', count: activeDocuments.value },
        { key: 'maintenance', label: 'Onderhoud', count: props.maintenanceTasks.length },
    ];

    if (props.workOrders.length > 0 || props.can.createWorkOrder) {
        list.push({ key: 'work-orders', label: 'Werkorders', count: openWorkOrders.value });
    }

    if (
        props.can.inviteOwner ||
        props.people ||
        props.can.manageAccess ||
        props.can.archive ||
        props.relation !== 'organization'
    ) {
        list.push({ key: 'access', label: 'Toegang' });
    }

    return list;
});

const activeDocuments = computed(() => props.documents.filter((document) => !document.isArchived).length);
const openWorkOrders = computed(() => props.workOrders.filter((order) => order.isOpen).length);
const overdueTasks = computed(() => props.maintenanceTasks.filter((task) => task.isOverdue).length);
const nextTask = computed(() => props.maintenanceTasks[0] ?? null);

function tabFromUrl(url: string): TabKey {
    const requested = new URL(url, 'http://localhost').searchParams.get('tab');

    return tabs.value.find((tab) => tab.key === requested)?.key ?? 'overview';
}

const activeTab = ref<TabKey>(tabFromUrl(page.url));

// Keep the tab in the address bar, so reload, back and shared links open the same tab.
watch(activeTab, (tab) => {
    const url = new URL(window.location.href);

    if (tab === 'overview') {
        url.searchParams.delete('tab');
    } else {
        url.searchParams.set('tab', tab);
    }

    window.history.replaceState(window.history.state, '', url);
});

function selectTab(tab: TabKey): void {
    activeTab.value = tab;
}

function onTabKeydown(event: KeyboardEvent, index: number): void {
    const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;

    if (step === 0) {
        return;
    }

    event.preventDefault();
    const next = tabs.value[(index + step + tabs.value.length) % tabs.value.length];

    if (next) {
        activeTab.value = next.key;
        document.getElementById(`tab-${next.key}`)?.focus();
    }
}

const minExpiry = new Date(Date.now() + 86_400_000).toISOString().slice(0, 10);

function saveDetails(): void {
    details.put(base.value, { preserveScroll: true });
}

function sendInvitation(): void {
    invite.post(`${base.value}/invitations`, { preserveScroll: true, onSuccess: () => invite.reset('email') });
}

function sendOwnerInvitation(): void {
    ownerInvite.post(`${base.value}/invitations`, {
        preserveScroll: true,
        onSuccess: () => ownerInvite.reset('email'),
    });
}

function archive(): void {
    if (
        window.confirm(
            `${props.property.name} archiveren? Het dossier blijft bewaard maar kan niet meer gewijzigd worden.`,
        )
    ) {
        router.post(`${base.value}/archive`, {}, { preserveScroll: true });
    }
}

function restore(): void {
    router.post(`${base.value}/restore`, {}, { preserveScroll: true });
}

function shareWithCompany(): void {
    share.post(`${base.value}/access-grants`, { preserveScroll: true, onSuccess: () => share.reset() });
}

function confirmDelete(message: string, url: string): void {
    if (window.confirm(message)) {
        router.delete(url, { preserveScroll: true });
    }
}

function leave(): void {
    if (window.confirm(`Wil je je toegang tot ${props.property.name} echt opgeven?`)) {
        router.post(`${base.value}/leave`);
    }
}
</script>

<template>
    <AppLayout :title="property.name">
        <p class="-mt-4 mb-6 text-slate-600">{{ property.address }}</p>

        <p
            v-if="errors.owner || errors.member || errors.invitation || errors.grant"
            role="alert"
            class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800"
        >
            {{ errors.owner ?? errors.member ?? errors.invitation ?? errors.grant }}
        </p>

        <div
            v-if="property.isArchived"
            role="status"
            class="mb-6 flex flex-col gap-3 rounded-md bg-slate-100 px-4 py-3 text-sm text-slate-800 sm:flex-row sm:items-center"
        >
            <p class="flex-1">
                Deze woning is gearchiveerd<template v-if="property.archivedAt">
                    op {{ date.format(new Date(property.archivedAt)) }}</template
                >. Je kan het dossier bekijken, maar niet wijzigen of delen.
            </p>
            <AppButton v-if="can.restore" type="button" variant="secondary" @click="restore">Herstellen</AppButton>
        </div>

        <p
            v-if="!property.isArchived && !property.hasOwner && relation === 'organization'"
            class="mb-6 rounded-md bg-amber-50 px-4 py-3 text-sm text-amber-900"
        >
            Deze woning heeft nog geen eigenaar in HomeFlow. Nodig de eigenaar uit: zodra die aanvaardt, beslist de
            eigenaar wie toegang heeft.
        </p>

        <p v-if="customers && customers.length > 0" class="mb-6 text-sm text-slate-700">
            Klant:
            <template v-for="(customer, index) in customers" :key="customer.id">
                <template v-if="index > 0">, </template>
                <Link :href="`/customers/${customer.id}`" class="font-medium text-teal-800 underline">{{
                    customer.name
                }}</Link>
                <span v-if="customer.isArchived" class="text-slate-500"> (gearchiveerd)</span>
            </template>
        </p>

        <p v-if="sharedVia" class="mb-6 rounded-md bg-sky-50 px-4 py-3 text-sm text-sky-900">
            Gedeeld met {{ sharedVia.organizationName }} · {{ sharedVia.permission }}
            <template v-if="sharedVia.expiresAt"> · tot {{ date.format(new Date(sharedVia.expiresAt)) }}</template>
        </p>

        <div class="-mx-4 mb-6 overflow-x-auto border-b border-slate-200 px-4 sm:mx-0 sm:px-0">
            <div role="tablist" aria-label="Onderdelen van het dossier" class="flex min-w-max gap-1">
                <button
                    v-for="(tab, index) in tabs"
                    :id="`tab-${tab.key}`"
                    :key="tab.key"
                    type="button"
                    role="tab"
                    :aria-selected="activeTab === tab.key"
                    :aria-controls="`panel-${tab.key}`"
                    :tabindex="activeTab === tab.key ? 0 : -1"
                    class="-mb-px border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap"
                    :class="
                        activeTab === tab.key
                            ? 'border-teal-700 text-teal-800'
                            : 'border-transparent text-slate-600 hover:text-slate-900'
                    "
                    @click="selectTab(tab.key)"
                    @keydown="onTabKeydown($event, index)"
                >
                    {{ tab.label }}
                    <span v-if="tab.count" class="ml-1 rounded-full bg-slate-100 px-1.5 text-xs text-slate-700">{{
                        tab.count
                    }}</span>
                </button>
            </div>
        </div>

        <div v-show="activeTab === 'overview'" id="panel-overview" role="tabpanel" aria-labelledby="tab-overview">
            <div class="mb-6 grid max-w-2xl grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                <button
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white p-3 text-left hover:border-teal-400"
                    @click="selectTab('assets')"
                >
                    <p class="text-slate-600">Installaties</p>
                    <p class="text-lg font-semibold">{{ tabs.find((tab) => tab.key === 'assets')?.count ?? 0 }}</p>
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white p-3 text-left hover:border-teal-400"
                    @click="selectTab('documents')"
                >
                    <p class="text-slate-600">Documenten</p>
                    <p class="text-lg font-semibold">{{ activeDocuments }}</p>
                </button>
                <button
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white p-3 text-left hover:border-teal-400"
                    @click="selectTab('maintenance')"
                >
                    <p class="text-slate-600">Onderhoud te laat</p>
                    <p class="text-lg font-semibold" :class="overdueTasks > 0 && 'text-red-700'">{{ overdueTasks }}</p>
                </button>
                <button
                    v-if="tabs.some((tab) => tab.key === 'work-orders')"
                    type="button"
                    class="rounded-lg border border-slate-200 bg-white p-3 text-left hover:border-teal-400"
                    @click="selectTab('work-orders')"
                >
                    <p class="text-slate-600">Open werkorders</p>
                    <p class="text-lg font-semibold">{{ openWorkOrders }}</p>
                </button>
            </div>

            <p
                v-if="nextTask"
                class="mb-6 max-w-2xl rounded-md px-4 py-3 text-sm"
                :class="nextTask.isOverdue ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-900'"
            >
                <span class="font-medium">{{ nextTask.isOverdue ? 'Te laat:' : 'Volgend onderhoud:' }}</span>
                {{ nextTask.title }} · {{ date.format(new Date(nextTask.dueOn)) }}
            </p>

            <section class="max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="mb-4 font-semibold">Gegevens</h2>
                <form v-if="can.update" class="space-y-4" @submit.prevent="saveDetails">
                    <PropertyFields
                        v-model:form="details"
                        :type-options="typeOptions"
                        :country-options="countryOptions"
                    />
                    <AppButton :disabled="details.processing">Opslaan</AppButton>
                </form>
                <dl v-else class="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
                    <dt class="text-slate-600">Naam</dt>
                    <dd>{{ property.name }}</dd>
                    <dt class="text-slate-600">Type</dt>
                    <dd>{{ property.typeLabel }}</dd>
                    <dt class="text-slate-600">Adres</dt>
                    <dd>{{ property.address }}</dd>
                    <template v-if="property.construction_year">
                        <dt class="text-slate-600">Bouwjaar</dt>
                        <dd>{{ property.construction_year }}</dd>
                    </template>
                    <template v-if="property.living_area_m2">
                        <dt class="text-slate-600">Oppervlakte</dt>
                        <dd>{{ property.living_area_m2 }} m²</dd>
                    </template>
                </dl>
            </section>
        </div>

        <div v-show="activeTab === 'assets'" id="panel-assets" role="tabpanel" aria-labelledby="tab-assets">
            <section class="max-w-2xl">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Installaties</h2>
                    <Link
                        v-if="can.createAsset"
                        :href="`${base}/assets/create`"
                        class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                    >
                        Installatie toevoegen
                    </Link>
                </div>
                <p v-if="assets.length === 0" class="text-sm text-slate-600">
                    Er zijn nog geen installaties geregistreerd.
                </p>
                <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                    <li v-for="asset in assets" :key="asset.id" :class="{ 'bg-slate-50': asset.isArchived }">
                        <Link
                            :href="`${base}/assets/${asset.id}`"
                            class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block font-medium" :class="{ 'text-slate-500': asset.isArchived }">
                                    {{ asset.name }}
                                </span>
                                <span class="block truncate text-sm text-slate-600">
                                    {{ [asset.categoryName, asset.brandModel].filter(Boolean).join(' · ') }}
                                </span>
                            </span>
                            <span class="text-sm">
                                <span v-if="asset.isArchived" class="text-slate-500">Gearchiveerd</span>
                                <span v-else-if="asset.isOutOfService" class="text-amber-800">{{
                                    asset.statusLabel
                                }}</span>
                                <span v-else class="text-slate-700">
                                    {{ asset.statusLabel
                                    }}<template v-if="asset.warrantyUntil">
                                        · garantie {{ asset.hasValidWarranty ? 'tot' : 'verlopen' }}
                                        {{ date.format(new Date(`${asset.warrantyUntil}T12:00:00`)) }}</template
                                    >
                                </span>
                            </span>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>

        <div
            v-show="activeTab === 'maintenance'"
            id="panel-maintenance"
            role="tabpanel"
            aria-labelledby="tab-maintenance"
        >
            <section class="max-w-3xl">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Onderhoud</h2>
                    <Link
                        v-if="can.createMaintenancePlan"
                        :href="`${base}/maintenance-plans/create`"
                        class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                    >
                        Onderhoud plannen
                    </Link>
                </div>
                <MaintenanceTaskList
                    :property-id="property.id"
                    :tasks="maintenanceTasks"
                    empty-text="Er is nog geen onderhoud gepland."
                />
            </section>
        </div>

        <div
            v-show="activeTab === 'work-orders'"
            id="panel-work-orders"
            role="tabpanel"
            aria-labelledby="tab-work-orders"
        >
            <section v-if="workOrders.length > 0 || can.createWorkOrder" class="max-w-3xl">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Werkorders</h2>
                    <Link
                        v-if="can.createWorkOrder"
                        :href="`${base}/work-orders/create`"
                        class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                    >
                        Werkorder aanmaken
                    </Link>
                </div>
                <WorkOrderList :work-orders="workOrders" empty-text="Er zijn nog geen werkorders voor deze woning." />
            </section>
        </div>

        <div v-show="activeTab === 'documents'" id="panel-documents" role="tabpanel" aria-labelledby="tab-documents">
            <section class="max-w-3xl">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-semibold">Documenten</h2>
                    <Link
                        v-if="can.createDocument"
                        :href="`${base}/documents/create`"
                        class="rounded-md bg-teal-700 px-4 py-2 text-sm font-semibold text-white hover:bg-teal-800"
                    >
                        Document opladen
                    </Link>
                </div>
                <DocumentList
                    :property-id="property.id"
                    :documents="documents"
                    empty-text="Er zijn nog geen documenten opgeladen."
                />
            </section>
        </div>

        <div
            v-show="activeTab === 'access'"
            id="panel-access"
            role="tabpanel"
            aria-labelledby="tab-access"
            class="[&>section:first-child]:mt-0"
        >
            <section v-if="can.inviteOwner" class="mt-8 max-w-2xl">
                <h2 class="mb-3 font-semibold">Eigenaar uitnodigen</h2>
                <form
                    class="grid gap-4 rounded-lg border border-slate-200 bg-white p-6 sm:grid-cols-[1fr_auto] sm:items-start"
                    @submit.prevent="sendOwnerInvitation"
                >
                    <p class="text-sm text-slate-600 sm:col-span-2">
                        De eigenaar krijgt een e-mail met een persoonlijke link. Na aanvaarding beheert de eigenaar het
                        dossier en de toegang van je organisatie.
                    </p>
                    <TextInput
                        id="owner_email"
                        v-model="ownerInvite.email"
                        label="E-mailadres van de eigenaar"
                        type="email"
                        required
                        :error="ownerInvite.errors.email"
                    />
                    <AppButton class="sm:mt-6" :disabled="ownerInvite.processing">Uitnodigen</AppButton>
                </form>
                <ul
                    v-if="ownerInvitations && ownerInvitations.length > 0"
                    class="mt-4 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white"
                >
                    <li
                        v-for="invitation in ownerInvitations"
                        :key="invitation.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ invitation.email }}</p>
                            <p class="text-sm text-slate-600">
                                <span v-if="invitation.isExpired" class="text-red-700">Verlopen</span>
                                <span v-else>Geldig tot {{ dateTime.format(new Date(invitation.expiresAt)) }}</span>
                            </p>
                        </div>
                        <AppButton
                            type="button"
                            variant="secondary"
                            @click="
                                confirmDelete(
                                    `Uitnodiging voor ${invitation.email} intrekken?`,
                                    `${base}/invitations/${invitation.id}`,
                                )
                            "
                        >
                            Intrekken
                        </AppButton>
                    </li>
                </ul>
            </section>

            <section v-if="people" class="mt-8 max-w-2xl">
                <h2 class="mb-3 font-semibold">Eigenaars en bewoners</h2>
                <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                    <li
                        v-for="owner in people.owners"
                        :key="owner.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ owner.name }}
                                <span v-if="owner.isYou" class="text-sm font-normal text-slate-500">(jij)</span>
                            </p>
                            <p v-if="owner.email" class="truncate text-sm text-slate-600">{{ owner.email }}</p>
                        </div>
                        <span class="text-sm text-slate-700">Eigenaar</span>
                        <AppButton
                            v-if="can.manageAccess && !owner.isYou"
                            type="button"
                            variant="secondary"
                            @click="
                                confirmDelete(
                                    `${owner.name} is dan geen eigenaar meer. Doorgaan?`,
                                    `${base}/owners/${owner.id}`,
                                )
                            "
                        >
                            Verwijderen
                        </AppButton>
                    </li>
                    <li
                        v-for="member in people.members"
                        :key="member.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">
                                {{ member.name }}
                                <span v-if="member.isYou" class="text-sm font-normal text-slate-500">(jij)</span>
                            </p>
                            <p v-if="member.email" class="truncate text-sm text-slate-600">{{ member.email }}</p>
                        </div>
                        <span class="text-sm text-slate-700">{{ member.roleLabel }} · alleen lezen</span>
                        <AppButton
                            v-if="can.manageAccess && !member.isYou"
                            type="button"
                            variant="secondary"
                            @click="
                                confirmDelete(`Toegang van ${member.name} intrekken?`, `${base}/members/${member.id}`)
                            "
                        >
                            Verwijderen
                        </AppButton>
                    </li>
                </ul>

                <form
                    v-if="can.manageAccess && roleOptions && !property.isArchived"
                    class="mt-4 grid gap-4 rounded-lg border border-slate-200 bg-white p-6 sm:grid-cols-[1fr_11rem_auto] sm:items-start"
                    @submit.prevent="sendInvitation"
                >
                    <p class="text-sm text-slate-600 sm:col-span-3">
                        Nodig een mede-eigenaar of bewoner uit. Eigenaars hebben dezelfde rechten als jij; gezinsleden,
                        bewoners en huurders kunnen alleen lezen. De uitnodiging is {{ invitationExpireHours }} uur
                        geldig.
                    </p>
                    <TextInput
                        id="invite_email"
                        v-model="invite.email"
                        label="E-mailadres"
                        type="email"
                        required
                        :error="invite.errors.email"
                    />
                    <SelectInput
                        id="invite_role"
                        v-model="invite.role"
                        label="Als"
                        :options="roleOptions"
                        :error="invite.errors.role"
                    />
                    <AppButton class="sm:mt-6" :disabled="invite.processing">Uitnodigen</AppButton>
                </form>

                <ul
                    v-if="invitations && invitations.length > 0"
                    class="mt-4 divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white"
                >
                    <li
                        v-for="invitation in invitations"
                        :key="invitation.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ invitation.email }}</p>
                            <p class="text-sm text-slate-600">
                                Uitgenodigd als {{ invitation.roleLabel }} ·
                                <span v-if="invitation.isExpired" class="text-red-700">verlopen</span>
                                <span v-else>geldig tot {{ dateTime.format(new Date(invitation.expiresAt)) }}</span>
                            </p>
                        </div>
                        <AppButton
                            type="button"
                            variant="secondary"
                            @click="
                                confirmDelete(
                                    `Uitnodiging voor ${invitation.email} intrekken?`,
                                    `${base}/invitations/${invitation.id}`,
                                )
                            "
                        >
                            Intrekken
                        </AppButton>
                    </li>
                </ul>
            </section>

            <section v-if="can.manageAccess && grants && permissionOptions" class="mt-8 max-w-2xl">
                <h2 class="mb-3 font-semibold">Gedeeld met bedrijven</h2>
                <p v-if="grants.length === 0" class="text-sm text-slate-600">
                    Deze woning is met geen enkel bedrijf gedeeld.
                </p>
                <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                    <li
                        v-for="grant in grants"
                        :key="grant.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                    >
                        <div class="min-w-0 flex-1">
                            <p class="truncate font-medium">{{ grant.organizationName ?? grant.invitedEmail }}</p>
                            <p class="text-sm text-slate-600">
                                {{ grant.permission }} ·
                                <span :class="grant.isActive ? 'text-teal-800' : 'text-slate-600'">{{
                                    grant.statusLabel
                                }}</span>
                                <template v-if="grant.expiresAt">
                                    · tot {{ date.format(new Date(grant.expiresAt)) }}</template
                                >
                            </p>
                        </div>
                        <AppButton
                            type="button"
                            variant="danger"
                            @click="
                                confirmDelete(
                                    'Toegang voor dit bedrijf intrekken? Het verliest meteen de toegang.',
                                    `${base}/access-grants/${grant.id}`,
                                )
                            "
                        >
                            Intrekken
                        </AppButton>
                    </li>
                </ul>

                <form
                    v-if="!property.isArchived"
                    class="mt-4 grid gap-4 rounded-lg border border-slate-200 bg-white p-6 sm:grid-cols-2"
                    @submit.prevent="shareWithCompany"
                >
                    <p class="text-sm text-slate-600 sm:col-span-2">
                        Deel deze woning met een installateur of ander bedrijf. Een eigenaar of beheerder van dat
                        bedrijf moet de uitnodiging aanvaarden; pas dan krijgt het bedrijf toegang. Je kunt de toegang
                        altijd intrekken.
                    </p>
                    <TextInput
                        id="share_email"
                        v-model="share.email"
                        class="sm:col-span-2"
                        label="E-mailadres van je contactpersoon bij het bedrijf"
                        type="email"
                        required
                        :error="share.errors.email"
                    />
                    <SelectInput
                        id="share_permission"
                        v-model="share.permission"
                        label="Rechten"
                        :options="permissionOptions"
                        :error="share.errors.permission"
                    />
                    <div>
                        <label for="share_expires_on" class="block text-sm font-medium text-slate-700"
                            >Einddatum (optioneel)</label
                        >
                        <input
                            id="share_expires_on"
                            v-model="share.expires_on"
                            type="date"
                            :min="minExpiry"
                            class="mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 focus:outline-none"
                        />
                        <p v-if="share.errors.expires_on" class="mt-1 text-sm text-red-600">
                            {{ share.errors.expires_on }}
                        </p>
                    </div>
                    <div class="sm:col-span-2">
                        <AppButton :disabled="share.processing">Uitnodiging versturen</AppButton>
                    </div>
                </form>
            </section>

            <section v-if="can.archive" class="mt-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="font-semibold">Archiveren</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Gebruik archiveren voor een woning die verkocht of niet meer in gebruik is. Niets wordt verwijderd
                    en je kan de woning later herstellen. Bedrijven met toegang zien een gearchiveerde woning niet meer.
                </p>
                <AppButton type="button" variant="secondary" class="mt-4" @click="archive">Woning archiveren</AppButton>
            </section>

            <section
                v-if="relation !== 'organization'"
                class="mt-8 max-w-2xl rounded-lg border border-red-200 bg-white p-6"
            >
                <h2 class="font-semibold">Toegang opgeven</h2>
                <p class="mt-1 text-sm text-slate-600">
                    Je verliest meteen de toegang tot deze woning. Ben je de laatste eigenaar, nodig dan eerst een
                    andere eigenaar uit.
                </p>
                <AppButton type="button" variant="danger" class="mt-4" @click="leave">Toegang opgeven</AppButton>
            </section>
        </div>
    </AppLayout>
</template>
