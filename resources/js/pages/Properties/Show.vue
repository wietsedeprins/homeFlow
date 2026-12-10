<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import PropertyFields, { type PropertyFormData } from '@/components/PropertyFields.vue';
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

interface Person {
    id: string;
    name: string;
    email: string | null;
    isYou: boolean;
    roleLabel?: string;
}

interface Option {
    value: string;
    label: string;
}

const props = defineProps<{
    property: PropertyFormData & { id: string; address: string; unit: string | null };
    relation: 'owner' | 'member' | 'organization';
    can: { update: boolean; manageAccess: boolean };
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
    street: props.property.street,
    house_number: props.property.house_number,
    unit: props.property.unit ?? '',
    postal_code: props.property.postal_code,
    city: props.property.city,
    country_code: props.property.country_code,
});

const invite = useForm({ email: '', role: 'family' });
const share = useForm({ email: '', permission: 'view', expires_on: '' });

const minExpiry = new Date(Date.now() + 86_400_000).toISOString().slice(0, 10);

function saveDetails(): void {
    details.put(base.value, { preserveScroll: true });
}

function sendInvitation(): void {
    invite.post(`${base.value}/invitations`, { preserveScroll: true, onSuccess: () => invite.reset('email') });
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

        <p v-if="sharedVia" class="mb-6 rounded-md bg-sky-50 px-4 py-3 text-sm text-sky-900">
            Gedeeld met {{ sharedVia.organizationName }} · {{ sharedVia.permission }}
            <template v-if="sharedVia.expiresAt"> · tot {{ date.format(new Date(sharedVia.expiresAt)) }}</template>
        </p>

        <section class="max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="mb-4 font-semibold">Gegevens</h2>
            <form v-if="can.update" class="space-y-4" @submit.prevent="saveDetails">
                <PropertyFields v-model:form="details" />
                <AppButton :disabled="details.processing">Opslaan</AppButton>
            </form>
            <dl v-else class="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
                <dt class="text-slate-600">Naam</dt>
                <dd>{{ property.name }}</dd>
                <dt class="text-slate-600">Adres</dt>
                <dd>{{ property.address }}</dd>
            </dl>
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
                        @click="confirmDelete(`Toegang van ${member.name} intrekken?`, `${base}/members/${member.id}`)"
                    >
                        Verwijderen
                    </AppButton>
                </li>
            </ul>

            <form
                v-if="can.manageAccess && roleOptions"
                class="mt-4 grid gap-4 rounded-lg border border-slate-200 bg-white p-6 sm:grid-cols-[1fr_11rem_auto] sm:items-start"
                @submit.prevent="sendInvitation"
            >
                <p class="text-sm text-slate-600 sm:col-span-3">
                    Nodig een mede-eigenaar of bewoner uit. Eigenaars hebben dezelfde rechten als jij; gezinsleden,
                    bewoners en huurders kunnen alleen lezen. De uitnodiging is {{ invitationExpireHours }} uur geldig.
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
                <li v-for="grant in grants" :key="grant.id" class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center">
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
                class="mt-4 grid gap-4 rounded-lg border border-slate-200 bg-white p-6 sm:grid-cols-2"
                @submit.prevent="shareWithCompany"
            >
                <p class="text-sm text-slate-600 sm:col-span-2">
                    Deel deze woning met een installateur of ander bedrijf. Een eigenaar of beheerder van dat bedrijf
                    moet de uitnodiging aanvaarden; pas dan krijgt het bedrijf toegang. Je kunt de toegang altijd
                    intrekken.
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

        <section
            v-if="relation !== 'organization'"
            class="mt-8 max-w-2xl rounded-lg border border-red-200 bg-white p-6"
        >
            <h2 class="font-semibold">Toegang opgeven</h2>
            <p class="mt-1 text-sm text-slate-600">
                Je verliest meteen de toegang tot deze woning. Ben je de laatste eigenaar, nodig dan eerst een andere
                eigenaar uit.
            </p>
            <AppButton type="button" variant="danger" class="mt-4" @click="leave">Toegang opgeven</AppButton>
        </section>
    </AppLayout>
</template>
