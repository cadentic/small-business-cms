<script setup lang="ts">
const p = defineProps<{
    props: { bg_color?: string; detail?: { title?: string; content?: string; opendlg_btn?: string }; player?: { src?: string; type?: string } };
}>();
const open = ref(false);
</script>

<template>
    <div class="videointro py-12" :style="{ background: p.props.bg_color || undefined }">
        <v-container>
            <v-row align="center">
                <v-col cols="12" md="6">
                    <h2 class="text-h4 mb-4">{{ p.props.detail?.title }}</h2>
                    <p class="mb-4">{{ p.props.detail?.content }}</p>
                    <v-btn v-if="p.props.player?.src" color="primary" variant="flat" @click="open = true">
                        {{ p.props.detail?.opendlg_btn || 'Play video' }}
                    </v-btn>
                </v-col>
                <v-col v-if="p.props.player?.src" cols="12" md="6">
                    <video controls preload="metadata" style="width: 100%">
                        <source :src="assetUrl(p.props.player.src)" :type="p.props.player.type || 'video/mp4'" />
                    </video>
                </v-col>
            </v-row>
        </v-container>
        <v-dialog v-model="open" max-width="900">
            <video v-if="open" controls autoplay style="width: 100%">
                <source :src="assetUrl(p.props.player?.src)" :type="p.props.player?.type || 'video/mp4'" />
            </video>
        </v-dialog>
    </div>
</template>
