<script setup lang="ts">
definePageMeta({ layout: 'site' });

const { data: content } = await useContent<{ title?: string; items?: string[]; paragraph?: string; phone?: { label?: string; placeholder?: string }; button1?: string; button2?: string; notes?: string[] }>('whatsapp.json', {});
useSeoMeta({ title: 'WhatsApp notifications', robots: 'noindex' });

const api = useLaravel();
const { body: guarded } = usePublicForm();
// The number this visitor has confirmed (by a texted code, or the mobile on their signed-in account).
const { data: mine, refresh } = await useAsyncData('whatsapp:mine', () => api<{ phone: string | null; opted_in: boolean | null }>('/api/whatsapp').catch(() => ({ phone: null, opted_in: null })));

const phone = ref(mine.value?.phone ?? '');
const code = ref('');
const codeSent = ref(false);
const busy = ref(false);
const error = ref('');
const notice = ref('');
const digits = computed(() => phone.value.replace(/\D+/g, ''));
const confirmed = computed(() => !!mine.value?.phone && mine.value.phone === digits.value);
onMounted(ensureCsrfCookie);

async function run(action: () => Promise<void>) {
    error.value = '';
    notice.value = '';
    busy.value = true;
    try {
        await ensureCsrfCookie();
        await action();
    } catch (e: any) {
        error.value = errorText(e);
    } finally {
        busy.value = false;
    }
}

const sendCode = () => run(async () => {
    await api('/sendotp', { method: 'POST', body: await guarded({ mobile: digits.value }) });
    codeSent.value = true;
    notice.value = `We texted a code to ${phone.value}.`;
});

const checkCode = () => run(async () => {
    const res = await api<{ validated?: boolean } | string>('/validateotp', { method: 'POST', body: { mobile: digits.value, otp: code.value } });
    if (typeof res === 'string' || !res.validated) throw { data: { message: 'That code is not right.' } };
    code.value = '';
    codeSent.value = false;
    await refresh();
});

const choose = (optedIn: boolean) => run(async () => {
    const res = await api<{ opted_in: boolean }>('/api/whatsapp', { method: 'POST', body: { phone: digits.value, opted_in: optedIn } });
    if (mine.value) mine.value.opted_in = res.opted_in;
    notice.value = res.opted_in ? 'Done. You will get WhatsApp messages from us.' : 'Done. You will not get WhatsApp messages from us.';
});
</script>

<template>
    <v-container class="py-12" style="max-width: 760px">
        <h1 class="text-h4 mb-4">{{ content.title || 'WhatsApp notifications' }}</h1>
        <ul class="mb-4">
            <li v-for="(item, i) in content.items ?? []" :key="i">{{ item }}</li>
        </ul>
        <p class="mb-6">{{ content.paragraph }}</p>

        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
        <v-alert v-if="notice" type="info" variant="tonal" density="compact" class="mb-4">{{ notice }}</v-alert>

        <v-text-field v-model="phone" :label="content.phone?.label || 'Mobile number with country code'" :placeholder="content.phone?.placeholder" variant="outlined" type="tel" inputmode="tel" />
        <p v-for="(note, i) in content.notes ?? []" :key="i" class="text-caption">{{ note }}</p>

        <template v-if="confirmed">
            <p class="my-4">
                <strong>{{ mine?.opted_in ? 'You get WhatsApp messages from us on this number.' : 'You do not get WhatsApp messages from us on this number.' }}</strong>
            </p>
            <v-btn color="success" variant="flat" class="mr-2" :loading="busy" :disabled="mine?.opted_in === true" @click="choose(true)">{{ content.button1 || 'Opt in' }}</v-btn>
            <v-btn variant="outlined" :loading="busy" :disabled="mine?.opted_in === false" @click="choose(false)">{{ content.button2 || 'Opt out' }}</v-btn>
            <p class="mt-4 text-caption">You can also send STOP to our WhatsApp number at any time.</p>
        </template>
        <template v-else>
            <p class="my-4">To change your choice, confirm the number with a code we text to it.</p>
            <v-btn v-if="!codeSent" variant="tonal" :loading="busy" :disabled="!/^[0-9]{6,15}$/.test(digits)" @click="sendCode">Text me a code</v-btn>
            <div v-else class="d-flex ga-2 align-start">
                <v-text-field v-model="code" label="Code from the text message" inputmode="numeric" variant="outlined" density="compact" style="max-width: 240px" />
                <v-btn color="primary" variant="flat" :loading="busy" :disabled="!code" @click="checkCode">Confirm</v-btn>
            </div>
        </template>
    </v-container>
</template>
