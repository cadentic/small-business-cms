<script setup lang="ts">
/** A field people never see or fill in. Bots that fill in every field are turned away. */
const value = defineModel<string>({ default: '' });
</script>

<template>
    <div class="cms-hp" aria-hidden="true">
        <label>Website <input v-model="value" type="text" name="website" tabindex="-1" autocomplete="off" /></label>
    </div>
</template>

<style scoped>
.cms-hp { position: absolute; left: -10000px; top: auto; width: 1px; height: 1px; overflow: hidden; }
</style>
