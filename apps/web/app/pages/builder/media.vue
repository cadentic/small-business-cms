<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'media.upload' });

const media = useMedia();
const { message } = useBuilder();
const { data, refresh } = await useAsyncData('builder:media', () => media.list().catch(() => []));
const busy = ref(false);

async function upload(list: File | File[] | null) {
    const files = Array.isArray(list) ? list : list ? [list] : [];
    busy.value = true;
    try {
        for (const file of files) await media.upload(file);
        message.value = { text: 'Uploaded.', color: 'success' };
    } catch (e: any) {
        message.value = { text: e?.data?.message || 'Only images and videos can be uploaded.', color: 'error' };
    } finally {
        busy.value = false;
        await refresh();
    }
}

async function copy(url: string) {
    await navigator.clipboard?.writeText(url);
    message.value = { text: `Copied ${url}`, color: 'success' };
}

const isVideo = (url: string) => /\.(mp4|webm|ogg|mov)$/i.test(url);
</script>

<template>
    <div>
        <h1 class="text-h4 mb-2">Images and videos</h1>
        <p class="text-medium-emphasis mb-6">Files uploaded here can be used in any section. In a section, the picture button next to a field picks one.</p>
        <v-file-input label="Upload images or videos" multiple accept="image/png,image/jpeg,image/gif,image/webp,video/*" :loading="busy" class="mb-4" @update:model-value="upload" />
        <v-row>
            <v-col v-for="f in data ?? []" :key="f.url" cols="6" sm="4" md="3" lg="2">
                <v-card variant="outlined">
                    <video v-if="isVideo(f.url)" :src="f.url" controls style="width: 100%; height: 140px; object-fit: cover" />
                    <v-img v-else :src="f.url" height="140" cover />
                    <v-card-subtitle class="py-1 text-truncate">{{ f.name }}</v-card-subtitle>
                    <v-card-actions><v-btn size="small" prepend-icon="mdi-content-copy" @click="copy(f.url)">Copy address</v-btn></v-card-actions>
                </v-card>
            </v-col>
        </v-row>
        <AdminEmpty v-if="!(data ?? []).length" icon="mdi-image-multiple-outline" text="No images or videos yet. Upload some above." />
    </div>
</template>
