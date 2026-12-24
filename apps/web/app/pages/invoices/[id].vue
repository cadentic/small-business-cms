<script setup lang="ts">
import InvoiceEditor from '~/components/invoices/InvoiceEditor.vue';

definePageMeta({ layout: 'site', permission: ['invoices.view', 'own.invoices'], validate: (r) => /^[a-z0-9-]{1,40}$/.test(String(r.params.id)) });

const id = String(useRoute().params.id);
const api = useLaravel();
const { can } = await useMe();
const { data: invoice } = await useAsyncData(`invoice:${id}`, () => api<Invoice>(`/api/invoices/${id}`).catch(() => null));
if (!invoice.value) throw createError({ statusCode: 404, statusMessage: 'Invoice not found' });
useSeoMeta({ title: invoice.value.number ? `Invoice ${invoice.value.number}` : 'Draft invoice', robots: 'noindex, nofollow' });

const editing = ref(false);
const error = ref('');
const notice = ref('');
const paidOpen = ref(false);
const payment = reactive({ date: new Date().toISOString().slice(0, 10), method: 'Bank transfer', reference: '' });
const voidOpen = ref(false);
const reason = ref('');

async function act(path: string, body?: Record<string, unknown>, done?: string) {
    error.value = '';
    notice.value = '';
    try {
        await ensureCsrfCookie();
        const r = await api<any>(`/api/invoices/${id}/${path}`, { method: 'POST', body });
        if (r?.id) invoice.value = r;
        notice.value = done ?? '';
    } catch (e: any) {
        error.value = e?.data?.message || 'That did not work.';
    }
}

async function remove() {
    if (!window.confirm('Delete this draft?')) return;
    await ensureCsrfCookie();
    await api(`/api/invoices/${id}`, { method: 'DELETE' });
    await navigateTo('/invoices');
}

const i = computed(() => invoice.value!);
</script>

<template>
    <v-container v-if="invoice" class="py-8" style="max-width: 1100px">
        <NuxtLink to="/invoices">Back to invoices</NuxtLink>
        <div class="d-flex align-center flex-wrap ga-2 my-4">
            <h1 class="text-h4">{{ i.number ? `Invoice ${i.number}` : 'Draft invoice' }}</h1>
            <v-chip :color="invoiceStatusColor(i.status)">{{ i.status === 'issued' ? 'unpaid' : i.status }}</v-chip>
            <v-spacer />
            <v-btn :href="`/api/invoices/${i.id}/pdf`" prepend-icon="mdi-file-pdf-box" variant="tonal">Download PDF</v-btn>
            <template v-if="can('invoices.manage')">
                <template v-if="i.status === 'draft'">
                    <v-btn v-if="!editing" prepend-icon="mdi-pencil" variant="tonal" @click="editing = true">Edit</v-btn>
                    <v-btn color="primary" prepend-icon="mdi-check" @click="act('issue', undefined, 'Issued. The invoice has its number now.')">Issue</v-btn>
                    <v-btn color="error" variant="text" @click="remove">Delete draft</v-btn>
                </template>
                <v-btn v-if="i.status === 'issued'" color="success" prepend-icon="mdi-cash-check" @click="paidOpen = true">Mark paid</v-btn>
                <v-btn v-if="i.status !== 'draft'" prepend-icon="mdi-email-outline" variant="tonal" @click="act('email', undefined, `Sent to ${i.customer.email}.`)">Email to customer</v-btn>
                <v-btn v-if="i.status === 'issued' || i.status === 'paid'" color="error" variant="text" @click="voidOpen = true">Void</v-btn>
            </template>
        </div>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
        <v-alert v-if="notice" type="success" variant="tonal" density="compact" class="mb-4">{{ notice }}</v-alert>

        <InvoiceEditor v-if="editing" :invoice="i" @saved="(x) => { invoice = x; editing = false; notice = 'Draft saved.'; }" />

        <v-card v-else variant="outlined" class="pa-6">
            <v-row>
                <v-col cols="12" md="6">
                    <div class="text-caption">Bill to</div>
                    <div class="text-h6">{{ i.customer.name }}</div>
                    <div style="white-space: pre-line">{{ i.customer.address }}</div>
                    <div v-if="i.customer.gstin">GSTIN {{ i.customer.gstin }}</div>
                    <div class="text-medium-emphasis">{{ i.customer.email }}</div>
                </v-col>
                <v-col cols="12" md="6" class="text-md-right">
                    <div>Date: {{ i.issue_date || 'when issued' }}</div>
                    <div v-if="i.due_date">Due: {{ i.due_date }}</div>
                    <div>Place of supply: {{ i.place_of_supply }} {{ gstStateName(i.place_of_supply) }}</div>
                </v-col>
            </v-row>
            <v-table class="mt-4" density="compact">
                <thead>
                    <tr>
                        <th>Description</th><th>HSN/SAC</th><th class="text-right">Qty</th><th class="text-right">Rate</th><th class="text-right">Taxable</th><th class="text-right">GST</th>
                        <template v-if="i.tax_type === 'igst'"><th class="text-right">IGST</th></template>
                        <template v-else><th class="text-right">CGST</th><th class="text-right">SGST</th></template>
                        <th class="text-right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(l, n) in i.items" :key="n">
                        <td>{{ l.description }}</td><td>{{ l.hsn_sac }}</td><td class="text-right">{{ l.quantity }} {{ l.unit }}</td><td class="text-right">{{ rupees(l.unit_price) }}</td>
                        <td class="text-right">{{ rupees(l.taxable) }}</td><td class="text-right">{{ l.gst_rate }}%</td>
                        <template v-if="i.tax_type === 'igst'"><td class="text-right">{{ rupees(l.igst) }}</td></template>
                        <template v-else><td class="text-right">{{ rupees(l.cgst) }}</td><td class="text-right">{{ rupees(l.sgst) }}</td></template>
                        <td class="text-right">{{ rupees(l.total) }}</td>
                    </tr>
                </tbody>
            </v-table>
            <div class="text-right mt-4">
                <div>Taxable value: {{ rupees(i.totals.taxable) }}</div>
                <template v-if="i.tax_type === 'igst'"><div>IGST: {{ rupees(i.totals.igst) }}</div></template>
                <template v-else><div>CGST: {{ rupees(i.totals.cgst) }}</div><div>SGST: {{ rupees(i.totals.sgst) }}</div></template>
                <div class="text-h5">Total: {{ rupees(i.totals.total) }}</div>
                <div class="text-caption">{{ i.amount_in_words }}</div>
            </div>
            <p v-if="i.paid" class="mt-4">Paid on {{ i.paid.date }}<span v-if="i.paid.method"> by {{ i.paid.method }}</span><span v-if="i.paid.reference"> (ref. {{ i.paid.reference }})</span>.</p>
            <p v-if="i.void_reason" class="mt-4">Void: {{ i.void_reason }}</p>
            <p v-if="i.notes" class="mt-4" style="white-space: pre-line">{{ i.notes }}</p>
            <p v-if="i.terms" class="mt-2 text-medium-emphasis" style="white-space: pre-line">{{ i.terms }}</p>
            <template v-if="can('invoices.view') && i.history?.length">
                <v-divider class="my-4" />
                <div class="text-caption" v-for="(h, n) in i.history" :key="n">{{ when(h.at) }} · {{ h.event }}<span v-if="h.by"> by {{ h.by }}</span></div>
            </template>
        </v-card>

        <v-dialog v-model="paidOpen" max-width="440">
            <v-card title="Mark as paid">
                <v-card-text>
                    <v-text-field v-model="payment.date" type="date" label="Paid on" variant="outlined" />
                    <v-combobox v-model="payment.method" :items="['Bank transfer', 'UPI', 'Card', 'Cash', 'Cheque']" label="How" variant="outlined" />
                    <v-text-field v-model="payment.reference" label="Reference (UTR, cheque number)" variant="outlined" />
                </v-card-text>
                <v-card-actions><v-spacer /><v-btn @click="paidOpen = false">Cancel</v-btn><v-btn color="success" variant="flat" @click="paidOpen = false; act('paid', payment, 'Marked paid.')">Mark paid</v-btn></v-card-actions>
            </v-card>
        </v-dialog>
        <v-dialog v-model="voidOpen" max-width="440">
            <v-card title="Void this invoice">
                <v-card-text>
                    <p class="mb-4">The number stays used and the invoice stays on record, marked void.</p>
                    <v-text-field v-model="reason" label="Why" variant="outlined" />
                </v-card-text>
                <v-card-actions><v-spacer /><v-btn @click="voidOpen = false">Cancel</v-btn><v-btn color="error" variant="flat" :disabled="!reason.trim()" @click="voidOpen = false; act('void', { reason }, 'Voided.')">Void</v-btn></v-card-actions>
            </v-card>
        </v-dialog>
    </v-container>
</template>
