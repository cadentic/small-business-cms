import { pagePath } from '@sbcms/content-schema';
import type { Page, ResolvedSection, Site } from '@sbcms/content-schema';

/**
 * Title, description, canonical, Open Graph, Twitter and JSON-LD for a builder page,
 * from its SEO fields with the site-wide defaults filling the gaps. Rendered on the server.
 */
export function usePageSeo(page: Page<ResolvedSection>, site: Site) {
    const config = useRuntimeConfig();
    const origin = String(config.public.siteUrl || site.url || '').replace(/\/+$/, '');
    const path = pagePath(page.template, page.name) ?? '/';
    const absolute = (value?: string | null) => (value ? (/^https?:\/\//i.test(value) ? value : origin + assetUrl(value)) : undefined);

    const title = page.seo?.title || (path === '/' ? site.name : `${page.title} | ${site.name}`);
    const description = page.seo?.description || site.description || undefined;
    const canonical = absolute(page.seo?.canonical) ?? origin + path;
    const image = absolute(page.seo?.image) ?? absolute(site.image);

    useSeoMeta({
        title,
        description,
        robots: page.seo?.noindex ? 'noindex, nofollow' : 'index, follow',
        ogType: 'website',
        ogSiteName: site.name,
        ogTitle: title,
        ogDescription: description,
        ogUrl: canonical,
        ogImage: image,
        ogLocale: site.locale,
        twitterCard: image ? 'summary_large_image' : 'summary',
        twitterTitle: title,
        twitterDescription: description,
        twitterImage: image,
        twitterSite: site.twitter || undefined,
    });

    const organization = {
        '@type': 'Organization',
        '@id': `${origin}/#organization`,
        name: site.organization?.name || site.name,
        url: origin + '/',
        ...(site.organization?.logo ? { logo: absolute(site.organization.logo) } : {}),
        ...(site.organization?.same_as?.length ? { sameAs: site.organization.same_as } : {}),
    };

    const graph: Record<string, unknown>[] = [
        organization,
        { '@type': 'WebSite', '@id': `${origin}/#website`, url: origin + '/', name: site.name, publisher: { '@id': organization['@id'] } },
        {
            '@type': 'WebPage',
            '@id': `${canonical}#webpage`,
            url: canonical,
            name: title,
            ...(description ? { description } : {}),
            isPartOf: { '@id': `${origin}/#website` },
            ...(image ? { primaryImageOfPage: { '@type': 'ImageObject', url: image } } : {}),
            ...(page.updated_at ? { dateModified: page.updated_at } : {}),
        },
        {
            '@type': 'BreadcrumbList',
            itemListElement: [
                { '@type': 'ListItem', position: 1, name: site.name, item: origin + '/' },
                ...(path === '/' ? [] : [{ '@type': 'ListItem', position: 2, name: page.title, item: canonical }]),
            ],
        },
    ];

    // FAQ entries from the page's SEO fields and from any FAQ sections on the page (answer engines read these).
    const faq = [
        ...(page.seo?.faq ?? []),
        ...page.sections
            .filter((s) => /(^|\.)faq$/i.test(s.type ?? ''))
            .flatMap((s) => (Array.isArray((s.props as any)?.items) ? (s.props as any).items : []))
            .filter((q: any) => q?.question && q?.answer),
    ];

    if (faq.length) {
        graph.push({
            '@type': 'FAQPage',
            mainEntity: faq.map((q: any) => ({
                '@type': 'Question',
                name: q.question,
                acceptedAnswer: { '@type': 'Answer', text: q.answer },
            })),
        });
    }

    useHead({
        link: [{ rel: 'canonical', href: canonical }],
        script: [
            {
                type: 'application/ld+json',
                // JSON.stringify output with "<" escaped cannot close the script tag.
                innerHTML: JSON.stringify({ '@context': 'https://schema.org', '@graph': graph }).replace(/</g, '\\u003c'),
            },
        ],
    });
}
