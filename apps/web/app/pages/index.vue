<script setup lang="ts">
import { HOME } from '@sbcms/content-schema';
</script>

<template>
    <BuilderPage :template="HOME.template" :name="HOME.name" />
</template>
