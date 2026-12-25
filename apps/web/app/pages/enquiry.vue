<script setup lang="ts">
definePageMeta({ layout: 'site' });

type Field = { model: string; label: string; type?: string };
const { data: content } = await useContent<{ title?: string; successAlert?: string; fields?: Field[]; button?: { label?: string; color?: string } }>('enquiry-component.json', {});
useSeoMeta({ title: content.value.title || 'Enquiry', description: 'Send us an enquiry' });

const api = useLaravel();
const { me } = await useMe();
const { guard, body, turnstile } = usePublicForm();
const form = reactive<Record<string, string>>({ name: '', email: '', message: '' });
const sent = ref(false);
const error = ref('');
const verified = ref(false);
// Signed-in people are known already; everyone else confirms their email with a code.
const needsCode = computed(() => !me.value?.email);

const fields = computed<Field[]>(() => content.value.fields?.length ? content.value.fields : [
    { model: 'name', label: 'Name' }, { model: 'email', label: 'Email' }, { model: 'message', label: 'Message', type: 'textarea' },
]);

async function submit() {
    error.value = '';
    try {
        await ensureCsrfCookie();
        await api('/enquiry', { method: 'POST', body: await body(form) });
        sent.value = true;
    } catch (e: any) {
        if (needsEmailCode(e)) verified.value = false;
        error.value = errorText(e, 'Your enquiry could not be sent. Please check the fields.');
    }
}
</script>

<template>
    <v-container class="py-12" style="max-width: 720px">
        <h1 class="text-h4 mb-6">{{ content.title || 'Enquiry' }}</h1>
        <v-alert v-if="sent" type="success" variant="tonal">{{ plain(content.successAlert) || 'Your message has been sent.' }}</v-alert>
        <v-form v-else @submit.prevent="submit">
            <HoneypotField v-model="guard.website" />
            <template v-for="f in fields" :key="f.model">
                <v-textarea v-if="f.type === 'textarea' || f.model === 'message'" v-model="form[f.model]" :label="plain(f.label)" variant="outlined" rows="4" required />
                <v-text-field v-else v-model="form[f.model]" :label="plain(f.label)" :type="f.model === 'email' ? 'email' : 'text'" variant="outlined" required />
            </template>
            <EmailCodeCheck v-if="needsCode" v-model:verified="verified" :email="form.email || ''" :prepare="body" />
            <TurnstileWidget v-if="turnstile" v-model="guard['cf-turnstile-response']" />
            <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
            <v-btn type="submit" :disabled="needsCode && !verified" :color="content.button?.color || 'primary'" variant="flat">{{ content.button?.label || 'Submit' }}</v-btn>
        </v-form>
    </v-container>
</template>
