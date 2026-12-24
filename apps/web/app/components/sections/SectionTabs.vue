<script setup lang="ts">
import ButtonRow from './ButtonRow.vue';
/** A heading with tabs, each opening its own text ("about" on the fourth inner page type). */
const p = defineProps<{ props: Record<string, any> }>();

const tabs = computed(() => {
    const labels = (p.props.tabs ?? []).map((t: any) => sText(t?.text ?? t));
    const contents = Array.isArray(p.props.tabcontents) && p.props.tabcontents.length ? p.props.tabcontents : [p.props.current_tabcontent].filter(Boolean);
    return labels.map((label: string, i: number) => ({ label, content: item(contents[i] ?? (i === 0 ? p.props.current_tabcontent : null)) })).filter((t: any) => t.label);
});
const tab = ref(0);
</script>

<template>
    <div :id="anchor(props)" class="cms-tabs">
        <v-container class="py-12">
            <h2 v-if="sText(props.title)" class="cms-heading text-center">{{ sText(props.title) }}</h2>
            <v-tabs v-model="tab" align-tabs="center" color="primary" class="mb-6">
                <v-tab v-for="(t, i) in tabs" :key="i" :value="i">{{ t.label }}</v-tab>
            </v-tabs>
            <v-window v-model="tab">
                <v-window-item v-for="(t, i) in tabs" :key="i" :value="i">
                    <div class="mx-auto" style="max-width: 820px">
                        <h3 v-if="t.content.title" class="text-h5 mb-3">{{ t.content.title }}</h3>
                        <p v-for="(x, j) in t.content.text" :key="j" class="cms-paragraph">{{ x }}</p>
                        <ButtonRow :buttons="t.content.buttons" />
                    </div>
                </v-window-item>
            </v-window>
        </v-container>
    </div>
</template>
