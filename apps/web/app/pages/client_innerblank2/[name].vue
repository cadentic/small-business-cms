<script setup lang="ts">
const route = useRoute();
</script>

<template>
    <BuilderPage template="innerblank2" :name="String(route.params.name)" />
</template>
