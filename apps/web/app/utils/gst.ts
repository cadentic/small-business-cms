/** GST state codes (the first two digits of a GSTIN), for the place of supply. */
export const GST_STATES: { code: string; name: string }[] = [
    ['01', 'Jammu and Kashmir'], ['02', 'Himachal Pradesh'], ['03', 'Punjab'], ['04', 'Chandigarh'], ['05', 'Uttarakhand'],
    ['06', 'Haryana'], ['07', 'Delhi'], ['08', 'Rajasthan'], ['09', 'Uttar Pradesh'], ['10', 'Bihar'], ['11', 'Sikkim'],
    ['12', 'Arunachal Pradesh'], ['13', 'Nagaland'], ['14', 'Manipur'], ['15', 'Mizoram'], ['16', 'Tripura'], ['17', 'Meghalaya'],
    ['18', 'Assam'], ['19', 'West Bengal'], ['20', 'Jharkhand'], ['21', 'Odisha'], ['22', 'Chhattisgarh'], ['23', 'Madhya Pradesh'],
    ['24', 'Gujarat'], ['26', 'Dadra and Nagar Haveli and Daman and Diu'], ['27', 'Maharashtra'], ['29', 'Karnataka'], ['30', 'Goa'],
    ['31', 'Lakshadweep'], ['32', 'Kerala'], ['33', 'Tamil Nadu'], ['34', 'Puducherry'], ['35', 'Andaman and Nicobar Islands'],
    ['36', 'Telangana'], ['37', 'Andhra Pradesh'], ['38', 'Ladakh'], ['97', 'Other Territory'], ['96', 'Outside India'],
].map(([code, name]) => ({ code, name }));

export const gstStateItems = GST_STATES.map((s) => ({ value: s.code, title: `${s.code} ${s.name}` }));
export const gstStateName = (code?: string | null) => GST_STATES.find((s) => s.code === code)?.name ?? '';

export const rupees = (v: number | null | undefined) => `₹${Number(v ?? 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

export const invoiceStatusColor = (s: string) => ({ draft: 'grey', issued: 'info', paid: 'success', void: 'error' })[s] ?? 'grey';

export type InvoiceLine = { description: string; hsn_sac: string; quantity: number; unit: string; unit_price: number; gst_rate: number; taxable?: number; cgst?: number; sgst?: number; igst?: number; total?: number };
export type InvoiceCustomer = { ref: string; name: string; email: string; gstin: string; address: string; state: string; state_code: string };
export type Invoice = {
    id: string;
    number: string | null;
    status: 'draft' | 'issued' | 'paid' | 'void';
    customer: InvoiceCustomer;
    place_of_supply: string;
    issue_date: string | null;
    due_date: string | null;
    items: InvoiceLine[];
    notes: string;
    terms: string;
    tax_type: 'cgst_sgst' | 'igst';
    totals: { taxable: number; cgst: number; sgst: number; igst: number; total: number };
    amount_in_words: string;
    paid?: { date: string; method: string; reference: string };
    void_reason?: string;
    history?: { at: string; by: string | null; event: string }[];
};
