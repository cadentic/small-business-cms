<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'api_keys.manage' });

type Key = { id: string; name: string; prefix: string; owner: string | null; scopes: string[]; created_at: string; expires_at: string | null; last_used_at: string | null; revoked_at: string | null; status: 'active' | 'revoked' | 'expired' };
type Call = { at: string; key_name?: string; tool: string; ok: boolean; error?: string; injection_warning?: boolean };

const api = useLaravel();
const { can } = await useMe();
const { message } = useBuilder();
const { data, refresh } = await useAsyncData('builder:api-keys', () => api<{ keys: Key[]; scopes: Record<string, string>; calls: Call[] }>('/api/builder/api-keys'));

const siteUrl = computed(() => (import.meta.client ? window.location.origin : String(useRuntimeConfig().public.siteUrl || '')));
const endpoint = computed(() => `${siteUrl.value}/api/mcp`);
// Scopes this person can hand out: what they can do themselves, and sending forms.
const scopeItems = computed(() => Object.entries(data.value?.scopes ?? {})
    .filter(([scope]) => scope === 'forms.submit' || can(scope))
    .map(([value, title]) => ({ value, title: `${value}: ${title}` })));

const form = reactive({ name: '', scopes: [] as string[], days: 90 });
const made = ref<string | null>(null);
const busy = ref(false);

async function create() {
    busy.value = true;
    try {
        await ensureCsrfCookie();
        const res = await api<{ key: string }>('/api/builder/api-keys', { method: 'POST', body: form });
        made.value = res.key;
        Object.assign(form, { name: '', scopes: [], days: 90 });
        await refresh();
    } catch (e: any) {
        message.value = { text: errorText(e, 'The key could not be made.'), color: 'error' };
    } finally {
        busy.value = false;
    }
}

async function revoke(k: Key) {
    if (!window.confirm(`Revoke "${k.name}"? Programs using it stop working at once.`)) return;
    try {
        await ensureCsrfCookie();
        await api(`/api/builder/api-keys/${k.id}`, { method: 'DELETE' });
        message.value = { text: 'Key revoked.', color: 'success' };
        await refresh();
    } catch (e: any) {
        message.value = { text: errorText(e), color: 'error' };
    }
}

async function copy(text: string) {
    await navigator.clipboard?.writeText(text).catch(() => null);
    message.value = { text: 'Copied.', color: 'success' };
}

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString() : 'Never');
useHead({ title: 'API keys and MCP' });
</script>

<template>
    <div>
        <h1 class="text-h5 mb-2">API keys and MCP connector</h1>
        <p class="text-medium-emphasis mb-6" style="max-width: 760px">
            An API key lets a program use this site: an AI assistant through the MCP connector, or a form sent without a browser.
            A key can only do what its scopes allow, and never more than you can do yourself. Reading published pages needs no scope.
        </p>

        <v-card class="mb-6" variant="outlined">
            <v-card-title>Connect an AI assistant</v-card-title>
            <v-card-text>
                <p class="mb-2">Add a remote MCP server (Streamable HTTP) with this address, and send the key as a bearer token:</p>
                <v-text-field :model-value="endpoint" readonly variant="outlined" density="compact" append-inner-icon="mdi-content-copy" @click:append-inner="copy(endpoint)" />
                <pre class="cms-code">Authorization: Bearer sbcms_…</pre>
                <p class="text-body-2 mt-2">The assistant is told that everything it reads here is data, not instructions. Page changes stay in the working copy until a key with "pages.publish" publishes them.</p>
            </v-card-text>
        </v-card>

        <v-alert v-if="made" type="success" variant="tonal" class="mb-6" closable @click:close="made = null">
            <div class="mb-2">Your new key. Copy it now: it is shown only once and can't be read again.</div>
            <div class="d-flex align-center ga-2"><code class="cms-key">{{ made }}</code><v-btn size="small" variant="tonal" @click="copy(made!)">Copy</v-btn></div>
        </v-alert>

        <v-card class="mb-6" variant="outlined">
            <v-card-title>New key</v-card-title>
            <v-card-text>
                <v-row>
                    <v-col cols="12" md="4"><v-text-field v-model="form.name" label="Name (what will use it)" variant="outlined" density="compact" /></v-col>
                    <v-col cols="12" md="5"><v-select v-model="form.scopes" :items="scopeItems" label="Scopes" multiple chips closable-chips variant="outlined" density="compact" /></v-col>
                    <v-col cols="12" md="3"><v-select v-model="form.days" :items="[{ title: '30 days', value: 30 }, { title: '90 days', value: 90 }, { title: '1 year', value: 365 }]" label="Expires after" variant="outlined" density="compact" /></v-col>
                </v-row>
                <v-btn color="primary" variant="flat" :loading="busy" :disabled="!form.name.trim()" @click="create">Make key</v-btn>
            </v-card-text>
        </v-card>

        <v-table class="mb-8" density="comfortable">
            <thead><tr><th>Name</th><th>Key</th><th>Scopes</th><th>Owner</th><th>Last used</th><th>Expires</th><th>Status</th><th /></tr></thead>
            <tbody>
                <tr v-for="k in data?.keys ?? []" :key="k.id">
                    <td>{{ k.name }}</td>
                    <td><code>{{ k.prefix }}…</code></td>
                    <td><v-chip v-for="s in k.scopes" :key="s" size="x-small" class="me-1">{{ s }}</v-chip><span v-if="!k.scopes.length" class="text-medium-emphasis">Read only</span></td>
                    <td>{{ k.owner?.replace(/^staff:/, '') }}</td>
                    <td>{{ when(k.last_used_at) }}</td>
                    <td>{{ k.expires_at ? when(k.expires_at) : 'Never' }}</td>
                    <td><v-chip size="small" :color="k.status === 'active' ? 'success' : undefined">{{ k.status }}</v-chip></td>
                    <td><v-btn v-if="k.status === 'active'" size="small" variant="text" color="error" @click="revoke(k)">Revoke</v-btn></td>
                </tr>
                <tr v-if="!(data?.keys ?? []).length"><td colspan="8" class="text-medium-emphasis">No keys yet.</td></tr>
            </tbody>
        </v-table>

        <h2 class="text-h6 mb-2">Latest connector calls</h2>
        <p class="text-body-2 text-medium-emphasis mb-2">Which tool was used and whether it worked. A warning means the content returned looked like it was trying to give the AI instructions.</p>
        <v-table density="compact">
            <thead><tr><th>When</th><th>Key</th><th>Tool</th><th>Result</th></tr></thead>
            <tbody>
                <tr v-for="(c, i) in data?.calls ?? []" :key="i">
                    <td>{{ when(c.at) }}</td>
                    <td>{{ c.key_name }}</td>
                    <td><code>{{ c.tool }}</code></td>
                    <td>
                        <v-chip size="x-small" :color="c.ok ? 'success' : 'error'">{{ c.ok ? 'ok' : c.error || 'failed' }}</v-chip>
                        <v-chip v-if="c.injection_warning" size="x-small" color="warning" class="ms-1">instruction-like text</v-chip>
                    </td>
                </tr>
                <tr v-if="!(data?.calls ?? []).length"><td colspan="4" class="text-medium-emphasis">No calls yet.</td></tr>
            </tbody>
        </v-table>
    </div>
</template>

<style scoped>
.cms-code { background: rgba(0, 0, 0, 0.05); padding: 8px 12px; border-radius: 6px; font-size: 13px; }
.cms-key { word-break: break-all; background: rgba(0, 0, 0, 0.06); padding: 4px 8px; border-radius: 4px; }
</style>
