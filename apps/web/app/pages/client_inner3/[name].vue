<script setup lang="ts">
const route = useRoute();
</script>

<template>
    <BuilderPage template="inner3" :name="String(route.params.name)" />
</template>
