<script setup lang="ts">
const route = useRoute();
</script>

<template>
    <BuilderPage template="innerblank" :name="String(route.params.name)" />
</template>
