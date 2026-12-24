<script setup lang="ts">
/** A drawing area for a signature; the model is a PNG data address, or '' when empty. */
const model = defineModel<string>({ default: '' });
const canvas = ref<HTMLCanvasElement | null>(null);
let drawing = false;

function point(e: PointerEvent) {
    const rect = canvas.value!.getBoundingClientRect();
    return { x: ((e.clientX - rect.left) * canvas.value!.width) / rect.width, y: ((e.clientY - rect.top) * canvas.value!.height) / rect.height };
}

function start(e: PointerEvent) {
    const ctx = canvas.value?.getContext('2d');
    if (!ctx) return;
    drawing = true;
    canvas.value!.setPointerCapture(e.pointerId);
    const p = point(e);
    ctx.lineWidth = 2.5;
    ctx.lineCap = 'round';
    ctx.strokeStyle = '#111';
    ctx.beginPath();
    ctx.moveTo(p.x, p.y);
}

function move(e: PointerEvent) {
    if (!drawing) return;
    const ctx = canvas.value!.getContext('2d')!;
    const p = point(e);
    ctx.lineTo(p.x, p.y);
    ctx.stroke();
}

function end() {
    if (!drawing) return;
    drawing = false;
    model.value = canvas.value!.toDataURL('image/png');
}

function clear() {
    const ctx = canvas.value?.getContext('2d');
    ctx?.clearRect(0, 0, canvas.value!.width, canvas.value!.height);
    model.value = '';
}
</script>

<template>
    <div>
        <canvas
            ref="canvas"
            width="600"
            height="200"
            aria-label="Draw your signature here"
            style="width: 100%; max-width: 600px; border: 1px dashed #999; border-radius: 4px; touch-action: none; background: #fff"
            @pointerdown="start"
            @pointermove="move"
            @pointerup="end"
            @pointerleave="end"
        />
        <div><v-btn variant="text" size="small" @click="clear">Clear signature</v-btn></div>
    </div>
</template>
