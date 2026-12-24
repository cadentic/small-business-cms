<script setup lang="ts">
/** The in-page bar under the header: jump links, and an optional "contact us" choice. */
const p = defineProps<{ props: any }>();

const links = computed(() => {
    const list = Array.isArray(p.props) ? p.props : Array.isArray(p.props?.nav) ? p.props.nav : [];
    return list.map((l: any) => ({ text: sText(l.text), href: safeHref(l.link ?? l.url) })).filter((l: any) => l.text);
});
const contact = computed(() => {
    const c = p.props?.contact;
    return c && Array.isArray(c.option) ? { label: sText(c.label ?? c.title) || 'Contact us', options: c.option.map(sText).filter(Boolean) } : null;
});
const choice = ref<string | null>(null);

function go(option: string | null) {
    if (option) navigateTo({ path: '/enquiry', query: { topic: option } });
}
</script>

<template>
    <div class="cms-subnav">
        <v-container class="d-flex align-center flex-wrap ga-2 py-2">
            <a v-for="(l, i) in links" :key="i" :href="l.href" class="cms-subnav__link">{{ l.text }}</a>
            <v-spacer />
            <v-select
                v-if="contact"
                v-model="choice"
                :items="contact.options"
                :label="contact.label"
                density="compact"
                variant="outlined"
                hide-details
                style="max-width: 240px"
                @update:model-value="go"
            />
        </v-container>
    </div>
</template>
