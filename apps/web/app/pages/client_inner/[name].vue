<script setup lang="ts">
const route = useRoute();
</script>

<template>
    <BuilderPage template="inner" :name="String(route.params.name)" />
</template>
