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
import SectionHero from './sections/SectionHero.vue';
import SectionNav from './sections/SectionNav.vue';
import SectionSideRail from './sections/SectionSideRail.vue';
import SectionText from './sections/SectionText.vue';
import SectionCards from './sections/SectionCards.vue';
import SectionCallout from './sections/SectionCallout.vue';
import SectionVideoBanner from './sections/SectionVideoBanner.vue';
import SectionTabs from './sections/SectionTabs.vue';
import SectionCarousel from './sections/SectionCarousel.vue';
import SectionContact from './sections/SectionContact.vue';

const props = defineProps<{ template: string; section: ResolvedSection; menu?: Menu | null }>();

/**
 * Section components by "template:type" or plain "type". New sections can use the plain types
 * (hero, text, cards, callout, carousel, tabs). Anything else is drawn by GenericSection,
 * which lays out the titles, text, images and links it finds in the JSON.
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

    // Any page type
    sidebar: SectionSideRail,
    appbar: SectionNav,
    video_banner: SectionVideoBanner,
    contactarea: SectionContact,
    hero: SectionHero,
    text: SectionText,
    cards: SectionCards,
    callout: SectionCallout,
    carousel: SectionCarousel,
    tabs: SectionTabs,

    // Inner page (and the third inner page type, which shares its layout)
    ...Object.fromEntries(['inner', 'inner3'].flatMap((t) => [
        [`${t}:section1`, SectionHero],
        [`${t}:section2`, SectionNav],
        [`${t}:section3`, SectionText],
        [`${t}:section4`, SectionText],
        [`${t}:section5`, SectionText],
        [`${t}:section6`, SectionCards],
        [`${t}:section7`, SectionCallout],
        [`${t}:section8`, SectionCards],
        [`${t}:section9`, SectionCards],
    ])),

    'inner2:section1': SectionHero,
    'inner2:section2': SectionNav,
    'inner2:section3': SectionCards,
    'inner2:section4': SectionCallout,
    'inner2:section5': SectionCards,
    'inner2:section6': SectionCards,
    'inner2:section7': SectionCards,
    'inner2:section8': SectionText,
    'inner2:section9': SectionCallout,

    'inner4:innovation': SectionHero,
    'inner4:carousel': SectionCarousel,
    'inner4:testimonial': SectionCarousel,
    'inner4:about': SectionTabs,
    'inner4:offerings': SectionCards,
    'inner4:partners': SectionCards,
    'inner4:work': SectionCards,
    'inner4:eventarea': SectionCards,

    'innerblank:section1': SectionText,
    'innerblank:section2': SectionText,

    'innerblank2:section1': SectionCarousel,
    'innerblank2:section2': SectionCards,
    'innerblank2:section3': SectionCarousel,
    'innerblank2:section4': SectionCarousel,
    'innerblank2:section5': SectionCarousel,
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
