import type { H3Event } from 'h3';
import type { PageSummary, Site } from '@sbcms/content-schema';
import { fromLaravel } from './laravel';

/** Site settings with the public address taken from NUXT_PUBLIC_SITE_URL when it is set. */
export async function loadSite(event: H3Event): Promise<Site> {
    const site = await fromLaravel<Site>('/api/builder/site', event);
    const configured = String(useRuntimeConfig(event).public.siteUrl || '').replace(/\/+$/, '');

    return { ...site, url: configured || String(site.url || '').replace(/\/+$/, '') };
}

/** Published pages that search engines may list. */
export async function loadIndexablePages(event: H3Event) {
    const pages = await fromLaravel<PageSummary[]>('/api/builder/pages', event);

    return pages.filter((p) => (p.status ?? 'published') === 'published');
}
