export type Me = {
    role: string | null;
    name: string | null;
    email: string | null;
    kind: 'staff' | 'employee' | 'business' | null;
    roles: string[];
    permissions: string[];
    staff: boolean;
};

const nobody: Me = { role: null, name: null, email: null, kind: null, roles: [], permissions: [], staff: false };

/** The signed-in account, its roles and permissions, read once per page load from Laravel. */
export async function useMe() {
    const api = useLaravel();
    const { data, refresh } = await useAsyncData('me', () => api<Me>('/api/builder/me').catch(() => nobody), { default: () => nobody });

    const can = (permission: string | string[]) => {
        const list = Array.isArray(permission) ? permission : [permission];
        return list.some((p) => data.value?.permissions?.includes(p));
    };

    return { me: data, can, refresh };
}

/** The signed-in user's kind of account ("admin" for staff), or null. */
export async function useSignedIn() {
    const { me } = await useMe();

    return computed(() => me.value?.role ?? null);
}

/** Signs out (a POST, so another site can't sign people out with a link) and opens the home page. */
export async function signOut() {
    await ensureCsrfCookie();
    await useLaravel()('/logout', { method: 'POST' }).catch(() => null);
    window.location.href = '/';
}
