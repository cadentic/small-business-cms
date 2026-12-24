<script setup lang="ts">
import ButtonRow from './ButtonRow.vue';
/** A full-width banner with a looping background video and a message over it. */
const p = defineProps<{ props: Record<string, any> }>();

const src = computed(() => (typeof p.props.src === 'string' && /\.(mp4|webm|ogg)$/i.test(p.props.src) ? assetUrl(p.props.src) : ''));
const kicker = computed(() => sText(p.props.title?.p));
const title = computed(() => sText(p.props.title?.h3) || sText(p.props.title));
const line = computed(() => sText(p.props.text?.h3 ? Object.values(p.props.text.h3).join(' ') : ''));
const text = computed(() => sText(p.props.text?.p));
const actions = computed(() => buttons(p.props.btn, p.props.button));
</script>

<template>
    <div class="cms-videobanner">
        <video v-if="src" class="cms-videobanner__video" autoplay muted loop playsinline preload="metadata"><source :src="src" /></video>
        <div class="cms-videobanner__overlay" />
        <v-container class="cms-videobanner__content">
            <p v-if="kicker" class="text-overline">{{ kicker }}</p>
            <h1 v-if="title" class="cms-hero__title text-white">{{ title }}</h1>
            <p v-if="line" class="text-h5 mb-2">{{ line }}</p>
            <p v-if="text" class="cms-paragraph" style="max-width: 640px">{{ text }}</p>
            <ButtonRow :buttons="actions" light />
        </v-container>
    </div>
</template>
