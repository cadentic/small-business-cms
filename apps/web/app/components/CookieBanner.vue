<script setup lang="ts">
/**
 * The cookie banner, on every public page until the visitor chooses, and again from
 * "Cookie settings". Plain HTML, so it works on pages with or without the Vuetify layout.
 */
const { decided, choices, save, open } = useConsent();
const config = useRuntimeConfig();
const turnstile = Boolean(config.public.turnstileSiteKey);
const { data: legal } = await useAsyncData('legal:list', () => useLaravel()<{ slug: string; title: string }[]>('/api/legal').catch(() => []), { default: () => [] });
const cookiePolicy = computed(() => legal.value.find((d) => d.slug === 'cookies'));

const media = ref(false);
const security = ref(false);
const details = ref(false);
const route = useRoute();
const staffScreen = computed(() => /^\/(builder|admin)(\/|$)/.test(route.path));
const shown = computed(() => !staffScreen.value && (open.value || (import.meta.client && !decided.value)));
const mounted = ref(false);
onMounted(() => (mounted.value = true));

watch(open, (now) => {
    if (now) {
        media.value = Boolean(choices.value?.media);
        security.value = Boolean(choices.value?.security);
        details.value = true;
    }
});

const acceptAll = () => save({ media: true, security: turnstile });
const onlyNeeded = () => save({ media: false, security: false });
const saveChoice = () => save({ media: media.value, security: turnstile && security.value });
</script>

<template>
    <div v-if="mounted && shown" class="cms-consent" role="dialog" aria-live="polite" aria-label="Cookie choices">
        <div class="cms-consent__box">
            <p class="cms-consent__text">
                We use cookies the site needs to work: to keep you signed in and to protect our forms. With your OK we also show videos from YouTube and Vimeo<span v-if="turnstile">, and use Cloudflare's security check</span>, which set their own cookies.
                <NuxtLink v-if="cookiePolicy" :to="`/legal/${cookiePolicy.slug}`">{{ cookiePolicy.title }}</NuxtLink>
            </p>
            <div v-if="details" class="cms-consent__choices">
                <label><input type="checkbox" checked disabled /> Needed for the site to work (always on)</label>
                <label><input v-model="media" type="checkbox" /> Videos from YouTube and Vimeo</label>
                <label v-if="turnstile"><input v-model="security" type="checkbox" /> Security check by Cloudflare Turnstile</label>
            </div>
            <div class="cms-consent__buttons">
                <button type="button" class="cms-consent__btn cms-consent__btn--primary" @click="acceptAll">Accept all</button>
                <button type="button" class="cms-consent__btn" @click="onlyNeeded">Only what's needed</button>
                <button v-if="!details" type="button" class="cms-consent__btn cms-consent__btn--link" @click="details = true">Choose</button>
                <button v-else type="button" class="cms-consent__btn" @click="saveChoice">Save my choice</button>
            </div>
        </div>
    </div>
</template>

<style scoped>
.cms-consent { position: fixed; inset: auto 0 0 0; z-index: 3000; padding: 12px; display: flex; justify-content: center; pointer-events: none; }
.cms-consent__box { pointer-events: auto; max-width: 860px; width: 100%; background: #fff; color: #222; border-radius: 10px; box-shadow: 0 6px 30px rgba(0, 0, 0, 0.25); padding: 16px 20px; font: 15px/1.5 system-ui, sans-serif; }
.cms-consent__text { margin: 0 0 12px; }
.cms-consent__text a { color: #4d41b3; margin-left: 4px; }
.cms-consent__choices { display: grid; gap: 6px; margin-bottom: 12px; }
.cms-consent__buttons { display: flex; flex-wrap: wrap; gap: 8px; }
.cms-consent__btn { border: 1px solid #4d41b3; background: #fff; color: #4d41b3; border-radius: 6px; padding: 8px 14px; cursor: pointer; font: inherit; }
.cms-consent__btn--primary { background: #4d41b3; color: #fff; }
.cms-consent__btn--link { border-color: transparent; text-decoration: underline; }
</style>
