<script setup lang="ts">
import type { MenuItem } from '@sbcms/content-schema';
import { linkHref } from '@sbcms/content-schema';

defineProps<{ items: MenuItem[] }>();
</script>

<template>
    <ul>
        <li v-for="item in items" :key="item.uid">
            <a :href="safeHref(item.url || linkHref(item.link)) ?? '#'">
                <i v-if="item.icon" :class="['mdi', item.icon]" aria-hidden="true" />
                {{ item.label }}
            </a>
            <MenuItems v-if="item.children?.length" :items="item.children" />
        </li>
    </ul>
</template>
