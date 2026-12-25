<script setup lang="ts">
import CardItem from './CardItem.vue';
/**
 * A row of cards that scrolls sideways (CSS scroll snapping, no script), for the carousels,
 * testimonials and slides of the old pages. Lists of plain words become chips.
 */
const p = defineProps<{ props: Record<string, any> }>();

const title = computed(() => sText(p.props.title));
const list = computed(() => groups(p.props));
const chips = computed(() =>
    (Array.isArray(p.props.carousels) ? p.props.carousels : [])
        .flatMap((c: any) => (Array.isArray(c?.contents) ? c.contents : []))
        .filter((x: unknown) => typeof x === 'string')
        .map(sText)
        .filter(Boolean),
);
const videos = computed(() =>
    (Array.isArray(p.props.items) ? p.props.items : [])
        .map((i: any) => (typeof i?.iframe === 'string' ? /^https:\/\/(www\.)?(youtube\.com|youtube-nocookie\.com|player\.vimeo\.com)\/[\w/?=&.-]+$/.exec(i.iframe.trim())?.[0] : null))
        .filter(Boolean)
        // YouTube's privacy-enhanced address sets no cookies until the video is played.
        .map((v: string) => v.replace(/^https:\/\/(www\.)?youtube\.com\//, 'https://www.youtube-nocookie.com/')) as string[],
);

// Videos load only after the visitor allows them in the cookie banner (or presses Play here).
const { allows, choices, save } = useConsent();
const mounted = ref(false);
onMounted(() => (mounted.value = true));
const videosAllowed = computed(() => mounted.value && allows('media'));
const allowVideos = () => save({ media: true, security: Boolean(choices.value?.security) });

const track = ref<HTMLElement | null>(null);
function scroll(dir: number) {
    track.value?.scrollBy({ left: dir * track.value.clientWidth * 0.8, behavior: 'smooth' });
}
</script>

<template>
    <div :id="anchor(props)" class="cms-carousel" :style="{ background: background(props) }">
        <v-container class="py-12">
            <div class="d-flex align-center mb-4">
                <h2 v-if="title" class="cms-heading mb-0">{{ title }}</h2>
                <v-spacer />
                <v-btn icon="mdi-chevron-left" variant="tonal" size="small" class="me-2" aria-label="Previous" @click="scroll(-1)" />
                <v-btn icon="mdi-chevron-right" variant="tonal" size="small" aria-label="Next" @click="scroll(1)" />
            </div>
            <div ref="track" class="cms-carousel__track">
                <template v-for="g in list" :key="g.key">
                    <div v-for="(it, i) in g.items" :key="`${g.key}-${i}`" class="cms-carousel__slide"><CardItem :item="it" compact /></div>
                </template>
            </div>
            <div v-if="videos.length" class="cms-carousel__track mt-4">
                <div v-for="v in videos" :key="v" class="cms-carousel__slide cms-carousel__slide--wide">
                    <div v-if="!videosAllowed" class="cms-embed cms-embed--blocked">
                        <p>This video is shown by {{ v.includes('vimeo') ? 'Vimeo' : 'YouTube' }}, which sets its own cookies.</p>
                        <v-btn color="primary" variant="flat" prepend-icon="mdi-play" @click="allowVideos">Allow videos and play</v-btn>
                    </div>
                    <iframe v-else :src="v" class="cms-embed" title="Video" loading="lazy" allow="encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" />
                </div>
            </div>
            <div v-if="chips.length" class="d-flex flex-wrap ga-2 mt-4">
                <v-chip v-for="(c, i) in chips" :key="i" variant="tonal" color="primary">{{ c }}</v-chip>
            </div>
        </v-container>
    </div>
</template>

<style scoped>
.cms-embed--blocked { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 12px; padding: 24px; text-align: center; background: #222; color: #fff; }
</style>
