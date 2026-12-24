<script setup lang="ts">
import type { Item } from '../../utils/sections';
defineProps<{ item: Item; compact?: boolean }>();
</script>

<template>
    <v-card class="cms-card h-100" :href="item.buttons.length ? undefined : item.href" variant="flat" rounded="lg">
        <img v-if="item.image" :src="item.image" :alt="item.title" class="cms-card__img" :style="{ height: compact ? '140px' : '200px' }" loading="lazy" />
        <v-card-item>
            <v-chip v-if="item.tag" size="small" color="primary" variant="tonal" class="mb-2">{{ item.tag }}</v-chip>
            <v-icon v-if="item.icon && item.icon.startsWith('mdi-')" :icon="item.icon" color="primary" size="36" class="mb-2" />
            <h3 v-if="item.title" class="text-h6 cms-card__title">{{ item.title }}</h3>
            <p v-if="item.subtitle" class="text-subtitle-2 text-medium-emphasis">{{ item.subtitle }}</p>
        </v-card-item>
        <v-card-text v-if="item.text.length">
            <p v-for="(t, i) in item.text" :key="i" class="mb-2">{{ t }}</p>
        </v-card-text>
        <v-card-actions v-if="item.buttons.length">
            <v-btn v-for="(b, i) in item.buttons" :key="i" :href="b.href" color="primary" variant="text" append-icon="mdi-arrow-right">{{ b.text }}</v-btn>
        </v-card-actions>
    </v-card>
</template>
