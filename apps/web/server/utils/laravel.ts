import type { H3Event } from 'h3';

/** Base address of the Laravel app, without a trailing slash. */
export function laravelUrl(event?: H3Event): string {
    return String(useRuntimeConfig(event).laravelUrl).replace(/\/+$/, '');
}

/** GET JSON from the Laravel API (server side). */
export function fromLaravel<T>(path: string, event?: H3Event): Promise<T> {
    return $fetch<T>(laravelUrl(event) + path, { headers: { Accept: 'application/json' } });
}
