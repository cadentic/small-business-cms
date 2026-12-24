<script setup lang="ts">
/**
 * Old admin panel addresses. The landing-page edit forms (/admin/formA/{page} and the like)
 * open the same page in the page builder; everything else goes to the dashboard.
 */
const FORMS: Record<string, string> = {
    formA: 'main',
    innerForm: 'inner',
    innerForm2: 'inner2',
    innerForm3: 'inner3',
    innerForm4: 'inner4',
    innerFormBlank: 'innerblank',
    innerFormBlank1: 'innerblank2',
};

const slug = useRoute().params.slug as string[];
const [form, name] = slug;
const template = form ? FORMS[form] : undefined;

if (template && name && /^[A-Za-z0-9_-]{1,80}$/.test(name)) {
    await navigateTo(`/builder/pages/${template}/${name}`, { redirectCode: 301 });
} else if (form === 'login') {
    await navigateTo('/login', { redirectCode: 301 });
} else {
    await navigateTo('/admin', { redirectCode: 301 });
}
</script>

<template><div /></template>
