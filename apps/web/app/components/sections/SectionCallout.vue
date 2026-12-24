<script setup lang="ts">
import ButtonRow from './ButtonRow.vue';
/** A coloured band with a short message and a button, or two messages side by side. */
const p = defineProps<{ props: Record<string, any> }>();

const title = computed(() => sText(p.props.title) || sText(p.props.text));
const text = computed(() => (p.props.title ? paragraphs(p.props.description) : []));
const sides = computed(() => (Array.isArray(p.props.descriptions) ? p.props.descriptions.map((d: any) => ({ left: sText(d.description_left), right: sText(d.description_right), buttons: buttons(d.button) })) : []));
const actions = computed(() => buttons(p.props.button));
</script>

<template>
    <div :id="anchor(props)" class="cms-callout" :style="{ background: background(props) }">
        <v-container class="py-10 text-center">
            <h2 v-if="title" class="cms-callout__title">{{ title }}</h2>
            <p v-for="(t, i) in text" :key="i" class="cms-paragraph mx-auto" style="max-width: 720px">{{ t }}</p>
            <v-row v-if="sides.length" class="text-start mt-2">
                <v-col v-for="(s, i) in sides" :key="i" cols="12" md="6">
                    <p class="text-h6">{{ s.left }}</p>
                    <p class="cms-paragraph">{{ s.right }}</p>
                    <ButtonRow :buttons="s.buttons" light />
                </v-col>
            </v-row>
            <ButtonRow :buttons="actions" light />
        </v-container>
    </div>
</template>
