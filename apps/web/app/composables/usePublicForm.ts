import { solveChallenge } from 'altcha-lib';
import { deriveKey } from 'altcha-lib/algorithms/pbkdf2';

/**
 * What a public form sends besides its own fields, for the spam checks on the Laravel side:
 * the form token (asked for when the form is shown), the hidden "website" field that people
 * leave empty, and the answer to the "not a robot" check.
 *
 * The check is ALTCHA by default: the browser solves a small puzzle from the server, with
 * no cookies and nothing for the visitor to do. When the site uses Cloudflare Turnstile and
 * the visitor allowed it in the cookie banner, the Turnstile answer is sent instead.
 * Each answer is accepted once, so every send solves a new puzzle.
 */
export function usePublicForm() {
    const api = useLaravel();
    const guard = reactive<{ form_token: string; website: string; 'cf-turnstile-response': string }>({ form_token: '', website: '', 'cf-turnstile-response': '' });
    const provider = ref<'altcha' | 'turnstile' | 'none'>('altcha');
    const { allows } = useConsent();
    const turnstileId = useState<string | null>('turnstile:id', () => null);
    // Turnstile only for visitors who allowed it; everyone else gets ALTCHA.
    const turnstile = computed(() => provider.value === 'turnstile' && allows('security') && Boolean(useRuntimeConfig().public.turnstileSiteKey));

    async function start() {
        try {
            const res = await api<{ token: string; captcha?: { provider: 'altcha' | 'turnstile' | 'none' } }>('/api/forms/start');
            guard.form_token = res.token;
            provider.value = res.captcha?.provider ?? 'altcha';
        } catch {
            // The form still works for signed-in people; others see the server's message.
        }
    }

    onMounted(start);

    async function altcha(): Promise<string | null> {
        const res = await api<{ provider: string; altcha: any }>('/api/forms/captcha');
        if (!res.altcha) return null;
        const solution = await solveChallenge({ challenge: res.altcha, deriveKey, timeout: 60000 } as any);
        if (!solution) throw { data: { message: 'The check that you are not a robot took too long. Please try again.' } };

        return btoa(JSON.stringify({ challenge: res.altcha, solution }));
    }

    /** The form's fields with the spam-check fields and a fresh robot-check answer added. */
    async function body<T extends Record<string, unknown>>(fields: T): Promise<T & Record<string, unknown>> {
        const out: Record<string, unknown> = { ...fields, form_token: guard.form_token, website: guard.website };

        if (turnstile.value && guard['cf-turnstile-response']) {
            out['cf-turnstile-response'] = guard['cf-turnstile-response'];
            guard['cf-turnstile-response'] = '';
            (window as any).turnstile?.reset(turnstileId.value ?? undefined);
        } else if (provider.value !== 'none') {
            const answer = await altcha();
            if (answer) out.altcha = answer;
        }

        return out as T & Record<string, unknown>;
    }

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
