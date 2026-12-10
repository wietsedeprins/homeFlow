<script setup lang="ts">
import AppButton from '@/components/AppButton.vue';
import TextInput from '@/components/TextInput.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    twoFactor: {
        confirmed: boolean;
        pending: boolean;
        required: boolean;
        qrCode: string | null;
        secret: string | null;
        recoveryCodes: string[] | null;
    };
}>();

const page = usePage();
const status = computed(() => page.props.flash.status);
const busy = ref(false);
const disableError = ref<string | null>(null);

const confirmForm = useForm({ code: '' });

function enable(): void {
    busy.value = true;
    router.post('/user/two-factor-authentication', {}, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

function confirm(): void {
    confirmForm.post('/user/confirmed-two-factor-authentication', {
        errorBag: 'confirmTwoFactorAuthentication',
        preserveScroll: true,
        onFinish: () => confirmForm.reset(),
    });
}

function regenerate(): void {
    busy.value = true;
    router.post('/user/two-factor-recovery-codes', {}, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

function disable(): void {
    if (!window.confirm('Tweestapsverificatie uitschakelen?')) {
        return;
    }
    busy.value = true;
    disableError.value = null;
    router.delete('/user/two-factor-authentication', {
        errorBag: 'disableTwoFactorAuthentication',
        preserveScroll: true,
        onError: (errors) => (disableError.value = errors.two_factor ?? null),
        onFinish: () => (busy.value = false),
    });
}
</script>

<template>
    <AppLayout title="Beveiliging">
        <div class="grid max-w-xl gap-8">
            <section class="space-y-4 rounded-lg border border-slate-200 bg-white p-6">
                <h2 class="font-semibold">Tweestapsverificatie</h2>
                <p class="text-sm text-slate-600">
                    Bij het aanmelden vragen we naast je wachtwoord een code uit een authenticator-app op je telefoon.
                </p>
                <p
                    v-if="props.twoFactor.required && !props.twoFactor.confirmed"
                    role="alert"
                    class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900"
                >
                    Als eigenaar of beheerder van een organisatie is tweestapsverificatie verplicht.
                </p>

                <template v-if="props.twoFactor.confirmed">
                    <p role="status" class="text-sm font-medium text-teal-800">Tweestapsverificatie staat aan.</p>

                    <div v-if="props.twoFactor.recoveryCodes" class="space-y-2">
                        <p class="text-sm text-slate-700">
                            Bewaar deze herstelcodes op een veilige plaats. Ben je je telefoon kwijt, dan kun je je met
                            een herstelcode aanmelden. Elke code werkt één keer. Je ziet ze hier maar één keer.
                        </p>
                        <ul class="grid grid-cols-2 gap-1 rounded-md bg-slate-50 p-3 font-mono text-sm">
                            <li v-for="code in props.twoFactor.recoveryCodes" :key="code">{{ code }}</li>
                        </ul>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <AppButton type="button" variant="secondary" :disabled="busy" @click="regenerate">
                            Nieuwe herstelcodes maken
                        </AppButton>
                        <AppButton
                            v-if="!props.twoFactor.required"
                            type="button"
                            variant="danger"
                            :disabled="busy"
                            @click="disable"
                        >
                            Uitschakelen
                        </AppButton>
                    </div>
                    <p v-if="disableError" role="alert" class="text-sm text-red-700">{{ disableError }}</p>
                </template>

                <template v-else-if="props.twoFactor.pending">
                    <ol class="list-decimal space-y-1 pl-5 text-sm text-slate-700">
                        <li>
                            Scan de QR-code met een authenticator-app (bijvoorbeeld een app van je telefoon of
                            wachtwoordbeheerder).
                        </li>
                        <li>Geef de code van 6 cijfers in die de app toont.</li>
                    </ol>
                    <img
                        v-if="props.twoFactor.qrCode"
                        :src="props.twoFactor.qrCode"
                        alt="QR-code voor je authenticator-app"
                        class="h-48 w-48 rounded-md border border-slate-200 bg-white p-2"
                    />
                    <p v-if="props.twoFactor.secret" class="text-sm text-slate-600">
                        Kun je niet scannen? Geef deze sleutel in:
                        <code class="font-mono break-all text-slate-900">{{ props.twoFactor.secret }}</code>
                    </p>
                    <form class="space-y-4" @submit.prevent="confirm">
                        <TextInput
                            id="code"
                            v-model="confirmForm.code"
                            label="Code uit de app"
                            autocomplete="one-time-code"
                            required
                            :error="confirmForm.errors.code"
                        />
                        <AppButton :disabled="confirmForm.processing">Bevestigen en inschakelen</AppButton>
                    </form>
                </template>

                <template v-else>
                    <AppButton type="button" :disabled="busy" @click="enable">Tweestapsverificatie instellen</AppButton>
                    <p
                        v-if="status === 'two-factor-authentication-disabled'"
                        role="status"
                        class="text-sm text-slate-700"
                    >
                        Tweestapsverificatie is uitgeschakeld.
                    </p>
                </template>
            </section>
        </div>
    </AppLayout>
</template>
