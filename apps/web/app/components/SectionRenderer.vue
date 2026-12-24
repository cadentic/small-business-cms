<script setup lang="ts">
import type { Component } from 'vue';
import type { Menu, ResolvedSection } from '@sbcms/content-schema';
import MainHeader from './sections/MainHeader.vue';
import MainBanner from './sections/MainBanner.vue';
import LogoStrip from './sections/LogoStrip.vue';
import VideoIntro from './sections/VideoIntro.vue';
import SocialLinks from './sections/SocialLinks.vue';
import Copyright from './sections/Copyright.vue';
import SiteFooter from './sections/SiteFooter.vue';
import FaqSection from './sections/FaqSection.vue';
import GenericSection from './sections/GenericSection.vue';

const props = defineProps<{ template: string; section: ResolvedSection; menu?: Menu | null }>();

/**
 * Section components by "template:type" or plain "type". Any other section is drawn by
 * GenericSection, which lays out the titles, text, images and links it finds in the JSON.
 */
const registry: Record<string, Component> = {
    'main:header': MainHeader,
    'main:banner': MainBanner,
    'main:crt': LogoStrip,
    'main:video': VideoIntro,
    'main:social_link': SocialLinks,
    'main:footer': Copyright,
    footer: SiteFooter,
    faq: FaqSection,
};

const component = computed(() => {
    const type = props.section.type ?? '';

    if (props.section.ref && type === 'footer') {
        return (props.section.props as any)?.text !== undefined ? Copyright : SiteFooter;
    }

    return registry[`${props.template}:${type}`] ?? registry[type] ?? GenericSection;
});
</script>

<template>
    <section
        class="cms-section"
        :data-section="section.key || section.type"
        :data-uid="section.uid"
        :data-shared="section.ref || undefined"
    >
        <component :is="component" :props="(section.props as any) ?? {}" :type="section.type" :menu="menu" />
    </section>
</template>
