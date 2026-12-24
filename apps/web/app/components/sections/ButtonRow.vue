<script setup lang="ts">
import type { Button } from '../../utils/sections';
defineProps<{ buttons: Button[]; light?: boolean }>();
</script>

<template>
    <div v-if="buttons.length" class="cms-buttons">
        <v-btn
            v-for="(b, i) in buttons"
            :key="i"
            :href="b.href"
            :variant="i === 0 ? 'flat' : 'outlined'"
            :color="light ? 'white' : 'primary'"
            rounded="pill"
            size="large"
        >
            {{ b.text }}
        </v-btn>
    </div>
</template>
