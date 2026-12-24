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

/** What a ticket message may carry; the server checks the same list. */
export const TICKET_FILE_ACCEPT = '.jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.csv,.log,.doc,.docx,.xls,.xlsx,.zip';
export const TICKET_FILE_RULES = [
    (files: File[] | null) => !files || files.length <= 5 || 'Attach at most 5 files.',
    (files: File[] | null) => !files || files.every((f) => f.size <= 10 * 1024 * 1024) || 'Each file can be up to 10 MB.',
];

/** A form body with files, for Laravel: fields as text and each file under files[]. */
export function withFiles(fields: Record<string, unknown>, files: File[] | null | undefined): FormData | Record<string, unknown> {
    if (!files?.length) return fields;
    const body = new FormData();
    for (const [key, value] of Object.entries(fields)) {
        if (value !== undefined && value !== null) body.append(key, String(value));
    }
    for (const file of files) body.append('files[]', file);

    return body;
}
