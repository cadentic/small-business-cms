/** The signed-in user's role from Laravel's session, or null. */
export async function useSignedIn() {
    const api = useLaravel();
    const { data } = await useAsyncData('me', () => api<{ role: string | null; name: string | null }>('/api/builder/me').catch(() => ({ role: null, name: null })));

    return computed(() => data.value?.role ?? null);
}
