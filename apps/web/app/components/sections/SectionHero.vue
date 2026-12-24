<script setup lang="ts">
import ButtonRow from './ButtonRow.vue';
/** A page's lead: title, strap line, a few paragraphs, buttons, and an image or video. */
const p = defineProps<{ props: Record<string, any> }>();

const title = computed(() => sText(p.props.title) || sText(p.props.h3_1));
const strap = computed(() => sText(p.props.sub_title) || sText(p.props.title_sub));
const text = computed(() => paragraphs(p.props.description, p.props.description1, p.props.description2, p.props.description3, p.props.descriptions));
const image = computed(() => (typeof p.props.image === 'string' ? assetUrl(p.props.image) : ''));
const video = computed(() => {
    const src = p.props.video?.src;
    return typeof src === 'string' && /\.(mp4|webm|ogg)$/i.test(src) ? assetUrl(src) : '';
});
const actions = computed(() => buttons(p.props.button, p.props.button1, p.props.button2, p.props.buttons));
const icons = computed(() => (Array.isArray(p.props.icons) ? p.props.icons.filter((i: any) => typeof i?.class === 'string') : []));
</script>

<template>
    <div :id="anchor(props)" class="cms-hero" :style="{ background: background(props) }">
        <v-container class="py-12 py-md-16">
            <v-row align="center">
                <v-col cols="12" :md="image || video ? 6 : 10">
                    <h1 v-if="title" class="cms-hero__title">{{ title }}</h1>
                    <p v-if="strap" class="cms-hero__strap">{{ strap }}</p>
                    <p v-for="(t, i) in text" :key="i" class="cms-hero__text">{{ t }}</p>
                    <div v-if="icons.length" class="cms-icons mb-4">
                        <a v-for="(icon, i) in icons" :key="i" :href="safeHref(icon.link)" :aria-label="icon.class"><i :class="icon.class" aria-hidden="true" /></a>
                    </div>
                    <ButtonRow :buttons="actions" />
                </v-col>
                <v-col v-if="video" cols="12" md="6">
                    <video class="cms-media" controls preload="metadata" :poster="image || undefined"><source :src="video" /></video>
                </v-col>
                <v-col v-else-if="image" cols="12" md="6">
                    <img class="cms-media" :src="image" :alt="title" loading="eager" />
                </v-col>
            </v-row>
        </v-container>
    </div>
</template>
