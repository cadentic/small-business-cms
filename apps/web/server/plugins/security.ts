import { randomBytes } from 'node:crypto';
import { getRequestURL, getRequestHeader, setResponseHeader, setResponseHeaders } from 'h3';

/**
 * Security headers for everything the Nuxt server sends, and a Content-Security-Policy
 * with a fresh nonce on every rendered page: only scripts from this site, or inline scripts
 * Nuxt itself wrote (they carry the nonce), can run. A link or script someone slipped into
 * page content can't run, even if it got past the checks on saving.
 */
export default defineNitroPlugin((nitroApp) => {
    nitroApp.hooks.hook('request', (event) => {
        const https = getRequestURL(event).protocol === 'https:' || getRequestHeader(event, 'x-forwarded-proto') === 'https';

        setResponseHeaders(event, {
            'X-Content-Type-Options': 'nosniff',
            'X-Frame-Options': 'SAMEORIGIN',
            'Referrer-Policy': 'strict-origin-when-cross-origin',
            'Permissions-Policy': 'camera=(), microphone=(), geolocation=(), payment=()',
            'Cross-Origin-Opener-Policy': 'same-origin',
            ...(https ? { 'Strict-Transport-Security': 'max-age=31536000; includeSubDomains' } : {}),
        });
    });

    nitroApp.hooks.hook('render:html', (html, { event }) => {
        if (import.meta.dev) return;

        const nonce = randomBytes(16).toString('base64');
        const turnstile = Boolean(useRuntimeConfig(event).public.turnstileSiteKey);
        const https = getRequestURL(event).protocol === 'https:' || getRequestHeader(event, 'x-forwarded-proto') === 'https';
        const addNonce = (part: string) => part.replace(/<script(?![^>]*\snonce=)/gi, `<script nonce="${nonce}"`);

        for (const key of ['head', 'bodyPrepend', 'body', 'bodyAppend'] as const) {
            html[key] = html[key].map(addNonce);
        }

        const cloudflare = turnstile ? ' https://challenges.cloudflare.com' : '';
        const policy = [
            "default-src 'self'",
            `script-src 'self' 'nonce-${nonce}'${cloudflare}`,
            // Font Awesome's stylesheet and fonts come from jsDelivr (see layouts/site.vue).
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net",
            "img-src 'self' data: https:",
            "media-src 'self' https:",
            "font-src 'self' data: https://cdn.jsdelivr.net",
            `frame-src https://www.youtube.com https://www.youtube-nocookie.com https://player.vimeo.com${cloudflare}`,
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            ...(https ? ['upgrade-insecure-requests'] : []),
        ].join('; ');

        setResponseHeader(event, 'Content-Security-Policy', policy);
    });
});
