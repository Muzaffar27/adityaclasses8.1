<template>
    <svg class="layer" :class="{ enabled: editable }" viewBox="0 0 1000 1000" preserveAspectRatio="none"
        aria-label="Explanation drawing layer" @pointerdown="begin" @pointermove="move"
        @pointerup="finish" @pointercancel="finish" @lostpointercapture="finish">
        <polyline v-for="(stroke,i) in visible" :key="i" :points="stroke.points.map(p => p.join(',')).join(' ')"
            fill="none" :stroke="colors[stroke.color]" :stroke-width="stroke.color === 'highlight' ? 20 : 3"
            :opacity="stroke.color === 'highlight' ? .42 : 1" stroke-linecap="round" stroke-linejoin="round"
            vector-effect="non-scaling-stroke" />
        <ellipse v-if="eraser" :cx="eraser.x" :cy="eraser.y" :rx="eraser.rx" :ry="eraser.ry"
            fill="none" stroke="#475569" stroke-dasharray="3 3" vector-effect="non-scaling-stroke" />
    </svg>
</template>
<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
const props = defineProps({ page:Number, own:Array, other:Array, editable:Boolean, pen:String });
const emit = defineEmits(['change','preview']);
const colors = { red:'#d72643', green:'#008060', highlight:'#ffca00', blue:'#175fe2' };
const current = ref(null);
const eraser = ref(null);
const erased = ref(new Set());
const visible = computed(() => [...props.other, ...props.own.filter(stroke => !erased.value.has(stroke)),
    ...(current.value ? [current.value] : [])].filter(s => s.page === props.page));
let pointer = null;
let previousErase, eraseTimer;
onBeforeUnmount(() => clearTimeout(eraseTimer));
function point(event) {
    const rect = event.currentTarget.getBoundingClientRect();
    const unit = n => Math.round(Math.max(0, Math.min(1,n)) * 1000);
    return [unit((event.clientX-rect.left)/rect.width), unit((event.clientY-rect.top)/rect.height)];
}
function begin(event) {
    if (!props.editable || pointer !== null || !event.isPrimary || event.button !== 0) return;
    pointer = event.pointerId;
    event.currentTarget.setPointerCapture(pointer);
    if (props.pen === 'erase') {
        erase(event);
        return;
    }
    const p = point(event);
    current.value = { page: props.page, color:props.pen, points:[p,p] };
    emit('preview', current.value);
}
function move(event) {
    if (pointer !== event.pointerId) return;
    if (eraser.value) { erase(event); return; }
    if (!current.value) return;
    const points = current.value.points, p = point(event), last = points.at(-1);
    if (points.length < 650 && Math.hypot(last[0]-p[0], last[1]-p[1]) > 2) {
        points.push(p);
        emit('preview', current.value);
    }
}
function finish(event) {
    if (pointer !== event.pointerId) return;
    pointer = null;
    if (eraser.value) {
        if (event.type === 'pointerup') erase(event);
        flushErase();
        eraser.value = null;
        previousErase = null;
        return;
    }
    if (props.editable) emit('change', [...props.own, current.value]);
    current.value = null;
}
function flushErase() {
    clearTimeout(eraseTimer);
    eraseTimer = null;
    if (props.editable && erased.value.size) {
        emit('change', props.own.filter(stroke => !erased.value.has(stroke)));
    }
    erased.value.clear();
}
function erase(event) {
    const rect = event.currentTarget.getBoundingClientRect();
    if (!rect.width || !rect.height) return;
    const x = Math.max(0, Math.min(rect.width, event.clientX - rect.left));
    const y = Math.max(0, Math.min(rect.height, event.clientY - rect.top));
    const radius = event.pointerType === 'touch' ? 18 : 13;
    eraser.value = {x:x / rect.width * 1000, y:y / rect.height * 1000,
        rx:radius / rect.width * 1000, ry:radius / rect.height * 1000};
    const [fromX, fromY] = previousErase || [x, y];
    previousErase = [x, y];
    const steps = Math.max(1, Math.ceil(Math.hypot(x - fromX, y - fromY) / (radius / 2)));
    for (const stroke of props.own) {
        if (stroke.page !== props.page || erased.value.has(stroke)) continue;
        for (let step = 0; step <= steps; step++) {
            const px = fromX + (x - fromX) * step / steps;
            const py = fromY + (y - fromY) * step / steps;
            if (stroke.points.some(([ax, ay], i) => {
                const [bx, by] = stroke.points[i + 1] || [ax, ay];
                const dx = (bx - ax) * rect.width / 1000, dy = (by - ay) * rect.height / 1000;
                const ox = px - ax * rect.width / 1000, oy = py - ay * rect.height / 1000;
                const length = dx * dx + dy * dy;
                const t = length ? Math.max(0, Math.min(1, (ox * dx + oy * dy) / length)) : 0;
                return (ox - t * dx) ** 2 + (oy - t * dy) ** 2 <= radius ** 2;
            })) {
                erased.value.add(stroke);
                break;
            }
        }
    }
    // Preview locally during the gesture and send small changes while the finger is still down.
    if (erased.value.size && !eraseTimer) eraseTimer = setTimeout(flushErase, 50);
}
</script>
<style scoped>
.layer { position:absolute; inset:0; width:100%; height:100%; z-index:3; pointer-events:none; }
.layer.enabled { pointer-events:auto; touch-action:none; cursor:crosshair; }
.layer :is(polyline,ellipse) { pointer-events:none; }
</style>
