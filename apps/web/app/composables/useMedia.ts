export type MediaFile = { name: string; url: string; size: number };

/** The page builder's uploaded images and videos (public/uploads in Laravel). */
export function useMedia() {
    const api = useLaravel();

    return {
        list: () => api<MediaFile[]>('/api/builder/media'),
        async upload(file: File): Promise<MediaFile> {
            await ensureCsrfCookie();
            const body = new FormData();
            body.append('file', file);
            return api<MediaFile>('/api/builder/media', { method: 'POST', body });
        },
    };
}
