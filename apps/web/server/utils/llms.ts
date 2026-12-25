import type { H3Event } from 'h3';
import { pagePath, sectionText, visibleText } from '@sbcms/content-schema';
import type { Page, ResolvedSection } from '@sbcms/content-schema';
import { fromLaravel } from './laravel';
import { loadIndexablePages, loadSite } from './site';

/** Builds llms.txt (an index of pages) or llms-full.txt (each page's text) from the published pages. */
export async function buildLlms(event: H3Event, full: boolean): Promise<string> {
    const site = await loadSite(event);
    const pages: { url: string; page: Page<ResolvedSection> }[] = [];

    for (const summary of await loadIndexablePages(event)) {
        const path = pagePath(summary.template, summary.name);
        if (!path) continue;

        const page = await fromLaravel<Page<ResolvedSection>>(`/api/builder/pages/${summary.template}/${summary.name}`, event);
        if (!page.seo?.noindex) pages.push({ url: site.url + path, page });
    }

    const lines = [`# ${site.name}`, ''];
    const summary = site.llms?.summary || site.description;
    if (summary) lines.push(`> ${summary.replace(/\n+/g, ' ')}`, '');

    if (!full) {
        lines.push('## Pages', '');
        for (const { url, page } of pages) {
            const description = page.seo?.description ? `: ${page.seo.description}` : '';
            lines.push(`- [${page.seo?.title || page.title}](${url})${description}`);
        }
        lines.push('', '## Optional', '', `- [Full text of every page](${site.url}/llms-full.txt)`, '');

        return visibleText(lines.join('\n'));
    }

    for (const { url, page } of pages) {
        lines.push(`## ${page.seo?.title || page.title}`, '', `Source: ${url}`, '');
        if (page.seo?.description) lines.push(page.seo.description, '');

        const text = [...new Set(page.sections.flatMap((s) => sectionText(s.props)))];
        if (text.length) lines.push(text.join('\n\n'), '');

        for (const faq of page.seo?.faq ?? []) {
            lines.push(`Q: ${faq.question}`, `A: ${faq.answer}`, '');
        }
    }

    // Models read this file: nothing hidden from people (invisible characters, HTML comments) goes in it.
    return visibleText(lines.join('\n'));
}
