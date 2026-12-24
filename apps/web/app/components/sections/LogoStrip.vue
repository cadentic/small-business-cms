<script setup lang="ts">
const p = defineProps<{ props: { bg_color?: string; class_name?: string[] } }>();
</script>

<template>
    <div class="cms-strip" :style="{ background: p.props.bg_color }" aria-hidden="true">
        <div v-for="(name, i) in p.props.class_name ?? []" :key="i" :class="name" />
    </div>
</template>
