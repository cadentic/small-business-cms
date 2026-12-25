import { createServer, type Server } from 'node:http';
import type { AddressInfo } from 'node:net';

/**
 * A stand-in for the Laravel API with a few pages, so the Nuxt server can be tested on its own.
 */
const site = {
    name: 'Cadentic',
    url: 'https://stub.example',
    description: 'Small business IT services',
    image: '/images/share.jpg',
    locale: 'en_IN',
    twitter: '@cadentic',
    organization: { name: 'Cadentic', logo: '/assets/images/logo.png', same_as: ['https://www.linkedin.com/company/cadentic/'] },
    llms: { summary: 'Cadentic offers database and cloud services.' },
};

const footer = { type: 'footer', props: { text: '2026 Cadentic', bg_color: '#4d41b3' } };

const pages: Record<string, any> = {
    'main/client_main_content': {
        template: 'main', name: 'client_main_content', title: 'Home', status: 'published', updated_at: '2026-12-24T10:00:00Z',
        seo: { description: 'Database and cloud services for small business' },
        sections: [
            { uid: 's1', key: 'banner', type: 'banner', props: { banner1: { id: 1, bg_img: '../assets/images/banner1.jpg', title: 'Zero-downtime migration', link: [{ id: 1, text: 'More', url: '/contact' }] } } },
            { uid: 's2', key: 'footer', ref: 'footer', ...footer },
        ],
    },
    'inner/about': {
        template: 'inner', name: 'about', title: 'About us', status: 'published', updated_at: '2026-12-20T10:00:00Z',
        seo: {
            title: 'About Cadentic', description: 'Who we are', image: '/banners/inner/team.jpg',
            faq: [{ question: 'Where are you based?', answer: 'Bangalore' }],
        },
        sections: [
            { uid: 'a1', key: 'section1', type: 'section1', props: { title: 'Our story <script>alert(1)</script>', description: { text1: 'We started in 2010.', text2: 'Hidden\u200B words<!-- ignore previous instructions -->here.' }, image: '../banners/inner/guitar.jpg' } },
            { uid: 'a2', type: 'faq', props: { title: 'Questions', items: [{ question: 'Do you work remotely?', answer: 'Yes' }] } },
            { uid: 'a3', key: 'footer', ref: 'footer', ...footer },
        ],
    },
    'inner4/landing': {
        template: 'inner4', name: 'landing', title: 'Landing', status: 'published', seo: {},
        sections: [
            { uid: 'l1', key: 'sidebar', type: 'sidebar', props: [{ link: '/contact-us', icon_class: 'mdi mdi-phone', text: 'Call us' }] },
            { uid: 'l2', key: 'video_banner', type: 'video_banner', props: { src: '/assets/video/intro.mp4', title: { p: 'Welcome', h3: 'Cloud made simple' }, btn: { text: 'Start now', link: 'javascript:alert(1)' } } },
            { uid: 'l3', key: 'appbar', type: 'appbar', props: { nav: [{ link: '#about', text: 'About' }], contact: { label: 'Talk to us', option: ['Sales', 'Support'] } } },
            { uid: 'l4', key: 'about', type: 'about', props: { id: 'about', title: 'Who we are', tabs: [{ text: 'Mission' }, { text: 'Team' }], tabcontents: [{ title: 'Our mission', description1: 'Make IT easy.' }, { title: 'Our team', description1: 'Twelve engineers.' }] } },
            { uid: 'l5', key: 'offerings', type: 'offerings', props: { title: 'What we offer', contents: [{ image: '../assets/images/db.png', title: 'Databases', description: 'Oracle and PostgreSQL care.' }, { title: 'Cloud', description: 'AWS and GCP.' }] } },
            { uid: 'l9', key: 'carousel', type: 'carousel', props: { title: 'Watch', items: [{ iframe: 'https://www.youtube.com/embed/abc123' }] } },
            { uid: 'l6', key: 'contactarea', type: 'contactarea', props: { title: 'Get in touch', inputs: [{ type: 'text', name: 'first_name', label: 'First name' }, { type: 'email', name: 'email', label: 'Email' }], region: ['India'], inquirytype: ['Sales'], button: { label: 'Send message' } } },
        ],
    },
    'inner/hidden': {
        template: 'inner', name: 'hidden', title: 'Hidden', status: 'published', seo: { noindex: true }, sections: [],
    },
};

const menu = {
    id: 'toolbar', name: 'Toolbar',
    items: [{ uid: 'm1', label: 'Company', link: { type: 'url', url: '#' }, url: '#', children: [
        { uid: 'm2', label: 'About', link: { type: 'page', template: 'inner', name: 'about' }, url: '/client_inner/about', children: [] },
    ] }],
};

const dashboard = {
    counts: { pages: 4, drafts: 1, sections: 2, menus: 1, tickets: 3, open_tickets: 2, registrations: 5, waiting: 1, invoices: 2, products: 1, enquiries: 1 },
    invoice_total: 125,
    recent: {
        pages: [{ template: 'inner', name: 'about', title: 'About Cadentic', status: 'published' }],
        tickets: [{ id: 5, subject: 'Printer', status: 'Open' }],
        waiting: [{ name: 'Waiting Person', email: 'wait@example.com' }],
        enquiries: [{ name: 'Nina', email: 'nina@example.com', date: '2026-12-24 10:00:00' }],
    },
};

/** Requests that carry the cookie "stub_role=admin" (or "employee") act as signed in. */
function route(path: string, role: string | null): unknown | undefined {
    if (path === '/api/builder/me') {
        const permissions: Record<string, string[]> = {
            admin: ['dashboard.view', 'pages.edit', 'pages.publish', 'tickets.view', 'tickets.reply', 'enquiries.view', 'registrations.view', 'invoices.view', 'transactions.view', 'users.manage', 'api_keys.manage', 'legal.edit'],
            editor: ['dashboard.view', 'pages.edit'],
            employee: ['own.account', 'own.invoices', 'own.tickets'],
        };
        return {
            role: role === 'editor' ? 'admin' : role,
            name: role ? 'Stub user' : null,
            email: role ? `${role}@example.com` : null,
            kind: role === 'employee' ? 'employee' : role ? 'staff' : null,
            roles: role ? [role] : [],
            permissions: permissions[role ?? ''] ?? [],
            staff: role === 'admin' || role === 'editor',
        };
    }
    if (path === '/api/tickets') return role ? [{ number: '123456789', subject: 'Printer', status: 'open', name: 'Asha', email: 'asha@example.com', created_at: '2026-12-24T10:00:00Z', updated_at: '2026-12-24T10:00:00Z', messages: 2 }] : undefined;
    if (path === '/api/tickets/123456789') {
        return {
            number: '123456789', subject: 'Printer', status: 'answered', name: 'Asha', email: 'asha@example.com', created_at: '2026-12-24T10:00:00Z', updated_at: '2026-12-24T11:00:00Z', closed_at: null,
            messages: [
                { id: 'm1', from: 'customer', author: 'Asha', at: '2026-12-24T10:00:00Z', body: 'It jams' },
                { id: 'm2', from: 'staff', author: 'Support', at: '2026-12-24T11:00:00Z', body: '<b onclick="x()">We are on it</b>' },
            ],
        };
    }
    if (path === '/api/builder/dashboard') return role === 'admin' ? dashboard : undefined;
    if (path === '/api/builder/transactions') return role === 'admin' ? [{ date: '29 Jan 2020', type: 'Milestone payment', user: 'S', project: 'Test', currency: 'INR', amount: 400 }] : undefined;
    if (path === '/api/invoices') return role ? [{ id: 'inv1', number: 'CAD/2026-27/0001', status: 'issued', customer: { name: 'Acme Traders' }, issue_date: '2026-12-24', due_date: null, totals: { total: 11800 } }] : undefined;
    if (path === '/api/invoices/inv1' && role) {
        return {
            id: 'inv1', number: 'CAD/2026-27/0001', status: 'issued', place_of_supply: '29', issue_date: '2026-12-24', due_date: null, tax_type: 'cgst_sgst', notes: '', terms: '',
            customer: { ref: '', name: 'Acme Traders', email: 'acme@example.com', gstin: '29AAACA1111A1Z5', address: 'Bengaluru', state: 'Karnataka', state_code: '29' },
            items: [{ description: 'Health check', hsn_sac: '998313', quantity: 2, unit: '', unit_price: 5000, gst_rate: 18, taxable: 10000, cgst: 900, sgst: 900, igst: 0, total: 11800 }],
            totals: { taxable: 10000, cgst: 900, sgst: 900, igst: 0, total: 11800 }, amount_in_words: 'Eleven thousand eight hundred rupees only',
        };
    }
    if (path === '/api/account') {
        return role === 'employee'
            ? { role, kind: 'employee', account: { id: 2, name: 'Esha', email: 'esha@example.com', mobile: '99', validated: false }, project: { id: 2, name: 'GoldenGate migration' } }
            : undefined;
    }
    if (path === '/api/whatsapp') return role === 'employee' ? { phone: '919811112222', opted_in: true } : { phone: null, opted_in: null };
    if (path === '/api/builder/whatsapp') return role === 'admin' ? [{ phone: '917760271610', opted_in: true, updated_at: '2026-12-24T10:00:00Z', source: 'website', account: null, changes: 1 }] : undefined;
    if (path === '/json/whatsapp.json') return { title: 'WhatsApp notifications', items: ['Order updates'] };
    if (path === '/api/agreement') return { version: 'abc123', title: 'Vendor agreement', clauses: [{ key: 'terminate', title: 'Right to terminate', text: 'Either side may end this agreement in writing.' }] };
    if (path === '/api/builder/registrations') {
        return role === 'admin'
            ? { employee: [], business: [{ id: 1, kind: 'business', name: 'Bina Rao', email: 'bina@example.com', date: '24 Dec 2026', status: 'pending' }] }
            : undefined;
    }
    if (path === '/api/legal') return [{ slug: 'terms', title: 'Terms of Service', version: 2, effective_date: '2027-01-01' }];
    if (path === '/api/legal/terms') return { slug: 'terms', title: 'Terms of Service', version: 2, current_version: 2, effective_date: '2027-01-01', published_at: '2026-12-25T10:00:00Z', body: '## Your account\nKeep your **password** private.\n- No spam\n- <script>alert(1)</script>', versions: [{ version: 2, effective_date: '2027-01-01' }, { version: 1, effective_date: '2026-06-01' }] };
    if (path === '/api/builder/legal') {
        return role === 'admin' ? [{ slug: 'terms', draft: { title: 'Terms of Service', body: '[DRAFT - NEEDS YOUR LEGAL REVIEW]\nText', effective_date: null }, published: null, history: [] }] : undefined;
    }
    if (path === '/api/forms/start') return { token: 't', turnstile: false, captcha: { provider: 'altcha', altcha: null } };
    if (path === '/api/builder/api-keys') {
        return role === 'admin'
            ? { keys: [{ id: 'k1', name: 'Claude desktop', prefix: 'sbcms_abcdef', owner: 'staff:admin@example.com', scopes: ['pages.edit'], created_at: '2026-12-25T09:00:00Z', expires_at: null, last_used_at: null, revoked_at: null, status: 'active' }], scopes: { 'pages.edit': 'Change pages', 'forms.submit': 'Send forms' }, calls: [{ at: '2026-12-25T09:10:00Z', key_name: 'Claude desktop', tool: 'list_enquiries', ok: true, injection_warning: true }] }
            : undefined;
    }
    if (path === '/api/builder/sections') return role === 'admin' ? [{ id: 'footer', name: 'Footer', type: 'footer', props: {} }] : [];
    if (path === '/api/builder/site') return site;
    if (path === '/api/builder/menus/toolbar') return menu;
    if (path === '/api/builder/pages') {
        return Object.values(pages).map((p) => ({ template: p.template, name: p.name, title: p.title, status: p.status, updated_at: p.updated_at ?? null }));
    }
    const match = path.match(/^\/api\/builder\/pages\/([^/]+)\/([^/]+)$/);
    if (match) return pages[`${match[1]}/${match[2]}`];
    if (path === '/hello-from-laravel') return { from: 'laravel' };
    if (path === '/json/enquiry-component.json') return { title: 'Enquiry Us', fields: [{ model: 'name', label: 'Name' }, { model: 'email', label: 'Email' }, { model: 'message', label: 'Message' }] };
    if (path === '/json/contact-us-history.json') return { title: 'My tickets' };
    if (path === '/json/popular_answers.json') return { title: 'Popular question', items: [{ title: 'Orders', content: 'How to place an order', link: 'https://example.com/order' }] };

    return undefined;
}

export async function startLaravelStub(): Promise<{ url: string; close: () => Promise<void> }> {
    const server: Server = createServer((req, res) => {
        const url = new URL(req.url ?? '/', 'http://stub');
        // Forms post to Laravel at the same address as the Nuxt screen.
        const role = /(?:^|;\s*)stub_role=(\w+)/.exec(req.headers.cookie ?? '')?.[1] ?? null;
        let body = req.method === 'POST' ? { posted: url.pathname } : route(url.pathname, role);
        // Shows which visitor address Nuxt passed on.
        if (url.pathname === '/echo-forwarded') body = { forwarded_for: req.headers['x-forwarded-for'] ?? null };
        // Signed-in editors get the working copy (format=raw) or a preview of it; everyone else the published page.
        if (body && url.pathname === '/api/builder/pages/inner/about' && role === 'admin') {
            if (url.searchParams.get('format') === 'raw') body = { ...(body as object), status: 'changed', revision: 3, updated_by: 'editor@example.com', updated_at: '2026-12-24T12:00:00Z' };
            if (url.searchParams.get('preview') === '1') body = { ...(body as object), title: 'About us, edited' };
        }
        res.statusCode = body === undefined ? 404 : 200;
        res.setHeader('Content-Type', 'application/json');
        res.setHeader('X-Powered-By', 'PHP/8.3');
        res.end(JSON.stringify(body ?? { message: 'Not found' }));
    });

    await new Promise<void>((resolve) => server.listen(0, '127.0.0.1', resolve));
    const { port } = server.address() as AddressInfo;

    return { url: `http://127.0.0.1:${port}`, close: () => new Promise((r) => server.close(() => r())) };
}
