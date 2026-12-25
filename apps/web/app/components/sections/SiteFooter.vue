<script setup lang="ts">
type Link = { link?: string; url?: string; text: string };

const p = defineProps<{ props: Record<string, any> }>();

const columns = computed(() =>
    Object.entries(p.props)
        .filter(([key, value]) => /^container\d+$/.test(key) && Array.isArray(value))
        .map(([, value]) => value as Link[]),
);
const social = computed(() => (Array.isArray(p.props.socialicon) ? p.props.socialicon : []));
const background = computed(() => p.props.style?.bgcolor || p.props.bgcolor || '#E6F5FF');
</script>

<template>
    <footer class="py-8" :style="{ background }">
        <v-container>
            <v-row>
                <v-col v-for="(links, i) in columns" :key="i" cols="6" md="3">
                    <ul class="list-unstyled" style="list-style: none; padding: 0">
                        <li v-for="(link, j) in links" :key="j" class="mb-2">
                            <a :href="safeHref(link.link || link.url) ?? '#'">{{ link.text }}</a>
                        </li>
                    </ul>
                </v-col>
            </v-row>
            <div v-if="social.length" class="cms-social">
                <a
                    v-for="(icon, i) in social"
                    :key="i"
                    :href="safeHref(icon.link || icon.url) ?? '#'"
                    :style="{ background: icon.bgcolor }"
                    :aria-label="String(icon.class || '').replace(/^fa\s+fa-/, '')"
                >
                    <i :class="icon.class" aria-hidden="true" />
                </a>
            </div>
            <p v-if="p.props.copyright || p.props.text" class="text-center mt-4">{{ p.props.copyright || p.props.text }}</p>
        </v-container>
    </footer>
</template>
