<script setup lang="ts">
/** The project details that follow a sign-up. Posts to Laravel as before. */
const props = defineProps<{ kind: 'employee' | 'business' }>();

const api = useLaravel();
const form = reactive({ name: '', description: '', skills: [] as string[], currency: 'INR', minimumBudget: null as number | null, maximumBudget: null as number | null, pricePerHour: null as number | null });
const done = ref(false);
const error = ref('');
const busy = ref(false);

const skillNames = skills.map((s: { name: string }) => s.name);
const currencyOptions = Object.values(currencies).map((c: any) => ({ title: `${c.name} (${c.code})`, value: c.code }));

onMounted(ensureCsrfCookie);

async function submit() {
    error.value = '';
    busy.value = true;
    try {
        await ensureCsrfCookie();
        const currency = (currencies as any)[form.currency]?.name ?? form.currency;
        await api(props.kind === 'business' ? '/businessproject' : '/employeeproject', { method: 'POST', body: { ...form, currency } });
        done.value = true;
    } catch (e: any) {
        error.value = e?.status === 403
            ? 'Please register or sign in first, then add your project details.'
            : 'Your project could not be saved. Please check the fields.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <v-container class="py-10" style="max-width: 760px">
        <h1 class="text-h4 mb-6">{{ kind === 'business' ? 'Your business project' : 'Your project' }}</h1>
        <v-alert v-if="done" type="success" variant="tonal">Thank you. Our team will review your registration and get back to you.</v-alert>
        <v-card v-else class="pa-4">
            <v-text-field v-model="form.name" label="Project name" variant="outlined" />
            <v-textarea v-model="form.description" label="Project description" rows="4" auto-grow variant="outlined" />
            <v-autocomplete v-model="form.skills" :items="skillNames" label="Desired skills" multiple chips closable-chips variant="outlined" />
            <v-select v-model="form.currency" :items="currencyOptions" label="Currency" variant="outlined" />
            <v-row>
                <v-col cols="12" sm="4"><v-text-field v-model.number="form.minimumBudget" type="number" label="Minimum budget" variant="outlined" /></v-col>
                <v-col cols="12" sm="4"><v-text-field v-model.number="form.maximumBudget" type="number" label="Maximum budget" variant="outlined" /></v-col>
                <v-col cols="12" sm="4"><v-text-field v-model.number="form.pricePerHour" type="number" label="Price per hour" variant="outlined" /></v-col>
            </v-row>
            <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
            <div class="d-flex"><v-spacer /><v-btn color="primary" variant="flat" :loading="busy" :disabled="!form.name" @click="submit">Submit</v-btn></div>
        </v-card>
    </v-container>
</template>
