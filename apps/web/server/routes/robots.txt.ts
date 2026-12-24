import { loadSite } from '../utils/site';

export default defineEventHandler(async (event) => {
    const site = await loadSite(event);

    setHeader(event, 'Content-Type', 'text/plain; charset=utf-8');

    return [
        'User-agent: *',
        'Allow: /',
        'Disallow: /admin',
        'Disallow: /builder',
        'Disallow: /account',
        'Disallow: /api/',
        '',
        `Sitemap: ${site.url}/sitemap.xml`,
        '',
    ].join('\n');
});
