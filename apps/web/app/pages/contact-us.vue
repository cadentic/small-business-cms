<script setup lang="ts">
definePageMeta({ layout: 'site' });

type Field = { type: string; label: string; model: string; required?: boolean; items?: string[] };
const { data: content } = await useContent<{ title?: string; content?: { title?: string; fields?: Field[]; paragraph?: string; button?: { label?: string; color?: string } } }>('contact-create.json', {});
useSeoMeta({ title: content.value.title || 'New ticket', description: 'Raise a support ticket' });

const api = useLaravel();
const { me } = await useMe();
const { guard, body, turnstile } = usePublicForm();
const verified = ref(false);
// Signed-in customers are known already; guests confirm their email with a code.
const needsCode = computed(() => !me.value?.email);
// The file field from the content is drawn by the form itself (files are sent as files[]).
const fields = computed(() => (content.value.content?.fields ?? []).filter((f) => f.type !== 'file'));
const fileLabel = computed(() => plain((content.value.content?.fields ?? []).find((f) => f.type === 'file')?.label) || 'Attach files (optional)');
const form = reactive<Record<string, string>>({});
const files = ref<File[]>([]);
const busy = ref(false);
const created = ref<{ number: string; link: string } | null>(null);
const error = ref('');
async function submit() {
    error.value = '';
    busy.value = true;
    try {
        await ensureCsrfCookie();
        created.value = await api<{ number: string; link: string }>('/contact-us', { method: 'POST', body: withFiles(await body(form), files.value) });
    } catch (e: any) {
        if (needsEmailCode(e)) verified.value = false;
        error.value = errorText(e, 'The ticket could not be created. Please fill in the required fields.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <v-container class="py-12" style="max-width: 820px">
        <h1 class="text-h4 mb-2">{{ content.title || 'New ticket' }}</h1>
        <h2 class="text-h6 mb-6">{{ content.content?.title }}</h2>
        <v-alert v-if="created" type="success" variant="tonal">
            Your ticket {{ created.number }} has been created. We've emailed you a link to it.
            <a :href="safeHref(created.link)">Open the ticket</a>
        </v-alert>
        <v-form v-else @submit.prevent="submit">
            <HoneypotField v-model="guard.website" />
            <template v-for="f in fields" :key="f.model">
                <v-textarea v-if="f.type === 'textarea'" v-model="form[f.model]" :label="plain(f.label)" variant="outlined" rows="4" :required="f.required" />
                <v-combobox v-else-if="f.type === 'select'" v-model="form[f.model]" :items="f.items ?? []" :label="plain(f.label)" variant="outlined" :required="f.required" />
                <v-text-field v-else v-model="form[f.model]" :label="plain(f.label)" :type="f.model === 'mail' ? 'email' : 'text'" variant="outlined" :required="f.required" />
            </template>
            <v-file-input v-model="files" :label="fileLabel" :accept="TICKET_FILE_ACCEPT" :rules="TICKET_FILE_RULES" multiple chips show-size variant="outlined" prepend-icon="mdi-paperclip" hint="Pictures, PDF, Word, Excel, text or zip, up to 5 files of 10 MB each" persistent-hint class="mb-4" />
            <p class="mb-4 text-medium-emphasis">{{ plain(content.content?.paragraph) }}</p>
            <EmailCodeCheck v-if="needsCode" v-model:verified="verified" :email="form.mail || ''" :prepare="body" />
            <TurnstileWidget v-if="turnstile" v-model="guard['cf-turnstile-response']" />
            <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
            <v-btn type="submit" :disabled="needsCode && !verified" :loading="busy" :color="content.content?.button?.color || 'success'" variant="flat">{{ content.content?.button?.label || 'Submit' }}</v-btn>
        </v-form>
    </v-container>
</template>
