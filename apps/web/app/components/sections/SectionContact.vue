<script setup lang="ts">
/** The contact area's form. It sends an enquiry, which admins read on the Enquiries screen. */
const p = defineProps<{ props: Record<string, any> }>();

const api = useLaravel();
const { me } = await useMe();
const { guard, body, turnstile } = usePublicForm();
const verified = ref(false);
const needsCode = computed(() => !me.value?.email);
const inputs = computed(() =>
    (p.props.inputs ?? []).filter((i: any) => typeof i?.name === 'string').map((i: any) => ({ name: i.name, label: sText(i.label || i.placeholder) || i.name, type: i.type === 'email' ? 'email' : i.type === 'tel' ? 'tel' : 'text' })),
);
const regions = computed(() => (p.props.region ?? []).map(sText).filter(Boolean));
const types = computed(() => (p.props.inquirytype ?? []).map(sText).filter(Boolean));
const values = reactive<Record<string, string>>({});
const region = ref<string | null>(null);
const kind = ref<string | null>(null);
const message = ref('');
const state = ref<'idle' | 'busy' | 'sent' | 'error'>('idle');
const errorMessage = ref('');

const emailField = computed(() => inputs.value.find((i: any) => i.type === 'email' || /mail/i.test(i.name))?.name);
const emailValue = computed(() => (emailField.value ? values[emailField.value] ?? '' : ''));
const nameText = computed(() =>
    inputs.value
        .filter((i: any) => /name/i.test(i.name))
        .map((i: any) => values[i.name])
        .filter(Boolean)
        .join(' '),
);

async function send() {
    state.value = 'busy';
    try {
        const extra = inputs.value
            .filter((i: any) => i.name !== emailField.value && !/name/i.test(i.name) && values[i.name])
            .map((i: any) => `${i.label}: ${values[i.name]}`);
        if (region.value) extra.push(`Region: ${region.value}`);
        if (kind.value) extra.push(`Enquiry type: ${kind.value}`);
        await ensureCsrfCookie();
        await api('/enquiry', {
            method: 'POST',
            body: await body({ name: nameText.value || 'Website visitor', email: emailValue.value, message: [message.value, ...extra].filter(Boolean).join('\n') }),
        });
        state.value = 'sent';
    } catch (e: any) {
        if (needsEmailCode(e)) verified.value = false;
        errorMessage.value = errorText(e, 'The message could not be sent. Please check your email address and try again.');
        state.value = 'error';
    }
}
</script>

<template>
    <div class="cms-contact" :style="{ background: background(props) }">
        <v-container class="py-12" style="max-width: 860px">
            <h2 v-if="sText(props.title)" class="cms-heading">{{ sText(props.title) }}</h2>
            <p v-if="sText(props.description)" class="cms-paragraph mb-6">{{ sText(props.description) }}</p>
            <v-alert v-if="state === 'sent'" type="success" variant="tonal">Thank you. We'll get back to you soon.</v-alert>
            <v-form v-else @submit.prevent="send">
                <HoneypotField v-model="guard.website" />
                <v-row>
                    <v-col v-for="i in inputs" :key="i.name" cols="12" sm="6">
                        <v-text-field v-model="values[i.name]" :label="i.label" :type="i.type" variant="outlined" :required="i.name === emailField" />
                    </v-col>
                    <v-col v-if="regions.length" cols="12" sm="6"><v-select v-model="region" :items="regions" label="Region" variant="outlined" /></v-col>
                    <v-col v-if="types.length" cols="12" sm="6"><v-select v-model="kind" :items="types" label="Enquiry type" variant="outlined" /></v-col>
                    <v-col cols="12"><v-textarea v-model="message" :label="sText(props.message?.placeholder) || 'Message'" variant="outlined" rows="4" auto-grow required /></v-col>
                </v-row>
                <EmailCodeCheck v-if="needsCode" v-model:verified="verified" :email="emailValue" :prepare="body" />
                <TurnstileWidget v-if="turnstile" v-model="guard['cf-turnstile-response']" />
                <v-alert v-if="state === 'error'" type="error" variant="tonal" density="compact" class="mb-4">{{ errorMessage }}</v-alert>
                <v-btn type="submit" color="primary" size="large" rounded="pill" :disabled="needsCode && !verified" :loading="state === 'busy'">{{ sText(props.button?.label) || 'Send' }}</v-btn>
            </v-form>
        </v-container>
    </div>
</template>
