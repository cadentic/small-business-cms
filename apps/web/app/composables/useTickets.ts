export type TicketMessage = { id: string; from: 'customer' | 'staff'; author: string; at: string | null; body: string; additional?: string | null; files?: { name: string; url: string }[] };
export type Ticket = {
    number: string;
    subject: string;
    status: string;
    name: string;
    email: string;
    company?: string | null;
    category?: string | null;
    created_at: string | null;
    updated_at: string | null;
    closed_at: string | null;
    messages: TicketMessage[];
};
export type TicketSummary = Omit<Ticket, 'messages'> & { messages: number };

export const TICKET_STATUSES = ['open', 'answered', 'customer replied', 'closed'];

export const statusColor = (s: string) => ({ open: 'info', answered: 'success', 'customer replied': 'warning', closed: 'grey' })[s] ?? 'info';

/** A date from the API as the visitor's local date and time. */
export const when = (iso: string | null | undefined) => (iso ? new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : '');
