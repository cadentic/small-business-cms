<script setup lang="ts">
const p = defineProps<{ props: { title?: string; items?: { question: string; answer: string }[] } }>();
</script>

<template>
    <div class="cms-generic">
        <v-container>
            <h2>{{ p.props.title || 'Frequently asked questions' }}</h2>
            <v-expansion-panels>
                <v-expansion-panel v-for="(item, i) in p.props.items ?? []" :key="i" :title="item.question" :text="item.answer" />
            </v-expansion-panels>
        </v-container>
    </div>
</template>
