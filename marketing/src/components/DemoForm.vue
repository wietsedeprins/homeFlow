<script setup lang="ts">
import { fetchPlans, sendDemoRequest, type Option } from '@/api';
import { onMounted, reactive, ref } from 'vue';

const privacyUrl = import.meta.env.VITE_PRIVACY_URL ?? '';

const sectors = ref<Option[]>([]);
const form = reactive({ name: '', email: '', company: '', phone: '', sector: '', message: '', website: '' });
const errors = ref<Record<string, string[]>>({});
const state = ref<'idle' | 'sending' | 'sent' | 'error' | 'tooMany'>('idle');

onMounted(async () => {
    try {
        sectors.value = (await fetchPlans()).sectors;
    } catch {
        sectors.value = [{ value: 'other', label: 'Iets anders' }];
    }
});

async function submit(): Promise<void> {
    state.value = 'sending';
    errors.value = {};
    const result = await sendDemoRequest({ ...form });

    if (result.ok) {
        state.value = 'sent';
        return;
    }

    if ('errors' in result) {
        errors.value = result.errors;
        state.value = 'idle';
        return;
    }

    state.value = 'tooMany' in result ? 'tooMany' : 'error';
}

function error(field: string): string | undefined {
    return errors.value[field]?.[0];
}

const inputClass =
    'mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-slate-900 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/30 focus:outline-none';
</script>

<template>
    <div v-if="state === 'sent'" role="status" class="rounded-2xl bg-teal-50 p-8 text-center text-teal-900">
        <p class="text-lg font-semibold">Bedankt, we hebben je aanvraag ontvangen.</p>
        <p class="mt-2">We nemen contact met je op om een moment voor de demo af te spreken.</p>
    </div>

    <form v-else class="grid gap-5 sm:grid-cols-2" novalidate @submit.prevent="submit">
        <label class="block">
            <span class="text-sm font-medium text-slate-800">Naam</span>
            <input
                v-model="form.name"
                :class="inputClass"
                name="name"
                autocomplete="name"
                required
                maxlength="100"
                :aria-invalid="!!error('name')"
            />
            <span v-if="error('name')" class="mt-1 block text-sm text-red-700">{{ error('name') }}</span>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-800">Bedrijf</span>
            <input
                v-model="form.company"
                :class="inputClass"
                name="company"
                autocomplete="organization"
                required
                maxlength="150"
                :aria-invalid="!!error('company')"
            />
            <span v-if="error('company')" class="mt-1 block text-sm text-red-700">{{ error('company') }}</span>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-800">E-mailadres</span>
            <input
                v-model="form.email"
                :class="inputClass"
                type="email"
                name="email"
                autocomplete="email"
                required
                maxlength="255"
                :aria-invalid="!!error('email')"
            />
            <span v-if="error('email')" class="mt-1 block text-sm text-red-700">{{ error('email') }}</span>
        </label>
        <label class="block">
            <span class="text-sm font-medium text-slate-800"
                >Telefoon <span class="text-slate-500">(optioneel)</span></span
            >
            <input
                v-model="form.phone"
                :class="inputClass"
                type="tel"
                name="phone"
                autocomplete="tel"
                maxlength="40"
                :aria-invalid="!!error('phone')"
            />
            <span v-if="error('phone')" class="mt-1 block text-sm text-red-700">{{ error('phone') }}</span>
        </label>
        <label class="block sm:col-span-2">
            <span class="text-sm font-medium text-slate-800">Activiteit</span>
            <select v-model="form.sector" :class="inputClass" name="sector" required :aria-invalid="!!error('sector')">
                <option value="" disabled>Kies je activiteit</option>
                <option v-for="sector in sectors" :key="sector.value" :value="sector.value">{{ sector.label }}</option>
            </select>
            <span v-if="error('sector')" class="mt-1 block text-sm text-red-700">{{ error('sector') }}</span>
        </label>
        <label class="block sm:col-span-2">
            <span class="text-sm font-medium text-slate-800"
                >Bericht <span class="text-slate-500">(optioneel)</span></span
            >
            <textarea
                v-model="form.message"
                :class="inputClass"
                name="message"
                rows="4"
                maxlength="2000"
                :aria-invalid="!!error('message')"
            ></textarea>
            <span v-if="error('message')" class="mt-1 block text-sm text-red-700">{{ error('message') }}</span>
        </label>

        <!-- Honeypot: hidden from people and screen readers; bots fill it in. -->
        <div class="hidden" aria-hidden="true">
            <label>Website <input v-model="form.website" name="website" tabindex="-1" autocomplete="off" /></label>
        </div>

        <div class="sm:col-span-2">
            <p class="text-sm text-slate-600">
                We gebruiken je gegevens alleen om je aanvraag te beantwoorden.
                <a v-if="privacyUrl" :href="privacyUrl" class="text-teal-800 underline">Privacyverklaring</a>
            </p>
            <p v-if="state === 'error'" role="alert" class="mt-3 text-sm text-red-700">
                Versturen is niet gelukt. Probeer het later opnieuw.
            </p>
            <p v-if="state === 'tooMany'" role="alert" class="mt-3 text-sm text-red-700">
                Je hebt al enkele aanvragen verstuurd. Probeer het over een uur opnieuw.
            </p>
            <button
                type="submit"
                class="mt-4 rounded-lg bg-teal-700 px-6 py-3 font-semibold text-white hover:bg-teal-800 disabled:opacity-60"
                :disabled="state === 'sending'"
            >
                {{ state === 'sending' ? 'Versturen…' : 'Demo aanvragen' }}
            </button>
        </div>
    </form>
</template>
