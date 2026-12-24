<script setup lang="ts">
const p = defineProps<{ props: { bg_color?: string; text?: string } }>();
</script>

<template>
    <footer>
        <p class="cms-copyright" :style="{ background: p.props.bg_color || '#4d41b3' }">{{ p.props.text }}</p>
    </footer>
</template>
