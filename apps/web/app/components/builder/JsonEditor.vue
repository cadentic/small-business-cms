<script setup lang="ts">
/** Edits a section's JSON content, and refuses text that is not valid JSON. */
const model = defineModel<unknown>({ required: true });
const props = defineProps<{ label?: string; rows?: number }>();

const text = ref(JSON.stringify(model.value ?? {}, null, 2));
const error = ref<string | null>(null);

watch(model, (value) => {
    const next = JSON.stringify(value ?? {}, null, 2);
    if (next !== text.value) text.value = next;
});

function update(value: string) {
    text.value = value;
    try {
        model.value = JSON.parse(value);
        error.value = null;
    } catch (e: any) {
        error.value = 'Not valid JSON yet: ' + e.message;
    }
}
</script>

<template>
    <v-textarea
        :model-value="text"
        :label="props.label || 'Content (JSON)'"
        :rows="props.rows || 12"
        :error-messages="error ? [error] : []"
        class="font-monospace"
        style="font-family: monospace"
        auto-grow
        variant="outlined"
        @update:model-value="update"
    />
</template>
