import { getMethod, getRequestURL, proxyRequest } from 'h3';
import { laravelUrl } from '../utils/laravel';

/**
 * Paths this Nuxt app answers itself. Everything else (the JSON API, uploaded files,
 * the content JSON, uploads and the form posts) is passed to the Laravel app,
 * so the site runs on one address.
 */
const NUXT_PATHS = [
    /^\/$/,
    /^\/(client_main|client_inner|client_inner2|client_inner3|client_inner4|client_innerblank|client_innerblank2)\/[A-Za-z0-9_-]+\/?$/,
    /^\/builder(\/|$)/,
    /^\/admin(\/|$)/,
    /^\/(account|employee)\/?$/,
    /^\/(_nuxt|__nuxt)/,
    /^\/(sitemap\.xml|robots\.txt|llms\.txt|llms-full\.txt)$/,
];

/** Screens that Nuxt shows, while the forms on them still post to Laravel at the same address. */
const NUXT_SCREENS = [
    /^\/(login|enquiry|contact|contact-us|searchfaq|download|forgot-password|whatsapp|createinvoice|allinvoices|employeeregistration|businessregistration|employeeproject|businessproject)\/?$/,
    /^\/contact\/[0-9]{1,12}\/?$/,
    /^\/invoices(\/(new|[a-z0-9-]{1,40}))?\/?$/,
];

export default defineEventHandler((event) => {
    const url = getRequestURL(event);

    if (NUXT_PATHS.some((re) => re.test(url.pathname))) {
        return;
    }

    const method = getMethod(event);
    if ((method === 'GET' || method === 'HEAD') && NUXT_SCREENS.some((re) => re.test(url.pathname))) {
        return;
    }

    return proxyRequest(event, laravelUrl(event) + url.pathname + url.search, {
        headers: {
            'X-Forwarded-Host': url.host,
            'X-Forwarded-Proto': url.protocol.replace(':', ''),
        },
        // Don't pass on Laravel's own address or its PHP version to browsers.
        onResponse(proxied: typeof event) {
            proxied.node.res.removeHeader('host');
            proxied.node.res.removeHeader('x-powered-by');
        },
    });
});
