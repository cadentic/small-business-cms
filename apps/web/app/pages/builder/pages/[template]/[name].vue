<script setup lang="ts">
import { VueDraggable } from 'vue-draggable-plus';
import { pagePath } from '@sbcms/content-schema';
import type { PageSection, PageVersion } from '@sbcms/content-schema';

definePageMeta({ layout: 'builder', permission: 'pages.edit' });

const route = useRoute();
const template = String(route.params.template);
const name = String(route.params.name);
const b = useBuilder();
const { can } = await useMe();

const { data: page, refresh } = await useAsyncData(`builder:page:${template}/${name}`, () => b.page(template, name));
const { data: library, refresh: refreshLibrary } = await useAsyncData('builder:library', () => b.library());

if (!page.value) throw createError({ statusCode: 404, statusMessage: 'Page not found' });

const sections = ref<PageSection[]>([...page.value.sections]);
watch(page, (p) => { if (p) sections.value = [...p.sections]; });

const shared = (id?: string) => library.value?.find((s) => s.id === id);
const label = (s: PageSection) => ('ref' in s ? shared(s.ref)?.name ?? s.ref : (s as any).key || (s as any).type);

// Dragging a section saves the new order straight away.
async function saveOrder() {
    const saved = await b.reorder(template, name, sections.value.map((s) => s.uid), page.value?.revision);
    if (saved) page.value = saved;
    else sections.value = [...(page.value?.sections ?? [])];
}

// Editing one section
const editing = ref<string | null>(null);
const draft = ref<any>({});
const mode = ref<'fields' | 'json'>('fields');
function edit(s: PageSection) {
    editing.value = s.uid;
    draft.value = structuredClone('ref' in s ? shared(s.ref)?.props ?? {} : (s as any).props ?? {});
}
async function saveSection(s: PageSection) {
    const ok = 'ref' in s
        ? await b.saveShared(s.ref, { props: draft.value })
        : await b.updateSection(template, name, s.uid, draft.value, page.value?.revision);
    if (ok) {
        editing.value = null;
        await Promise.all([refresh(), refreshLibrary()]);
    }
}
async function detach(s: PageSection) {
    if (await b.detachSection(template, name, s.uid, page.value?.revision)) await refresh();
}
const shareName = ref('');
const sharing = ref<string | null>(null);
async function share(uid: string) {
    if (await b.shareSection(template, name, uid, shareName.value, page.value?.revision)) {
        sharing.value = null;
        shareName.value = '';
        await Promise.all([refresh(), refreshLibrary()]);
    }
}
async function remove(s: PageSection) {
    if (confirm(`Remove the "${label(s)}" section from this page?`) && (await b.removeSection(template, name, s.uid, page.value?.revision))) await refresh();
}

// Adding a section
const adding = ref(false);
const add = reactive({ how: 'link', shared: '', type: '', position: null as number | null });
async function addSection() {
    const body: Record<string, unknown> = add.how === 'new'
        ? { type: add.type, props: {} }
        : { [add.how === 'link' ? 'ref' : 'copy_of']: add.shared };
    if (add.position !== null) body.position = add.position;
    if (await b.addSection(template, name, body, page.value?.revision)) {
        adding.value = false;
        await refresh();
    }
}

// Page details and SEO
const details = reactive({
    title: page.value.title,
    seo: { title: '', description: '', image: '', canonical: '', noindex: false, faq: [] as { question: string; answer: string }[], ...(page.value.seo ?? {}) },
});
async function saveDetails() {
    const seo = Object.fromEntries(Object.entries(details.seo).filter(([, v]) => v !== '' && v !== false && !(Array.isArray(v) && !v.length)));
    const saved = await b.savePage(template, name, { title: details.title, seo }, page.value?.revision);
    if (saved) page.value = saved;
}

// Publishing: visitors see the last published copy; edits wait here until Publish.
const status = computed(() => page.value?.status ?? 'draft');
const statusText = computed(() => ({ draft: 'Draft, not on the site', published: 'Published', changed: 'Changes not published yet' })[status.value]);
const statusColor = computed(() => ({ draft: 'warning', published: 'success', changed: 'info' })[status.value]);

async function publish() {
    if (await b.publish(template, name)) await Promise.all([refresh(), loadHistory()]);
}
async function unpublish() {
    if (confirm('Take this page off the site? Its content and history stay here.') && (await b.unpublish(template, name))) await refresh();
}
async function discard() {
    if (confirm('Throw away the changes that are not published yet?') && (await b.discard(template, name, page.value?.revision))) await refresh();
}

const historyOpen = ref(false);
const versions = ref<PageVersion[]>([]);
async function loadHistory() {
    versions.value = await b.history(template, name).catch(() => []);
}
async function openHistory() {
    await loadHistory();
    historyOpen.value = true;
}
async function restore(v: PageVersion) {
    if (await b.restore(template, name, v.id, page.value?.revision)) {
        historyOpen.value = false;
        await refresh();
    }
}
const when = (iso?: string | null) => (iso ? new Date(iso).toLocaleString() : '');

const tab = ref('sections');
const publicPath = pagePath(template, name) ?? '/';
</script>

<template>
    <div v-if="page">
        <div class="d-flex align-center mb-2">
            <v-btn to="/builder" icon="mdi-arrow-left" variant="text" class="mr-2" aria-label="Back to pages" />
            <h1 class="text-h4">{{ page.title }}</h1>
            <v-chip class="ml-3" size="small">{{ template }}</v-chip>
            <v-chip class="ml-2" size="small" :color="statusColor">{{ statusText }}</v-chip>
            <v-spacer />
            <v-btn :href="`${publicPath}?preview=1`" target="_blank" prepend-icon="mdi-eye-outline" variant="text">Preview</v-btn>
            <v-btn v-if="status !== 'draft'" :href="publicPath" target="_blank" prepend-icon="mdi-open-in-new" variant="text">Live page</v-btn>
            <v-btn prepend-icon="mdi-history" variant="text" @click="openHistory">History</v-btn>
            <v-btn v-if="status === 'changed'" prepend-icon="mdi-undo" variant="text" @click="discard">Discard changes</v-btn>
            <v-btn v-if="status !== 'draft' && can('pages.publish')" prepend-icon="mdi-eye-off-outline" variant="text" @click="unpublish">Unpublish</v-btn>
            <v-btn v-if="status !== 'published' && can('pages.publish')" color="primary" variant="flat" prepend-icon="mdi-upload" class="ml-2" @click="publish">Publish</v-btn>
        </div>
        <p class="mb-4 text-medium-emphasis">
            Edits are saved here and shown on the site when you publish.
            <template v-if="page.updated_by">Last saved by {{ page.updated_by }} on {{ when(page.updated_at) }}.</template>
        </p>

        <v-dialog v-model="historyOpen" max-width="620">
            <v-card title="Published versions">
                <v-card-text>
                    <p v-if="!versions.length">This page has not been published yet.</p>
                    <v-list v-else density="compact">
                        <v-list-item v-for="(v, i) in versions" :key="v.id" :title="`${when(v.published_at)}${i === 0 ? ' (current)' : ''}`" :subtitle="[v.title, `${v.sections} sections`, v.published_by].filter(Boolean).join(' · ')">
                            <template #append>
                                <v-btn size="small" variant="tonal" @click="restore(v)">Restore</v-btn>
                            </template>
                        </v-list-item>
                    </v-list>
                    <p class="mt-2 text-medium-emphasis">Restoring puts that version back here for you to check. Visitors see it once you publish.</p>
                </v-card-text>
                <v-card-actions><v-spacer /><v-btn @click="historyOpen = false">Close</v-btn></v-card-actions>
            </v-card>
        </v-dialog>

        <v-tabs v-model="tab" class="mb-4">
            <v-tab value="sections">Sections</v-tab>
            <v-tab value="details">Details and SEO</v-tab>
        </v-tabs>

        <v-window v-model="tab">
            <v-window-item value="sections">
                <p class="mb-4 text-medium-emphasis">Drag sections by the handle to change their order. Shared sections show a link icon: editing one changes every page that uses it once those pages are published.</p>

                <VueDraggable v-model="sections" handle=".drag-handle" :animation="150" @end="saveOrder">
                    <v-card v-for="(s, i) in sections" :key="s.uid" class="mb-3" :data-uid="s.uid" variant="outlined">
                        <v-card-item>
                            <template #prepend>
                                <v-icon class="drag-handle" icon="mdi-drag" style="cursor: grab" aria-label="Drag to reorder" />
                            </template>
                            <v-card-title class="d-flex align-center">
                                <span class="mr-2">{{ i + 1 }}. {{ label(s) }}</span>
                                <v-chip v-if="'ref' in s" size="x-small" color="primary" prepend-icon="mdi-link-variant">Shared</v-chip>
                                <v-chip v-else-if="(s as any).copied_from" size="x-small" prepend-icon="mdi-content-copy">Copy of {{ shared((s as any).copied_from)?.name || (s as any).copied_from }}</v-chip>
                            </v-card-title>
                            <template #append>
                                <v-btn icon="mdi-pencil" variant="text" size="small" aria-label="Edit" @click="edit(s)" />
                                <v-btn v-if="'ref' in s" icon="mdi-link-variant-off" variant="text" size="small" title="Make a copy for this page only" @click="detach(s)" />
                                <v-btn v-else icon="mdi-share-variant" variant="text" size="small" title="Save to shared sections" @click="sharing = s.uid" />
                                <v-btn icon="mdi-delete-outline" variant="text" size="small" aria-label="Remove" @click="remove(s)" />
                            </template>
                        </v-card-item>

                        <v-card-text v-if="editing === s.uid">
                            <v-alert v-if="'ref' in s" type="info" variant="tonal" class="mb-4" density="compact">This is a shared section. Saving changes it on every page that uses it, once each page is published.</v-alert>
                            <v-btn-toggle v-model="mode" density="compact" class="mb-4" mandatory>
                                <v-btn value="fields">Fields</v-btn>
                                <v-btn value="json">JSON</v-btn>
                            </v-btn-toggle>
                            <FieldEditor v-if="mode === 'fields'" v-model="draft" />
                            <JsonEditor v-else v-model="draft" />
                            <div class="d-flex">
                                <v-spacer />
                                <v-btn @click="editing = null">Cancel</v-btn>
                                <v-btn color="primary" variant="flat" @click="saveSection(s)">Save</v-btn>
                            </div>
                        </v-card-text>

                        <v-card-text v-if="sharing === s.uid">
                            <v-text-field v-model="shareName" label="Name in shared sections" variant="outlined" density="compact" />
                            <div class="d-flex">
                                <v-spacer />
                                <v-btn @click="sharing = null">Cancel</v-btn>
                                <v-btn color="primary" variant="flat" :disabled="!shareName" @click="share(s.uid)">Save as shared</v-btn>
                            </div>
                        </v-card-text>
                    </v-card>
                </VueDraggable>

                <v-btn prepend-icon="mdi-plus" variant="tonal" @click="adding = true">Add section</v-btn>

                <v-dialog v-model="adding" max-width="560">
                    <v-card title="Add a section">
                        <v-card-text>
                            <v-radio-group v-model="add.how">
                                <v-radio value="link" label="Link a shared section (changes with it everywhere)" />
                                <v-radio value="copy" label="Copy a shared section (edit it on this page only)" />
                                <v-radio value="new" label="New empty section" />
                            </v-radio-group>
                            <v-select v-if="add.how !== 'new'" v-model="add.shared" :items="library ?? []" item-title="name" item-value="id" label="Shared section" variant="outlined" />
                            <v-text-field v-else v-model="add.type" label="Section type (for example faq, section1)" variant="outlined" />
                            <v-select
                                v-model="add.position"
                                :items="[{ title: 'At the end', value: null }, ...sections.map((s, i) => ({ title: `Before ${i + 1}. ${label(s)}`, value: i }))]"
                                label="Where"
                                variant="outlined"
                            />
                        </v-card-text>
                        <v-card-actions>
                            <v-spacer />
                            <v-btn @click="adding = false">Cancel</v-btn>
                            <v-btn color="primary" variant="flat" :disabled="add.how === 'new' ? !add.type : !add.shared" @click="addSection">Add</v-btn>
                        </v-card-actions>
                    </v-card>
                </v-dialog>
            </v-window-item>

            <v-window-item value="details">
                <v-card class="pa-4" max-width="760">
                    <v-text-field v-model="details.title" label="Page title" variant="outlined" />
                    <h2 class="text-h6 mb-2">Search and sharing</h2>
                    <p class="text-medium-emphasis mb-4">Empty fields use the site-wide defaults from Site and SEO.</p>
                    <v-text-field v-model="details.seo.title" label="SEO title" counter="120" variant="outlined" />
                    <v-textarea v-model="details.seo.description" label="Description" counter="300" rows="2" auto-grow variant="outlined" />
                    <v-text-field v-model="details.seo.image" label="Share image (for example /images/share.jpg)" variant="outlined" />
                    <v-text-field v-model="details.seo.canonical" label="Canonical address (leave empty for this page)" variant="outlined" />
                    <v-switch v-model="details.seo.noindex" label="Hide from search engines (noindex)" color="primary" />
                    <h2 class="text-h6 mb-2">Questions and answers</h2>
                    <p class="text-medium-emphasis mb-4">Published as FAQ structured data, which answer engines and search results read.</p>
                    <div v-for="(q, i) in details.seo.faq" :key="i" class="d-flex ga-2 mb-2">
                        <v-text-field v-model="q.question" label="Question" variant="outlined" density="compact" />
                        <v-text-field v-model="q.answer" label="Answer" variant="outlined" density="compact" />
                        <v-btn icon="mdi-close" variant="text" aria-label="Remove question" @click="details.seo.faq.splice(i, 1)" />
                    </div>
                    <v-btn variant="tonal" prepend-icon="mdi-plus" class="mb-4" @click="details.seo.faq.push({ question: '', answer: '' })">Add question</v-btn>
                    <div class="d-flex"><v-spacer /><v-btn color="primary" variant="flat" @click="saveDetails">Save details</v-btn></div>
                </v-card>
            </v-window-item>
        </v-window>
        <BuilderMessage />
    </div>
</template>
