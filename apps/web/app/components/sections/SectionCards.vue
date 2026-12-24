<script setup lang="ts">
import CardItem from './CardItem.vue';
import ButtonRow from './ButtonRow.vue';
/** Groups of cards (services, case studies, partners, events, testimonials) with a heading. */
const p = defineProps<{ props: any }>();

const props = computed(() => (Array.isArray(p.props) ? { items: p.props } : (p.props ?? {})));
const title = computed(() => sText(props.value.title));
const strap = computed(() => sText(props.value.sub_title));
const intro = computed(() => paragraphs(typeof props.value.description === 'string' || props.value.description?.text ? props.value.description : null));
const list = computed(() => groups(props.value));
// Text-only parts next to the cards, such as {section5_sub1: {title, description1, ...}}.
const asides = computed(() =>
    Object.values(props.value)
        .filter((v: any) => v && typeof v === 'object' && !Array.isArray(v) && (v.description1 || v.description) && !Object.values(v).some((x) => Array.isArray(x) && x.length && typeof x[0] === 'object' && !('buttons' in v && x === v.buttons)))
        .map(item),
);
const actions = computed(() => buttons(props.value.button, props.value.button_wrap));
const columns = (n: number) => (n >= 4 ? 3 : n === 3 ? 4 : n === 2 ? 6 : 12);
</script>

<template>
    <div :id="anchor(props)" class="cms-cards" :style="{ background: background(props) }">
        <v-container class="py-12">
            <h2 v-if="title" class="cms-heading text-center">{{ title }}</h2>
            <p v-if="strap" class="cms-strap text-center">{{ strap }}</p>
            <p v-for="(t, i) in intro" :key="i" class="cms-paragraph text-center mx-auto" style="max-width: 760px">{{ t }}</p>
            <v-row v-for="g in list" :key="g.key" class="mt-4">
                <v-col v-for="(it, i) in g.items" :key="i" cols="12" sm="6" :md="columns(g.items.length)">
                    <CardItem :item="it" />
                </v-col>
            </v-row>
            <v-row v-if="asides.length" class="mt-6">
                <v-col v-for="(a, i) in asides" :key="i" cols="12" :md="asides.length > 1 ? 6 : 12">
                    <h3 v-if="a.title" class="text-h5 mb-2">{{ a.title }}</h3>
                    <p v-for="(t, j) in a.text" :key="j" class="cms-paragraph">{{ t }}</p>
                    <ButtonRow :buttons="a.buttons" />
                </v-col>
            </v-row>
            <div class="text-center mt-6"><ButtonRow :buttons="actions" /></div>
        </v-container>
    </div>
</template>
