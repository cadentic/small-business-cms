<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'users.manage' });

type Role = { name: string; staff: boolean; locked?: boolean; permissions: string[] };
type Person = { ref: string; kind: 'staff' | 'employee' | 'business'; email: string; name: string; roles: string[]; status: string };

const api = useLaravel();
const { me, can } = await useMe();
const { message } = useBuilder();
const { data: access, refresh: refreshRoles } = await useAsyncData('builder:roles', () => api<{ roles: Record<string, Role>; permissions: Record<string, string> }>('/api/builder/roles'));
const { data: people, refresh: refreshPeople } = await useAsyncData('builder:users', () => api<Person[]>('/api/builder/users').catch(() => []));

const tab = ref('people');
const kind = ref<'staff' | 'employee' | 'business'>('staff');
const shown = computed(() => (people.value ?? []).filter((p) => p.kind === kind.value));
const roleItems = computed(() => Object.entries(access.value?.roles ?? {}).map(([value, r]) => ({ value, title: r.name })));
const isSuper = computed(() => me.value?.roles?.includes('super_admin'));

async function call<T>(promise: Promise<T>, done: string) {
    try {
        const r = await promise;
        message.value = { text: done, color: 'success' };
        return r;
    } catch (e: any) {
        const errors = e?.data?.errors ? Object.values(e.data.errors).flat().join(' ') : null;
        message.value = { text: errors || e?.data?.message || 'That could not be saved.', color: 'error' };
        return null;
    }
}

async function setRoles(p: Person, roles: string[]) {
    await ensureCsrfCookie();
    await call(api('/api/builder/users/roles', { method: 'PUT', body: { ref: p.ref, roles } }), 'Roles saved.');
    await refreshPeople();
}

const addOpen = ref(false);
const newStaff = reactive({ email: '', name: '', password: '', roles: ['editor'] as string[] });
async function addStaff() {
    await ensureCsrfCookie();
    if (await call(api('/api/builder/users', { method: 'POST', body: newStaff }), 'Staff account added. Share the password with them in person.')) {
        addOpen.value = false;
        Object.assign(newStaff, { email: '', name: '', password: '', roles: ['editor'] });
        await refreshPeople();
    }
}

async function removeStaff(p: Person) {
    if (!window.confirm(`Remove the staff account ${p.email}?`)) return;
    await ensureCsrfCookie();
    await call(api('/api/builder/users', { method: 'DELETE', body: { email: p.email } }), 'Staff account removed.');
    await refreshPeople();
}

// Roles editor
const editing = ref<{ id: string; role: Role; isNew: boolean } | null>(null);
function editRole(id: string, role?: Role) {
    editing.value = { id, role: role ? JSON.parse(JSON.stringify(role)) : { name: '', staff: true, permissions: [] }, isNew: !role };
}
async function saveRole() {
    if (!editing.value) return;
    await ensureCsrfCookie();
    if (await call(api(`/api/builder/roles/${editing.value.id}`, { method: 'PUT', body: editing.value.role }), 'Role saved.')) {
        editing.value = null;
        await refreshRoles();
    }
}
async function deleteRole(id: string) {
    if (!window.confirm(`Delete the role ${id}?`)) return;
    await ensureCsrfCookie();
    await call(api(`/api/builder/roles/${id}`, { method: 'DELETE' }), 'Role deleted.');
    await refreshRoles();
}
</script>

<template>
    <div>
        <h1 class="text-h4 mb-4">People and roles</h1>
        <v-tabs v-model="tab" class="mb-4">
            <v-tab value="people">People</v-tab>
            <v-tab value="roles">Roles</v-tab>
        </v-tabs>

        <v-window v-model="tab">
            <v-window-item value="people">
                <div class="d-flex align-center mb-4">
                    <v-btn-toggle v-model="kind" mandatory density="compact" variant="outlined">
                        <v-btn value="staff">Staff</v-btn>
                        <v-btn value="business">Businesses</v-btn>
                        <v-btn value="employee">Employees</v-btn>
                    </v-btn-toggle>
                    <v-spacer />
                    <v-btn color="primary" prepend-icon="mdi-account-plus" @click="addOpen = true">Add staff</v-btn>
                </div>
                <v-table>
                    <thead>
                        <tr><th>Name</th><th>Email</th><th>Status</th><th style="min-width: 320px">Roles</th><th /></tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in shown" :key="p.ref">
                            <td>{{ p.name }}</td>
                            <td>{{ p.email }}</td>
                            <td><v-chip size="small" :color="p.status === 'approved' ? 'success' : p.status === 'declined' ? 'error' : 'warning'">{{ p.status }}</v-chip></td>
                            <td>
                                <v-select
                                    :model-value="p.roles"
                                    :items="roleItems"
                                    :item-props="(i: any) => ({ disabled: i.value === 'super_admin' && !isSuper })"
                                    multiple
                                    chips
                                    density="compact"
                                    variant="outlined"
                                    hide-details
                                    @update:model-value="(r: string[]) => setRoles(p, r)"
                                />
                            </td>
                            <td><v-btn v-if="p.kind === 'staff' && p.email !== me?.email" icon="mdi-delete-outline" variant="text" size="small" aria-label="Remove" @click="removeStaff(p)" /></td>
                        </tr>
                        <tr v-if="!shown.length"><td colspan="5">Nobody here yet.</td></tr>
                    </tbody>
                </v-table>
            </v-window-item>

            <v-window-item value="roles">
                <div class="d-flex mb-4">
                    <p class="text-medium-emphasis">Each role is a set of permissions. Someone with several roles gets all their permissions.</p>
                    <v-spacer />
                    <v-btn v-if="can('roles.manage')" color="primary" prepend-icon="mdi-plus" @click="editRole('')">New role</v-btn>
                </div>
                <v-row>
                    <v-col v-for="(r, id) in access?.roles ?? {}" :key="id" cols="12" md="6" lg="4">
                        <v-card variant="outlined" class="h-100">
                            <v-card-item :title="r.name" :subtitle="`${id} · ${r.staff ? 'staff' : 'customer'}`" />
                            <v-card-text>
                                <div v-if="r.permissions.includes('*')">Every permission</div>
                                <div v-else class="d-flex flex-wrap ga-1">
                                    <v-chip v-for="p in r.permissions" :key="p" size="x-small" :title="access?.permissions[p]">{{ p }}</v-chip>
                                </div>
                            </v-card-text>
                            <v-card-actions v-if="can('roles.manage') && !r.locked">
                                <v-btn @click="editRole(String(id), r)">Edit</v-btn>
                                <v-btn v-if="!['employee', 'business'].includes(String(id))" color="error" @click="deleteRole(String(id))">Delete</v-btn>
                            </v-card-actions>
                        </v-card>
                    </v-col>
                </v-row>
            </v-window-item>
        </v-window>

        <v-dialog v-model="addOpen" max-width="520">
            <v-card title="Add a staff account">
                <v-card-text>
                    <v-text-field v-model="newStaff.name" label="Name" variant="outlined" />
                    <v-text-field v-model="newStaff.email" label="Email" type="email" variant="outlined" />
                    <v-text-field v-model="newStaff.password" label="First password (10 characters or more)" type="password" autocomplete="new-password" variant="outlined" />
                    <v-select v-model="newStaff.roles" :items="roleItems.filter((r) => isSuper || r.value !== 'super_admin')" label="Roles" multiple chips variant="outlined" />
                </v-card-text>
                <v-card-actions><v-spacer /><v-btn @click="addOpen = false">Cancel</v-btn><v-btn color="primary" variant="flat" @click="addStaff">Add</v-btn></v-card-actions>
            </v-card>
        </v-dialog>

        <v-dialog :model-value="!!editing" max-width="720" @update:model-value="(v: boolean) => !v && (editing = null)">
            <v-card v-if="editing" :title="editing.isNew ? 'New role' : `Edit ${editing.role.name}`">
                <v-card-text>
                    <v-text-field v-if="editing.isNew" v-model="editing.id" label="Role id (lower case, like blog_writer)" variant="outlined" />
                    <v-text-field v-model="editing.role.name" label="Name" variant="outlined" />
                    <v-switch v-model="editing.role.staff" label="Staff role (opens the admin screens)" color="primary" hide-details />
                    <v-row dense class="mt-2">
                        <v-col v-for="(label, p) in access?.permissions ?? {}" :key="p" cols="12" sm="6">
                            <v-checkbox v-model="editing.role.permissions" :value="p" :label="label" density="compact" hide-details />
                        </v-col>
                    </v-row>
                </v-card-text>
                <v-card-actions><v-spacer /><v-btn @click="editing = null">Cancel</v-btn><v-btn color="primary" variant="flat" @click="saveRole">Save role</v-btn></v-card-actions>
            </v-card>
        </v-dialog>
        <BuilderMessage />
    </div>
</template>
