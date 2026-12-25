<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'legal.edit' });

type Version = { version: number; title: string; body: string; effective_date: string; published_at: string; published_by?: string | null };
type Doc = { slug: string; draft?: { title: string; body: string; effective_date: string | null; updated_at?: string; updated_by?: string | null }; published: Version | null; history: Version[] };

const DRAFT_MARK = '[DRAFT - NEEDS YOUR LEGAL REVIEW]';
const api = useLaravel();
const { message } = useBuilder();
const { data: docs, refresh } = await useAsyncData('builder:legal', () => api<Doc[]>('/api/builder/legal'), { default: () => [] });

const selected = ref<string>(docs.value[0]?.slug ?? 'terms');
const current = computed(() => docs.value.find((d) => d.slug === selected.value));
const form = reactive({ title: '', body: '', effective_date: '' as string | null });
const tab = ref<'edit' | 'preview'>('edit');
const busy = ref(false);

watch(current, (doc) => {
    if (!doc) return;
    form.title = doc.draft?.title ?? doc.published?.title ?? '';
    form.body = doc.draft?.body ?? doc.published?.body ?? '';
    form.effective_date = doc.draft?.effective_date ?? null;
}, { immediate: true });

const hasDraftMark = computed(() => form.body.includes(DRAFT_MARK));
const changed = computed(() => !!current.value && (form.body !== (current.value.published?.body ?? '') || form.title !== (current.value.published?.title ?? '')));

async function run<T>(action: () => Promise<T>, done: string) {
    busy.value = true;
    try {
        await ensureCsrfCookie();
        const r = await action();
        message.value = { text: done, color: 'success' };
        await refresh();
        return r;
    } catch (e: any) {
        message.value = { text: errorText(e, 'That could not be saved.'), color: 'error' };
        return null;
    } finally {
        busy.value = false;
    }
}

const saveDraft = () => run(() => api(`/api/builder/legal/${selected.value}`, { method: 'PUT', body: { title: form.title, body: form.body, effective_date: form.effective_date || null } }), 'Draft saved. Visitors still see the published version.');

async function publish() {
    if (!window.confirm(`Publish "${form.title}" as the next version? Visitors and new sign-ups see it at once.`)) return;
    if (await run(() => api(`/api/builder/legal/${selected.value}`, { method: 'PUT', body: { title: form.title, body: form.body, effective_date: form.effective_date || null } }), 'Saved.')) {
        await run(() => api(`/api/builder/legal/${selected.value}/publish`, { method: 'POST' }), 'Published.');
    }
}

async function unpublish() {
    if (!window.confirm(`Take "${form.title}" off the site? It stays here as a draft.`)) return;
    await run(() => api(`/api/builder/legal/${selected.value}/unpublish`, { method: 'POST' }), 'Taken off the site.');
}

const newOpen = ref(false);
const newDoc = reactive({ slug: '', title: '' });
async function create() {
    if (await run(() => api('/api/builder/legal', { method: 'POST', body: newDoc }), 'Legal page added as a draft.')) {
        selected.value = newDoc.slug;
        Object.assign(newDoc, { slug: '', title: '' });
        newOpen.value = false;
    }
}

const titleOf = (d: Doc) => d.draft?.title || d.published?.title || d.slug;
const when = (iso?: string | null) => (iso ? new Date(iso).toLocaleString() : '');
useHead({ title: 'Legal pages' });
</script>

<template>
    <div>
        <h1 class="text-h5 mb-2">Legal pages</h1>
        <p class="text-medium-emphasis mb-6" style="max-width: 760px">
            Terms, privacy and cookie policies. Edit the draft, then publish it as a new version with the date it takes effect.
            Visitors see only published versions; older versions stay readable, and each sign-up records the versions it accepted.
        </p>

        <v-row>
            <v-col cols="12" md="3">
                <v-list density="comfortable" nav>
                    <v-list-item v-for="d in docs" :key="d.slug" :active="d.slug === selected" :title="titleOf(d)" :subtitle="d.published ? `Version ${d.published.version} published` : 'Not published'" @click="selected = d.slug" />
                </v-list>
                <v-btn variant="tonal" prepend-icon="mdi-plus" class="mt-2" @click="newOpen = true">Add a legal page</v-btn>
            </v-col>

            <v-col v-if="current" cols="12" md="9">
                <v-alert v-if="hasDraftMark" type="warning" variant="tonal" class="mb-4">
                    This is starter text, not legal advice. Fill in the parts in [brackets], have it reviewed (by a lawyer if you can), and remove the
                    draft notice at the top. It can't be published until the notice is gone.
                </v-alert>
                <v-row>
                    <v-col cols="12" sm="8"><v-text-field v-model="form.title" label="Title" variant="outlined" density="compact" /></v-col>
                    <v-col cols="12" sm="4"><v-text-field v-model="form.effective_date" label="In effect from" type="date" variant="outlined" density="compact" hint="Empty means the day it is published" persistent-hint /></v-col>
                </v-row>
                <v-tabs v-model="tab" class="mb-2">
                    <v-tab value="edit">Edit</v-tab>
                    <v-tab value="preview">Preview</v-tab>
                </v-tabs>
                <v-textarea v-if="tab === 'edit'" v-model="form.body" variant="outlined" rows="22" auto-grow hint='Start a line with "## " for a heading, "- " for a list item; **bold**; a blank line starts a new paragraph.' persistent-hint />
                <v-card v-else variant="outlined" class="pa-6"><LegalText :text="form.body" /></v-card>

                <div class="d-flex flex-wrap ga-2 mt-4">
                    <v-btn :loading="busy" variant="tonal" @click="saveDraft">Save draft</v-btn>
                    <v-btn :loading="busy" color="primary" variant="flat" :disabled="hasDraftMark || !form.body.trim() || (!changed && !!current.published)" @click="publish">Publish as version {{ (current.published?.version ?? 0) + 1 }}</v-btn>
                    <v-btn v-if="current.published" :href="`/legal/${current.slug}`" target="_blank" variant="text" prepend-icon="mdi-open-in-new">View on the site</v-btn>
                    <v-spacer />
                    <v-btn v-if="current.published" color="error" variant="text" :loading="busy" @click="unpublish">Take off the site</v-btn>
                </div>
                <p v-if="current.draft?.updated_at" class="text-caption mt-2">Draft last saved {{ when(current.draft.updated_at) }}{{ current.draft.updated_by ? ` by ${current.draft.updated_by}` : '' }}.</p>

                <h2 class="text-h6 mt-8 mb-2">Published versions</h2>
                <v-table density="compact">
                    <thead><tr><th>Version</th><th>In effect from</th><th>Published</th><th>By</th><th /></tr></thead>
                    <tbody>
                        <tr v-for="v in [current.published, ...current.history].filter(Boolean) as Version[]" :key="v.version">
                            <td>{{ v.version }}<v-chip v-if="v.version === current.published?.version" size="x-small" color="success" class="ms-2">current</v-chip></td>
                            <td>{{ v.effective_date }}</td>
                            <td>{{ when(v.published_at) }}</td>
                            <td>{{ v.published_by }}</td>
                            <td><v-btn v-if="current.published" size="small" variant="text" :href="`/legal/${current.slug}?version=${v.version}`" target="_blank">View</v-btn></td>
                        </tr>
                        <tr v-if="!current.published && !current.history.length"><td colspan="5" class="text-medium-emphasis">Not published yet.</td></tr>
                    </tbody>
                </v-table>
            </v-col>
        </v-row>

        <v-dialog v-model="newOpen" max-width="480">
            <v-card title="Add a legal page">
                <v-card-text>
                    <v-text-field v-model="newDoc.title" label="Title, for example Refund Policy" variant="outlined" />
                    <v-text-field v-model="newDoc.slug" label="Address" prefix="/legal/" hint="Lowercase letters, digits and dashes" persistent-hint variant="outlined" />
                </v-card-text>
                <v-card-actions><v-spacer /><v-btn @click="newOpen = false">Cancel</v-btn><v-btn color="primary" variant="flat" :disabled="!newDoc.title || !/^[a-z0-9][a-z0-9-]{0,59}$/.test(newDoc.slug)" @click="create">Add</v-btn></v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>
