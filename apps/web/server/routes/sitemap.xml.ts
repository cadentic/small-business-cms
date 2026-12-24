import { pagePath } from '@sbcms/content-schema';
import type { Page } from '@sbcms/content-schema';
import { fromLaravel } from '../utils/laravel';
import { loadIndexablePages, loadSite } from '../utils/site';

const escape = (s: string) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

export default defineEventHandler(async (event) => {
    const site = await loadSite(event);
    const pages = await loadIndexablePages(event);
    const urls: string[] = [];

    for (const summary of pages) {
        const path = pagePath(summary.template, summary.name);
        if (!path) continue;

        const page = await fromLaravel<Page>(`/api/builder/pages/${summary.template}/${summary.name}?format=raw`, event);
        if (page.seo?.noindex) continue;

        const loc = page.seo?.canonical?.startsWith('http') ? page.seo.canonical : site.url + (page.seo?.canonical || path);
        const lastmod = summary.updated_at ? `<lastmod>${escape(summary.updated_at.slice(0, 10))}</lastmod>` : '';
        urls.push(`  <url><loc>${escape(loc)}</loc>${lastmod}</url>`);
    }

    setHeader(event, 'Content-Type', 'application/xml; charset=utf-8');

    return `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${urls.join('\n')}\n</urlset>\n`;
});
