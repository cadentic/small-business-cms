import type { Menu, Page, PageSummary, PageVersion, SharedSection, Site, Template } from '@sbcms/content-schema';

/** Calls to the Laravel page and menu builder API, with error messages ready to show. */
export function useBuilder() {
    const api = useLaravel();
    const message = useState<{ text: string; color: string } | null>('builder:message', () => null);

    async function call<T>(promise: Promise<T>, done?: string): Promise<T | null> {
        try {
            const result = await promise;
            if (done) message.value = { text: done, color: 'success' };
            return result;
        } catch (e: any) {
            const errors = e?.data?.errors ? Object.values(e.data.errors).flat().join(' ') : null;
            message.value = { text: errors || e?.data?.message || 'Something went wrong.', color: 'error' };
            return null;
        }
    }

    const page = (t: string, n: string) => `/api/builder/pages/${t}/${n}`;

    return {
        message,
        pages: () => api<PageSummary[]>('/api/builder/pages'),
        templates: () => api<{ id: string; name: string; sections: number }[]>('/api/builder/templates'),
        template: (id: string) => api<Template>(`/api/builder/templates/${id}`),
        saveTemplate: (id: string, body: Partial<Template>) => call(api<Template>(`/api/builder/templates/${id}`, { method: 'PUT', body }), 'Template saved.'),
        page: (t: string, n: string) => api<Page>(`${page(t, n)}?format=raw`),
        createPage: (t: string, name: string, title: string) => call(api<Page>(`/api/builder/pages/${t}`, { method: 'POST', body: { name, title } }), 'Page created.'),
        // Each page edit sends the revision it was made on, so a change saved by someone else in between is not overwritten.
        savePage: (t: string, n: string, body: Partial<Page>, revision?: number) => call(api<Page>(page(t, n), { method: 'PUT', body: { ...body, revision } }), 'Saved. Publish to show it on the site.'),
        reorder: (t: string, n: string, order: string[], revision?: number) => call(api<Page>(`${page(t, n)}/order`, { method: 'PUT', body: { order, revision } }), 'Order saved.'),
        addSection: (t: string, n: string, body: Record<string, unknown>, revision?: number) => call(api(`${page(t, n)}/sections`, { method: 'POST', body: { ...body, revision } }), 'Section added.'),
        updateSection: (t: string, n: string, uid: string, props: unknown, revision?: number) => call(api(`${page(t, n)}/sections/${uid}`, { method: 'PUT', body: { props, revision } }), 'Section saved.'),
        detachSection: (t: string, n: string, uid: string, revision?: number) => call(api(`${page(t, n)}/sections/${uid}/detach`, { method: 'POST', body: { revision } }), 'This page now has its own copy.'),
        shareSection: (t: string, n: string, uid: string, name: string, revision?: number) => call(api(`${page(t, n)}/sections/${uid}/share`, { method: 'POST', body: { name, revision } }), 'Saved to shared sections.'),
        removeSection: (t: string, n: string, uid: string, revision?: number) => call(api(`${page(t, n)}/sections/${uid}`, { method: 'DELETE', body: { revision } }), 'Section removed.'),
        publish: (t: string, n: string) => call(api<Page>(`${page(t, n)}/publish`, { method: 'POST' }), 'Published. Visitors see it now.'),
        unpublish: (t: string, n: string) => call(api(`${page(t, n)}/unpublish`, { method: 'POST' }), 'Taken off the site.'),
        discard: (t: string, n: string, revision?: number) => call(api<Page>(`${page(t, n)}/discard`, { method: 'POST', body: { revision } }), 'Changes thrown away. The page is back to what visitors see.'),
        history: (t: string, n: string) => api<PageVersion[]>(`${page(t, n)}/history`),
        restore: (t: string, n: string, id: string, revision?: number) => call(api<Page>(`${page(t, n)}/restore/${id}`, { method: 'POST', body: { revision } }), 'Older version put back. Publish to show it on the site.'),
        preview: (t: string, n: string) => `${page(t, n)}?preview=1`,
        library: () => api<SharedSection[]>('/api/builder/sections'),
        usage: (id: string) => api<{ template: string; name: string }[]>(`/api/builder/sections/${id}/usage`),
        createShared: (body: Partial<SharedSection>) => call(api<SharedSection>('/api/builder/sections', { method: 'POST', body }), 'Shared section created.'),
        saveShared: (id: string, body: Partial<SharedSection>) => call(api<SharedSection & { pages?: (PageSummary & { status: string })[] }>(`/api/builder/sections/${id}`, { method: 'PUT', body }), 'Saved. Publish the pages that use it to show it on the site.'),
        publishUsing: (id: string) => call(api<{ template: string; name: string }[]>(`/api/builder/sections/${id}/publish`, { method: 'POST' }), 'Pages using it are published.'),
        deleteShared: (id: string) => call(api(`/api/builder/sections/${id}`, { method: 'DELETE' }), 'Shared section deleted.'),
        menus: () => api<{ id: string; name: string; items: number }[]>('/api/builder/menus'),
        menu: (id: string) => api<Menu>(`/api/builder/menus/${id}?format=raw`),
        saveMenu: (id: string, body: Menu) => call(api<Menu>(`/api/builder/menus/${id}`, { method: 'PUT', body }), 'Menu saved.'),
        site: () => api<Site>('/api/builder/site'),
        saveSite: (body: Site) => call(api<Site>('/api/builder/site', { method: 'PUT', body }), 'Site settings saved.'),
    };
}
