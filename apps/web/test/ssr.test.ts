import { fileURLToPath } from 'node:url';
import { afterAll, describe, expect, it } from 'vitest';
import { $fetch, fetch, setup } from '@nuxt/test-utils/e2e';
import { startLaravelStub } from './fixtures/laravel-stub';

const stub = await startLaravelStub();
process.env.NUXT_LARAVEL_URL = stub.url;
process.env.NUXT_PUBLIC_SITE_URL = 'https://www.cadentic.example';

await setup({
    rootDir: fileURLToPath(new URL('..', import.meta.url)),
    server: true,
    browser: false,
});

afterAll(() => stub.close());

const jsonLd = (html: string) => {
    const match = html.match(/<script[^>]*type="application\/ld\+json"[^>]*>([\s\S]*?)<\/script>/);
    return match ? JSON.parse(match[1]) : null;
};

describe('server-rendered pages', () => {
    it('renders the home page sections on the server', async () => {
        const html = await $fetch<string>('/');

        expect(html).toContain('data-section="banner"');
        expect(html).toContain('Zero-downtime migration');
        expect(html).toContain('url(/assets/images/banner1.jpg)');
        expect(html).toContain('2026 Cadentic');
    });

    it('sets the title, description, canonical, Open Graph and Twitter tags', async () => {
        const html = await $fetch<string>('/client_inner/about');

        expect(html).toContain('<title>About Cadentic</title>');
        expect(html).toMatch(/<meta name="description" content="Who we are">/);
        expect(html).toContain('<link rel="canonical" href="https://www.cadentic.example/client_inner/about">');
        expect(html).toMatch(/<meta property="og:title" content="About Cadentic">/);
        expect(html).toMatch(/<meta property="og:image" content="https:\/\/www.cadentic.example\/banners\/inner\/team.jpg">/);
        expect(html).toMatch(/<meta property="og:locale" content="en_IN">/);
        expect(html).toMatch(/<meta name="twitter:card" content="summary_large_image">/);
        expect(html).toMatch(/<meta name="twitter:site" content="@cadentic">/);
        expect(html).toMatch(/<meta name="robots" content="index, follow">/);
    });

    it('uses the site defaults when a page has no SEO fields of its own', async () => {
        const html = await $fetch<string>('/');

        expect(html).toContain('<title>Cadentic</title>');
        expect(html).toMatch(/<meta property="og:image" content="https:\/\/www.cadentic.example\/images\/share.jpg">/);
    });

    it('adds structured data for the organisation, page, breadcrumbs and FAQ', async () => {
        const data = jsonLd(await $fetch<string>('/client_inner/about'));
        const types = data['@graph'].map((n: any) => n['@type']);

        expect(types).toEqual(expect.arrayContaining(['Organization', 'WebSite', 'WebPage', 'BreadcrumbList', 'FAQPage']));
        const faq = data['@graph'].find((n: any) => n['@type'] === 'FAQPage');
        expect(faq.mainEntity.map((q: any) => q.name)).toEqual(['Where are you based?', 'Do you work remotely?']);
        expect(data['@graph'][0].sameAs).toEqual(['https://www.linkedin.com/company/cadentic/']);
    });

    it('escapes content from the JSON instead of running it', async () => {
        const html = await $fetch<string>('/client_inner/about');

        expect(html).not.toContain('<script>alert(1)</script>');
        expect(html).toContain('Our story');
    });

    it('draws the inner page types with their own designed sections', async () => {
        const html = await $fetch<string>('/client_inner4/landing');

        expect(html).toContain('class="cms-rail"');
        expect(html).toContain('Call us');
        expect(html).toContain('class="cms-videobanner"');
        expect(html).toContain('Cloud made simple');
        expect(html).not.toMatch(/href="javascript:/);
        expect(html).toContain('class="cms-subnav"');
        expect(html).toContain('Our mission');
        expect(html).toContain('Mission');
        expect(html).toContain('Databases');
        expect(html).toContain('/assets/images/db.png');
        expect(html).toContain('Send message');
        expect(html).toContain('class="cms-contact"');

        const inner = await $fetch<string>('/client_inner/about');
        expect(inner).toContain('class="cms-hero"');
        expect(inner).toContain('We started in 2010.');
    });

    it('marks noindex pages for robots', async () => {
        const html = await $fetch<string>('/client_inner/hidden');

        expect(html).toMatch(/<meta name="robots" content="noindex, nofollow">/);
    });

    it('answers 404 for a page that does not exist', async () => {
        const res = await fetch('/client_inner/missing', { headers: { accept: 'text/html' } });

        expect(res.status).toBe(404);
    });
});

describe('robots, sitemap and llms files', () => {
    it('lists indexable pages in sitemap.xml', async () => {
        const xml = await $fetch<string>('/sitemap.xml');

        expect(xml).toContain('<loc>https://www.cadentic.example/</loc>');
        expect(xml).toContain('<loc>https://www.cadentic.example/client_inner/about</loc><lastmod>2026-12-20</lastmod>');
        expect(xml).not.toContain('hidden');
    });

    it('points robots.txt at the sitemap and keeps the admin out', async () => {
        const txt = await $fetch<string>('/robots.txt');

        expect(txt).toContain('Sitemap: https://www.cadentic.example/sitemap.xml');
        expect(txt).toContain('Disallow: /builder');
    });

    it('builds llms.txt and llms-full.txt from the published pages', async () => {
        const index = await $fetch<string>('/llms.txt');
        expect(index).toMatch(/^# Cadentic/);
        expect(index).toContain('> Cadentic offers database and cloud services.');
        expect(index).toContain('- [About Cadentic](https://www.cadentic.example/client_inner/about): Who we are');
        expect(index).not.toContain('Hidden');

        const full = await $fetch<string>('/llms-full.txt');
        expect(full).toContain('We started in 2010.');
        expect(full).toContain('Q: Where are you based?');
        expect(full).not.toContain('guitar.jpg');
    });
});

describe('builder screens', () => {
    it('sends visitors who are not signed in to the sign-in page, and keeps the screens out of search', async () => {
        const res = await fetch('/builder', { redirect: 'manual' });

        expect(res.status).toBe(302);
        expect(res.headers.get('location')).toBe('/login?next=/builder');
        expect(res.headers.get('x-robots-tag')).toBe('noindex');
    });

    it('shows each staff role only its own screens', async () => {
        const as = (role: string) => ({ headers: { cookie: `stub_role=${role}`, accept: 'text/html' } });

        const editor = await $fetch<string>('/builder', as('editor'));
        expect(editor).toContain('Shared sections');
        expect(editor).not.toContain('Support tickets');
        expect(editor).not.toContain('People and roles');

        const tickets = await fetch('/builder/tickets', as('editor'));
        expect(tickets.status).toBe(403);

        const customer = await fetch('/builder', as('employee'));
        expect(customer.status).toBe(403);

        const admin = await $fetch<string>('/builder/tickets', as('admin'));
        expect(admin).toContain('Support tickets');
        expect(admin).toContain('People and roles');
        expect(admin).toContain('#123456789 Printer');
    });
});

describe('admin and account screens', () => {
    const as = (role: string) => ({ headers: { cookie: `stub_role=${role}`, accept: 'text/html' } });

    it('shows the dashboard with counts and transactions to admins only', async () => {
        const visitor = await fetch('/admin', { redirect: 'manual' });
        expect(visitor.headers.get('location')).toBe('/login?next=/admin');

        const html = await $fetch<string>('/admin', as('admin'));
        expect(html).toContain('Dashboard');
        expect(html).toContain('1 waiting for approval');
        expect(html).toContain('Waiting Person');
        expect(html).toContain('Milestone payment');
        expect(html).not.toContain('Admins only');
    });

    it('sends the old admin form addresses to the page builder', async () => {
        const form = await fetch('/admin/formA/client_main_content', { redirect: 'manual' });
        expect(form.status).toBe(301);
        expect(form.headers.get('location')).toBe('/builder/pages/main/client_main_content');

        const inner = await fetch('/admin/innerFormBlank1/page1', { redirect: 'manual' });
        expect(inner.headers.get('location')).toBe('/builder/pages/innerblank2/page1');

        const old = await fetch('/admin/manage/v1/dashboard', { redirect: 'manual' });
        expect(old.headers.get('location')).toBe('/admin');
    });

    it('moves the employee dashboard to the account screen', async () => {
        const res = await fetch('/employee', { redirect: 'manual' });
        expect(res.status).toBe(301);
        expect(res.headers.get('location')).toBe('/account');

        const visitor = await fetch('/account', { redirect: 'manual' });
        expect(visitor.headers.get('location')).toBe('/login?next=/account');

        const html = await $fetch<string>('/account', as('employee'));
        expect(html).toContain('Hello, Esha');
        expect(html).toContain('waiting for approval');
        expect(html).toContain('GoldenGate migration');
    });
});

describe('other screens', () => {
    it('renders the enquiry, tickets, ticket and search screens', async () => {
        expect(await $fetch<string>('/enquiry')).toContain('Enquiry Us');
        expect(await $fetch<string>('/contact')).toContain('Sign in');
        expect(await $fetch<string>('/contact', { headers: { cookie: 'stub_role=employee' } })).toContain('Printer');

        const ticket = await $fetch<string>('/contact/123456789?token=abc');
        expect(ticket).toContain('Ticket 123456789');
        expect(ticket).toContain('We are on it');
        expect(ticket).not.toContain('<b onclick');

        expect(await $fetch<string>('/searchfaq?q=order')).toContain('How to place an order');
        expect(await $fetch<string>('/login')).toContain('Cadentic account sign in');
    });

    it('renders the registration and project forms', async () => {
        const signUp = await $fetch<string>('/employeeregistration');
        expect(signUp).toContain('Employee sign up');
        // The agreement is loaded with the page so it can be read before signing.
        expect(signUp).toContain('Either side may end this agreement in writing.');
        expect(await $fetch<string>('/businessregistration')).toContain('Business registration');
        expect(await $fetch<string>('/businessproject')).toContain('Your business project');
        expect(await $fetch('/employeeregistration', { method: 'POST', body: {} })).toEqual({ posted: '/employeeregistration' });
        expect(await $fetch('/sendemail', { method: 'POST', body: {} })).toEqual({ posted: '/sendemail' });
    });

    it('shows the page editor with its publishing state', async () => {
        const html = await $fetch<string>('/builder/pages/inner/about', { headers: { cookie: 'stub_role=admin' } });
        expect(html).toContain('Changes not published yet');
        expect(html).toContain('Publish');
        expect(html).toContain('Discard changes');
        expect(html).toContain('Last saved by editor@example.com');
    });

    it('shows unpublished changes only in a preview', async () => {
        expect(await $fetch<string>('/client_inner/about', { headers: { cookie: 'stub_role=admin' } })).not.toContain('About us, edited');
        const preview = await $fetch<string>('/client_inner/about?preview=1', { headers: { cookie: 'stub_role=admin' } });
        expect(preview).toContain('About us, edited');
        expect(preview).toMatch(/<meta name="robots" content="noindex, nofollow"/);
    });

    it('asks for a texted code before a WhatsApp choice, and shows a confirmed number its choice', async () => {
        const guest = await $fetch<string>('/whatsapp');
        expect(guest).toContain('Text me a code');
        expect(guest).not.toContain('Opt out');
        const signedIn = await $fetch<string>('/whatsapp', { headers: { cookie: 'stub_role=employee' } });
        expect(signedIn).toContain('You get WhatsApp messages from us on this number.');
        expect(await $fetch<string>('/builder/whatsapp', { headers: { cookie: 'stub_role=admin' } })).toContain('+917760271610');
    });

    it('lets people attach files to a new ticket', async () => {
        expect(await $fetch<string>('/contact-us')).toContain('up to 5 files of 10 MB each');
    });

    it('lists sign-ups waiting for approval', async () => {
        const html = await $fetch<string>('/builder/registrations', { headers: { cookie: 'stub_role=admin' } });
        expect(html).toContain('Registrations');
        expect(html).toContain('Bina Rao');
        expect(html).toContain('Waiting');
    });

    it('asks visitors to sign in before the invoice screens', async () => {
        const create = await fetch('/invoices/new', { redirect: 'manual' });
        expect(create.headers.get('location')).toBe('/login?next=/invoices/new');
        const all = await fetch('/invoices', { redirect: 'manual' });
        expect(all.headers.get('location')).toBe('/login?next=/invoices');
        const old = await fetch('/allinvoices', { redirect: 'manual' });
        expect(old.headers.get('location')).toBe('/invoices');
    });

    it('shows invoices with their GST split, and the new-invoice form only to finance', async () => {
        const as = (role: string) => ({ headers: { cookie: `stub_role=${role}`, accept: 'text/html' } });

        const list = await $fetch<string>('/invoices', as('employee'));
        expect(list).toContain('CAD/2026-27/0001');
        expect(list).not.toContain('New invoice');

        const one = await $fetch<string>('/invoices/inv1', as('employee'));
        expect(one).toContain('Acme Traders');
        expect(one).toContain('CGST');
        expect(one).toContain('₹11,800.00');
        expect(one).toContain('/api/invoices/inv1/pdf');
        expect(one).not.toContain('Mark paid');

        expect((await fetch('/invoices/new', as('employee'))).status).toBe(403);
    });

    it('answers 404 for a ticket that does not exist', async () => {
        const res = await fetch('/contact/770000000', { headers: { accept: 'text/html' } });
        expect(res.status).toBe(404);
    });

    it('sends form posts on those screens to Laravel', async () => {
        expect(await $fetch('/enquiry', { method: 'POST', body: {} })).toEqual({ posted: '/enquiry' });
        expect(await $fetch('/login', { method: 'POST', body: {} })).toEqual({ posted: '/login' });
        expect(await $fetch('/contact/123456789', { method: 'POST', body: {} })).toEqual({ posted: '/contact/123456789' });
    });
});

describe('forwarding to Laravel', () => {
    it('passes other paths to the Laravel app', async () => {
        const res = await fetch('/hello-from-laravel');
        expect(await res.json()).toEqual({ from: 'laravel' });
        // Laravel's own address and PHP version stay private.
        expect(res.headers.get('x-powered-by')).toBeNull();
        expect(res.headers.get('host')).toBeNull();
    });
});

describe('security', () => {
    it('sends a content security policy with a fresh nonce on every inline script', async () => {
        const res = await fetch('/client_inner/about');
        const csp = res.headers.get('content-security-policy') ?? '';
        const nonce = /'nonce-([^']+)'/.exec(csp)?.[1];
        const html = await res.text();

        expect(nonce).toBeTruthy();
        expect(csp).toContain("object-src 'none'");
        expect(csp).toContain("frame-ancestors 'self'");
        expect(res.headers.get('x-content-type-options')).toBe('nosniff');
        expect(res.headers.get('x-frame-options')).toBe('SAMEORIGIN');
        expect(res.headers.get('referrer-policy')).toBe('strict-origin-when-cross-origin');

        const scripts = html.match(/<script\b[^>]*>/g) ?? [];
        expect(scripts.length).toBeGreaterThan(0);
        for (const tag of scripts) expect(tag).toContain(`nonce="${nonce}"`);

        const again = (await fetch('/client_inner/about')).headers.get('content-security-policy');
        expect(again).not.toBe(csp);
    });

    it('passes the visitor address to Laravel and ignores one the visitor made up', async () => {
        const res = await $fetch<{ forwarded_for: string }>('/echo-forwarded', { method: 'POST', headers: { 'X-Forwarded-For': '6.6.6.6' } });
        expect(res.forwarded_for).not.toContain('6.6.6.6');
        expect(res.forwarded_for).toMatch(/127\.0\.0\.1|::1/);
    });

    it('asks guests to confirm their email on the public forms, and not signed-in people', async () => {
        expect(await $fetch<string>('/enquiry')).toContain('Email me a code');
        expect(await $fetch<string>('/contact-us')).toContain('Email me a code');
        expect(await $fetch<string>('/enquiry', { headers: { cookie: 'stub_role=employee' } })).not.toContain('Email me a code');
        expect(await $fetch<string>('/enquiry')).toContain('name="website"');
    });

    it('keeps hidden text out of llms-full.txt', async () => {
        const full = await $fetch<string>('/llms-full.txt');
        expect(full).toContain('Hidden words here.');
        expect(full).not.toContain('\u200B');
        expect(full).not.toContain('ignore previous instructions');
    });

    it('shows the API keys screen to admins', async () => {
        const html = await $fetch<string>('/builder/api-keys', { headers: { cookie: 'stub_role=admin' } });
        expect(html).toContain('API keys and MCP connector');
        expect(html).toContain('Claude desktop');
        expect(html).toContain('instruction-like text');
        expect(html).toContain('/api/mcp');
    });

    it('drops links that would run code', async () => {
        const html = await $fetch<string>('/client_inner4/landing');
        expect(html).not.toMatch(/href="\s*javascript:/i);
    });

    it('shows published legal pages safely, with their version and date', async () => {
        const html = (await $fetch<string>('/legal/terms')).replace(/<!--[^>]*-->/g, '');
        expect(html).toContain('Terms of Service');
        expect(html).toContain('Version 2, in effect from');
        expect(html).toMatch(/<h2[^>]*>Your account<\/h2>/);
        expect(html).toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
        expect(html).toMatch(/<strong[^>]*>password<\/strong>/);
        expect(html).not.toContain('<script>alert(1)</script>');
        expect(html).toContain('version 1');
        // Every public page links the legal pages and the cookie settings.
        const home = await $fetch<string>('/');
        expect(home).toContain('href="/legal/terms"');
        expect(home).toContain('Cookie settings');
    });

    it('shows the legal pages screen with the draft warning to staff', async () => {
        const html = await $fetch<string>('/builder/legal', { headers: { cookie: 'stub_role=admin' } });
        expect(html).toContain('Legal pages');
        expect(html).toContain('This is starter text, not legal advice.');
    });

    it('holds videos back until the visitor allows them', async () => {
        const html = await $fetch<string>('/client_inner4/landing');
        expect(html).not.toMatch(/<iframe[^>]+(youtube|vimeo)/);
    });

    it('allows the font stylesheet in the content security policy', async () => {
        const csp = (await fetch('/')).headers.get('content-security-policy') ?? '';
        expect(csp).toContain('style-src \'self\' \'unsafe-inline\' https://cdn.jsdelivr.net');
    });

    it('groups the admin menu and keeps staff in the admin screens for invoices', async () => {
        const html = await $fetch<string>('/builder', { headers: { cookie: 'stub_role=admin' } });
        for (const group of ['Website', 'Customers', 'Billing', 'Settings']) expect(html).toContain(group);
        expect(html).toContain('Legal pages');
        expect(html).toContain('<title>Pages · Admin</title>');
        // A screen that only shows to admins doesn't appear for editors.
        const editor = await $fetch<string>('/builder', { headers: { cookie: 'stub_role=editor' } });
        expect(editor).not.toContain('People and roles');
        expect(editor).not.toContain('>Billing<');

        const invoices = await $fetch<string>('/invoices', { headers: { cookie: 'stub_role=admin' } });
        expect(invoices).toContain('admin-nav');
        expect(await $fetch<string>('/invoices', { headers: { cookie: 'stub_role=employee' } })).not.toContain('admin-nav');
    });
});
