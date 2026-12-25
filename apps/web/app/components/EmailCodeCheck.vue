<script setup lang="ts">
/**
 * Confirms a visitor's email address with a six-digit code before a public form is sent.
 * Signed-in people never see it. Emits "update:verified" once the code is right.
 */
const props = defineProps<{ email: string; prepare: (fields: Record<string, unknown>) => Promise<Record<string, unknown>> }>();
const verified = defineModel<boolean>('verified', { default: false });

const api = useLaravel();
const sent = ref(false);
const code = ref('');
const busy = ref(false);
const error = ref('');
const sentTo = ref('');
const emailOk = computed(() => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(props.email.trim()));

// A different address needs its own code.
watch(() => props.email.trim().toLowerCase(), (now) => {
    if (sentTo.value && now !== sentTo.value) {
        verified.value = false;
        sent.value = false;
        code.value = '';
    }
});

async function send() {
    error.value = '';
    busy.value = true;
    try {
        await ensureCsrfCookie();
        await api('/sendemail', { method: 'POST', body: await props.prepare({ email: props.email.trim() }) });
        sent.value = true;
        sentTo.value = props.email.trim().toLowerCase();
    } catch (e: any) {
        error.value = errorText(e, 'We could not send a code. Check the address and try again.');
    } finally {
        busy.value = false;
    }
}

async function check() {
    error.value = '';
    busy.value = true;
    try {
        await ensureCsrfCookie();
        const res = await api<{ validated: boolean }>('/validateemail', { method: 'POST', body: { emailotp: code.value.trim() } });
        if (res.validated) verified.value = true;
        else error.value = 'That code is not right, or it has expired. You can ask for a new one.';
    } catch (e: any) {
        error.value = errorText(e);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="mb-4">
        <v-alert v-if="verified" type="success" variant="tonal" density="compact">Your email address is confirmed.</v-alert>
        <template v-else>
            <p class="text-body-2 mb-2">To stop spam, we email you a code to confirm your address before your message is sent.</p>
            <div class="d-flex flex-wrap ga-2 align-center">
                <v-btn variant="tonal" :disabled="!emailOk || busy" :loading="busy && !sent" @click="send">{{ sent ? 'Send a new code' : 'Email me a code' }}</v-btn>
                <template v-if="sent">
                    <v-text-field v-model="code" label="Six-digit code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" variant="outlined" density="compact" hide-details style="max-width: 180px" />
                    <v-btn color="primary" variant="flat" :disabled="code.trim().length < 6 || busy" :loading="busy && sent" @click="check">Confirm</v-btn>
                </template>
            </div>
            <p v-if="sent" class="text-caption mt-1">We sent a code to {{ email }}. It works for 10 minutes.</p>
            <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mt-2">{{ error }}</v-alert>
        </template>
    </div>
</template>
