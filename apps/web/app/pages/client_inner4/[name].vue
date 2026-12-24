<script setup lang="ts">
const route = useRoute();
</script>

<template>
    <BuilderPage template="inner4" :name="String(route.params.name)" />
</template>
