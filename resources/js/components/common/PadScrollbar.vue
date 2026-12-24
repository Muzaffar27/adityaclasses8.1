<template>
    <div class="pad-scrollbar" :class="{ vertical }" role="scrollbar" tabindex="0"
        :aria-label="label" :aria-controls="controls" :aria-orientation="vertical ? 'vertical' : 'horizontal'"
        :aria-valuemin="0" :aria-valuemax="Math.round(max)" :aria-valuenow="Math.round(Math.min(value, max))"
        @pointerdown="startDrag" @pointermove="move" @lostpointercapture="endDrag"
        @keydown="handleKey">
        <div class="scroll-track"><div class="scroll-thumb" :style="thumbStyle" /></div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    label: String,
    controls: String,
    vertical: Boolean,
    value: Number,
    max: Number,
    viewport: Number,
});
const emit = defineEmits(['scroll', 'extend']);
const visibleFraction = computed(() => props.viewport / (props.viewport + props.max || 1));
const thumbStyle = computed(() => {
    const progress = props.max ? Math.min(1, props.value / props.max) : 0;
    return {
        '--thumb-length': `max(28px, ${visibleFraction.value * 100}%)`,
        '--thumb-position': `calc((100% - var(--thumb-length)) * ${progress})`,
    };
});
let drag = null;

function coordinate(event) {
    return props.vertical ? event.clientY : event.clientX;
}

function startDrag(event) {
    if (!event.isPrimary || event.button !== 0 || !props.max) return;
    event.preventDefault();
    const track = event.currentTarget.firstElementChild;
    const trackBounds = track.getBoundingClientRect();
    const thumbBounds = track.firstElementChild.getBoundingClientRect();
    const start = props.vertical ? trackBounds.top : trackBounds.left;
    const length = props.vertical ? thumbBounds.height : thumbBounds.width;
    const thumbStart = props.vertical ? thumbBounds.top : thumbBounds.left;
    const point = coordinate(event);
    drag = {
        id: event.pointerId,
        start,
        distance: (props.vertical ? trackBounds.height : trackBounds.width) - length,
        offset: point >= thumbStart && point <= thumbStart + length ? point - thumbStart : length / 2,
        max: props.max,
    };
    event.currentTarget.setPointerCapture(event.pointerId);
    move(event);
}

function move(event) {
    if (drag?.id !== event.pointerId || drag.distance <= 0) return;
    emit('scroll', (coordinate(event) - drag.start - drag.offset) / drag.distance * drag.max);
}

function endDrag() {
    drag = null;
    emit('extend');
}

function handleKey(event) {
    const forwards = props.vertical ? 'ArrowDown' : 'ArrowRight';
    const backwards = props.vertical ? 'ArrowUp' : 'ArrowLeft';
    const positions = {
        [forwards]: props.value + 40,
        [backwards]: props.value - 40,
        PageDown: props.value + props.viewport,
        PageUp: props.value - props.viewport,
        Home: 0,
        End: props.max,
    };
    if (!Object.hasOwn(positions, event.key)) return;
    event.preventDefault();
    emit('scroll', positions[event.key], true);
}
</script>

<style scoped>
.pad-scrollbar{display:grid;align-items:center;min-width:0;min-height:0;padding-inline:4px;touch-action:none;user-select:none;cursor:pointer}
.pad-scrollbar.vertical{align-items:stretch;justify-items:center;padding:4px 0}
.scroll-track{position:relative;height:9px;width:100%;border-radius:999px;background:var(--app-scroll-track)}
.vertical .scroll-track{width:9px;height:100%}
.scroll-thumb{position:absolute;inset-block:0;left:var(--thumb-position);width:var(--thumb-length);border-radius:inherit;background:var(--app-scroll-thumb)}
.vertical .scroll-thumb{inset:var(--thumb-position) 0 auto;width:auto;height:var(--thumb-length)}
.pad-scrollbar:is(:hover,:active,:focus-visible) .scroll-thumb{background:var(--app-scroll-active)}
.pad-scrollbar:focus-visible{outline:2px solid var(--app-scroll-active);outline-offset:-3px}
@media (forced-colors: active){
    .scroll-track{forced-color-adjust:none;background:Canvas;border:1px solid CanvasText}
    .pad-scrollbar .scroll-thumb{forced-color-adjust:none;background:CanvasText}
}
</style>
