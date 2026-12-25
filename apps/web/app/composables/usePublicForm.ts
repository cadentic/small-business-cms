/**
 * What a public form sends besides its own fields, for the spam checks on the Laravel side:
 * the form token (asked for when the form is shown), the hidden "website" field that people
 * leave empty, and the Turnstile answer when Turnstile is set up.
 */
export function usePublicForm() {
    const api = useLaravel();
    const guard = reactive<{ form_token: string; website: string; 'cf-turnstile-response': string }>({ form_token: '', website: '', 'cf-turnstile-response': '' });
    const turnstile = ref(false);

    async function start() {
        try {
            const res = await api<{ token: string; turnstile: boolean }>('/api/forms/start');
            guard.form_token = res.token;
            turnstile.value = res.turnstile;
        } catch {
            // The form still works for signed-in people; others see the server's message.
        }
    }

    onMounted(start);

    /** The form's fields with the spam-check fields added. */
    const body = <T extends Record<string, unknown>>(fields: T) => ({ ...fields, ...guard });

    return { guard, turnstile, start, body };
}

/** True when the server refused a form because the email address isn't confirmed yet. */
export function needsEmailCode(e: any): boolean {
    let data = e?.data;
    if (typeof data === 'string') {
        try { data = JSON.parse(data); } catch { data = null; }
    }
    return e?.status === 422 && Boolean(data?.needs_email_code);
}
