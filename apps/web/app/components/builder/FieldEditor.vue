<script setup lang="ts">
/**
 * Plain fields for the text in a section (titles, descriptions, links, image paths),
 * so most edits need no JSON. Nested groups open as their own panels.
 */
const model = defineModel<any>({ required: true });
defineProps<{ depth?: number }>();

const entries = computed(() => (model.value && typeof model.value === 'object' && !Array.isArray(model.value) ? Object.keys(model.value) : []));
const isText = (v: unknown) => typeof v === 'string' || typeof v === 'number' || v === null;
const isGroup = (v: unknown) => v !== null && typeof v === 'object';
const multiline = (v: unknown) => typeof v === 'string' && v.length > 80;
const label = (key: string) => key.replace(/[_-]+/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
// Fields that hold a picture or video get a button to upload or choose a file.
const isMedia = (key: string, v: unknown) =>
    /(^|_)(img|image|images|src|bg_img|banner|logo|icon_img|poster|video|thumbnail)$/i.test(key) ||
    (typeof v === 'string' && /\.(png|jpe?g|gif|webp|svg|mp4|webm|ogg|mov)(\?.*)?\)?$/i.test(v.trim()));

function set(key: string, value: string) {
    const old = model.value[key];
    model.value = { ...model.value, [key]: typeof old === 'number' && value !== '' && !Number.isNaN(Number(value)) ? Number(value) : value };
}

function setChild(key: string, value: unknown) {
    model.value = { ...model.value, [key]: value };
}
</script>

<template>
    <div>
        <template v-for="key in entries" :key="key">
            <component
                :is="multiline(model[key]) ? 'v-textarea' : 'v-text-field'"
                v-if="isText(model[key])"
                :model-value="model[key] ?? ''"
                :label="label(key)"
                density="compact"
                variant="outlined"
                auto-grow
                rows="2"
                class="mb-1"
                @update:model-value="(v: string) => set(key, v)"
            >
                <template v-if="isMedia(key, model[key])" #append-inner>
                    <MediaPicker @pick="(url: string) => set(key, url)" />
                </template>
            </component>
        </template>
        <v-expansion-panels v-if="(depth ?? 0) < 4" variant="accordion" class="mb-2">
            <template v-for="key in entries" :key="key">
                <v-expansion-panel v-if="isGroup(model[key])" :title="label(key)">
                    <v-expansion-panel-text>
                        <template v-if="Array.isArray(model[key])">
                            <div v-for="(item, i) in model[key]" :key="i" class="mb-3">
                                <div class="text-caption mb-1">{{ label(key) }} {{ i + 1 }}</div>
                                <FieldEditor
                                    v-if="isGroup(item)"
                                    :model-value="item"
                                    :depth="(depth ?? 0) + 1"
                                    @update:model-value="(v: unknown) => setChild(key, model[key].map((x: unknown, j: number) => (j === i ? v : x)))"
                                />
                                <v-text-field
                                    v-else
                                    :model-value="item ?? ''"
                                    density="compact"
                                    variant="outlined"
                                    @update:model-value="(v: string) => setChild(key, model[key].map((x: unknown, j: number) => (j === i ? v : x)))"
                                />
                            </div>
                        </template>
                        <FieldEditor v-else :model-value="model[key]" :depth="(depth ?? 0) + 1" @update:model-value="(v: unknown) => setChild(key, v)" />
                    </v-expansion-panel-text>
                </v-expansion-panel>
            </template>
        </v-expansion-panels>
    </div>
</template>
