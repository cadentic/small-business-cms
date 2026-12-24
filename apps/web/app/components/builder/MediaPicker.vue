<script setup lang="ts">
/** A button next to an image or video field: upload a file, or pick one uploaded before. */
const emit = defineEmits<{ pick: [url: string] }>();
const media = useMedia();
const open = ref(false);
const files = ref<MediaFile[]>([]);
const busy = ref(false);
const error = ref('');

async function load() {
    open.value = true;
    files.value = await media.list().catch(() => []);
}

async function upload(list: File | File[] | null) {
    const file = Array.isArray(list) ? list[0] : list;
    if (!file) return;
    busy.value = true;
    error.value = '';
    try {
        const saved = await media.upload(file);
        emit('pick', saved.url);
        open.value = false;
    } catch (e: any) {
        error.value = e?.data?.message || 'The file could not be uploaded. Use an image or video.';
    } finally {
        busy.value = false;
    }
}

function pick(url: string) {
    emit('pick', url);
    open.value = false;
}

const isVideo = (url: string) => /\.(mp4|webm|ogg|mov)$/i.test(url);
</script>

<template>
    <v-btn icon="mdi-image-plus" size="small" variant="text" title="Upload or choose a file" @click="load" />
    <v-dialog v-model="open" max-width="760">
        <v-card title="Choose a file">
            <v-card-text>
                <v-file-input label="Upload an image or video" accept="image/png,image/jpeg,image/gif,image/webp,video/*" :loading="busy" @update:model-value="upload" />
                <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
                <v-row dense>
                    <v-col v-for="f in files" :key="f.url" cols="6" sm="4" md="3">
                        <v-card variant="outlined" @click="pick(f.url)">
                            <video v-if="isVideo(f.url)" :src="f.url" style="width: 100%; height: 100px; object-fit: cover" muted />
                            <v-img v-else :src="f.url" height="100" cover />
                            <v-card-subtitle class="py-1 text-truncate">{{ f.name }}</v-card-subtitle>
                        </v-card>
                    </v-col>
                </v-row>
                <p v-if="!files.length" class="text-medium-emphasis">Nothing uploaded yet.</p>
            </v-card-text>
            <v-card-actions><v-spacer /><v-btn @click="open = false">Close</v-btn></v-card-actions>
        </v-card>
    </v-dialog>
</template>
