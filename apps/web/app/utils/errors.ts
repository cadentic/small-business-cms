/** The message Laravel sent with an error (validation errors joined), or the fallback. */
export function errorText(e: any, fallback = 'Something went wrong. Please try again.'): string {
    if (e?.status === 429) return 'Too many tries. Please wait a minute.';
    let data = e?.data;
    if (typeof data === 'string') {
        try { data = JSON.parse(data); } catch { data = null; }
    }
    const errors = data?.errors ? Object.values(data.errors).flat().join(' ') : '';
    return errors || data?.message || fallback;
}
