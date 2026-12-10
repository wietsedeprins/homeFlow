<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const page = usePage();
const user = computed(() => page.props.auth.user);
const status = computed(() => page.props.flash.status);

const profile = useForm({
    name: user.value?.name ?? '',
    email: user.value?.email ?? '',
});

const password = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

function updateProfile(): void {
    profile.put('/user/profile-information', { errorBag: 'updateProfileInformation', preserveScroll: true });
}

function updatePassword(): void {
    password.put('/user/password', {
        errorBag: 'updatePassword',
        preserveScroll: true,
        onFinish: () => password.reset(),
    });
}
</script>

<template>
    <AppLayout title="Profiel">
        <div class="grid max-w-xl gap-8">
            <form class="space-y-4 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="updateProfile">
                <h2 class="font-semibold">Persoonlijke gegevens</h2>
                <TextInput
                    id="name"
                    v-model="profile.name"
                    label="Naam"
                    autocomplete="name"
                    required
                    :error="profile.errors.name"
                />
                <TextInput
                    id="email"
                    v-model="profile.email"
                    label="E-mailadres"
                    type="email"
                    autocomplete="email"
                    required
                    hint="Wijzig je je e-mailadres, dan moet je het nieuwe adres eerst bevestigen."
                    :error="profile.errors.email"
                />
                <AppButton :disabled="profile.processing">Opslaan</AppButton>
                <p v-if="status === 'profile-information-updated'" role="status" class="text-sm text-teal-800">
                    Opgeslagen.
                </p>
            </form>

            <form class="space-y-4 rounded-lg border border-slate-200 bg-white p-6" @submit.prevent="updatePassword">
                <h2 class="font-semibold">Wachtwoord wijzigen</h2>
                <p class="text-sm text-slate-600">Na het wijzigen word je op je andere toestellen afgemeld.</p>
                <TextInput
                    id="current_password"
                    v-model="password.current_password"
                    label="Huidig wachtwoord"
                    type="password"
                    autocomplete="current-password"
                    required
                    :error="password.errors.current_password"
                />
                <TextInput
                    id="new_password"
                    v-model="password.password"
                    label="Nieuw wachtwoord"
                    type="password"
                    autocomplete="new-password"
                    required
                    hint="Minstens 12 tekens."
                    :error="password.errors.password"
                />
                <TextInput
                    id="new_password_confirmation"
                    v-model="password.password_confirmation"
                    label="Nieuw wachtwoord bevestigen"
                    type="password"
                    autocomplete="new-password"
                    required
                    :error="password.errors.password_confirmation"
                />
                <AppButton :disabled="password.processing">Wachtwoord wijzigen</AppButton>
                <p v-if="status === 'password-updated'" role="status" class="text-sm text-teal-800">
                    Je wachtwoord is gewijzigd.
                </p>
            </form>
        </div>
    </AppLayout>
</template>
