/**
 * Calls the Laravel API. On the server it goes straight to NUXT_LARAVEL_URL and passes on the
 * visitor's cookies; in the browser it uses the site's own address, which forwards to Laravel.
 */
export function useLaravel() {
    const config = useRuntimeConfig();
    const base = import.meta.server ? String(config.laravelUrl).replace(/\/+$/, '') : '';
    const headers: Record<string, string> = { Accept: 'application/json' };

    if (import.meta.server) {
        Object.assign(headers, useRequestHeaders(['cookie']));
    }

    return $fetch.create({
        baseURL: base,
        headers,
        credentials: 'include',
        onRequest({ options }) {
            // Laravel checks this header on every change, using the XSRF-TOKEN cookie it sets.
            if (import.meta.client && options.method && options.method.toUpperCase() !== 'GET') {
                const token = document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1];
                if (token) {
                    const h = new Headers(options.headers as HeadersInit);
                    h.set('X-XSRF-TOKEN', decodeURIComponent(token));
                    options.headers = h;
                }
            }
        },
    });
}

/** A file path from the content JSON ("../assets/x.jpg", "url(../banners/y.png)") as a site address. */
export function assetUrl(value: unknown): string {
    if (typeof value !== 'string') return '';

    const inner = value.trim().replace(/^url\((['"]?)(.*)\1\)$/, '$2');

    if (/^(https?:)?\/\//i.test(inner) || inner.startsWith('/') || inner.startsWith('data:image/')) return inner;

    return '/' + inner.replace(/^(\.\.?\/)+/, '');
}
