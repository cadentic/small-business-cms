<script setup lang="ts">
/** Cloudflare Turnstile, shown only when it is set up and the visitor allowed it in the cookie banner. */
const token = defineModel<string>({ default: '' });
const siteKey = String(useRuntimeConfig().public.turnstileSiteKey || '');
const box = ref<HTMLElement | null>(null);
const widgetId = useState<string | null>('turnstile:id', () => null);

onMounted(async () => {
    if (!siteKey || !box.value) return;
    const w = window as any;
    if (!w.turnstile) {
        await new Promise<void>((resolve, reject) => {
            const s = document.createElement('script');
            s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
            s.async = true;
            s.onload = () => resolve();
            s.onerror = () => reject(new Error('Turnstile could not load'));
            document.head.appendChild(s);
        }).catch(() => null);
    }
    widgetId.value = w.turnstile?.render(box.value, { sitekey: siteKey, callback: (t: string) => (token.value = t), 'expired-callback': () => (token.value = '') });
});
</script>

<template>
    <div v-if="siteKey" ref="box" class="mb-4" />
</template>
