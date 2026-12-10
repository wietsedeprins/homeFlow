<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import SelectInput from '@/components/SelectInput.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { OrganizationRole, RoleOption } from '@/types';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

interface Member {
    id: string;
    name: string;
    email: string | null;
    role: OrganizationRole;
    roleLabel: string;
    isYou: boolean;
    can: { update: boolean; remove: boolean };
}

interface Invitation {
    id: string;
    email: string;
    roleLabel: string;
    expiresAt: string;
    isExpired: boolean;
    can: { revoke: boolean };
}

const props = defineProps<{
    members: Member[];
    invitations: Invitation[];
    canManage: boolean;
    assignableRoles: RoleOption[];
    invitationExpireHours: number;
}>();

const page = usePage();
const errors = computed(() => page.props.errors);

const invite = useForm({
    email: '',
    role: (props.assignableRoles.find((role) => role.value === 'technician') ?? props.assignableRoles[0])?.value ?? '',
});

const roles = reactive<Record<string, string>>(
    Object.fromEntries(props.members.map((member) => [member.id, member.role])),
);

const dateFormat = new Intl.DateTimeFormat('nl-BE', { dateStyle: 'medium', timeStyle: 'short' });

function formatDate(iso: string): string {
    return dateFormat.format(new Date(iso));
}

function sendInvitation(): void {
    invite.post('/organization/invitations', {
        preserveScroll: true,
        onSuccess: () => invite.reset('email'),
    });
}

function changeRole(member: Member): void {
    router.patch(`/organization/members/${member.id}`, { role: roles[member.id] }, { preserveScroll: true });
}

function removeMember(member: Member): void {
    if (window.confirm(`${member.name} verwijderen uit de organisatie? De toegang stopt meteen.`)) {
        router.delete(`/organization/members/${member.id}`, { preserveScroll: true });
    }
}

function revokeInvitation(invitation: Invitation): void {
    if (window.confirm(`Uitnodiging voor ${invitation.email} intrekken?`)) {
        router.delete(`/organization/invitations/${invitation.id}`, { preserveScroll: true });
    }
}
</script>

<template>
    <AppLayout title="Medewerkers">
        <p
            v-if="errors.member || errors.role || errors.invitation"
            role="alert"
            class="mb-4 rounded-md bg-red-50 px-4 py-3 text-sm text-red-800"
        >
            {{ errors.member ?? errors.role ?? errors.invitation }}
        </p>

        <section v-if="canManage" class="mb-8 max-w-2xl rounded-lg border border-slate-200 bg-white p-6">
            <h2 class="font-semibold">Medewerker uitnodigen</h2>
            <p class="mt-1 text-sm text-slate-600">
                De uitnodiging is {{ invitationExpireHours }} uur geldig en kan alleen worden aanvaard met dit
                e-mailadres.
            </p>
            <form class="mt-4 grid gap-4 sm:grid-cols-[1fr_12rem_auto] sm:items-start" @submit.prevent="sendInvitation">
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
                    label="Rol"
                    :options="assignableRoles"
                    :error="invite.errors.role"
                />
                <AppButton class="sm:mt-6" :disabled="invite.processing">Uitnodigen</AppButton>
            </form>
        </section>

        <section>
            <h2 class="mb-3 font-semibold">Leden ({{ members.length }})</h2>
            <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                <li
                    v-for="member in members"
                    :key="member.id"
                    class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center"
                >
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">
                            {{ member.name }}
                            <span v-if="member.isYou" class="text-sm font-normal text-slate-500">(jij)</span>
                        </p>
                        <p v-if="member.email" class="truncate text-sm text-slate-600">{{ member.email }}</p>
                    </div>
                    <div v-if="member.can.update" class="flex flex-wrap items-center gap-2">
                        <SelectInput
                            :id="`role_${member.id}`"
                            v-model="roles[member.id]!"
                            :label="`Rol van ${member.name}`"
                            sr-only-label
                            :options="assignableRoles"
                        />
                        <AppButton
                            type="button"
                            variant="secondary"
                            :disabled="roles[member.id] === member.role"
                            @click="changeRole(member)"
                        >
                            Wijzigen
                        </AppButton>
                        <AppButton
                            v-if="member.can.remove"
                            type="button"
                            variant="danger"
                            @click="removeMember(member)"
                        >
                            Verwijderen
                        </AppButton>
                    </div>
                    <span v-else class="text-sm text-slate-700">{{ member.roleLabel }}</span>
                </li>
            </ul>
        </section>

        <section v-if="canManage" class="mt-8">
            <h2 class="mb-3 font-semibold">Openstaande uitnodigingen</h2>
            <p v-if="invitations.length === 0" class="text-sm text-slate-600">
                Er zijn geen openstaande uitnodigingen.
            </p>
            <ul v-else class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white">
                <li
                    v-for="invitation in invitations"
                    :key="invitation.id"
                    class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ invitation.email }}</p>
                        <p class="text-sm text-slate-600">
                            {{ invitation.roleLabel }} ·
                            <span v-if="invitation.isExpired" class="text-red-700"
                                >verlopen op {{ formatDate(invitation.expiresAt) }}</span
                            >
                            <span v-else>geldig tot {{ formatDate(invitation.expiresAt) }}</span>
                        </p>
                    </div>
                    <AppButton
                        v-if="invitation.can.revoke"
                        type="button"
                        variant="secondary"
                        @click="revokeInvitation(invitation)"
                    >
                        Intrekken
                    </AppButton>
                </li>
            </ul>
        </section>
    </AppLayout>
</template>
