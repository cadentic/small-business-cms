<script setup lang="ts">
const route = useRoute();
</script>

<template>
    <BuilderPage template="main" :name="String(route.params.name)" />
</template>
