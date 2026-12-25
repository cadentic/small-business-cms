/**
 * The visitor's cookie choices, kept for six months in the sbcms_consent cookie and
 * recorded on the server (see App\Support\Consent). Cookies the site needs are always on;
 * "media" (YouTube and Vimeo videos) and "security" (Cloudflare Turnstile) wait for a yes.
 */
export type ConsentChoices = { media: boolean; security: boolean };
type Stored = ConsentChoices & { v: 1; id?: string; at: string };

export function useConsent() {
    const cookie = useCookie<Stored | null>('sbcms_consent', {
        maxAge: 60 * 60 * 24 * 182,
        sameSite: 'lax',
        secure: import.meta.client ? window.location.protocol === 'https:' : false,
        default: () => null,
    });
    const open = useState('consent:open', () => false);

    const decided = computed(() => cookie.value?.v === 1);
    const allows = (category: keyof ConsentChoices) => Boolean(cookie.value?.[category]);

    async function save(choices: ConsentChoices) {
        let id = cookie.value?.id;
        try {
            await ensureCsrfCookie();
            const res = await useLaravel()<{ id: string }>('/api/consent', { method: 'POST', body: { id, choices } });
            id = res.id;
        } catch {
            // The choice still counts in this browser if the record can't be saved.
        }
        cookie.value = { v: 1, id, at: new Date().toISOString(), ...choices };
        open.value = false;
    }

    return { choices: cookie, decided, allows, save, open };
}
