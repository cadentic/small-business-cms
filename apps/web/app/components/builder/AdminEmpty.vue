<script setup lang="ts">
/** What an admin list shows when it has nothing in it yet. */
defineProps<{ icon?: string; text: string }>();
</script>

<template>
    <div class="admin-empty" role="status">
        <v-icon :icon="icon || 'mdi-tray'" size="40" class="mb-2" aria-hidden="true" />
        <p class="mb-0">{{ text }}</p>
        <slot />
    </div>
</template>

<style scoped>
.admin-empty { text-align: center; padding: 40px 16px; color: rgba(0, 0, 0, 0.62); border: 1px dashed rgba(0, 0, 0, 0.18); border-radius: 10px; background: #fff; }
</style>
