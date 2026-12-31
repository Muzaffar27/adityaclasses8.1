<template>
    <section class="graph-input" aria-label="Graph answer">
        <div v-if="!readOnly" class="graph-tools">
            <button type="button" :aria-pressed="tool === 'c'" @click="tool = 'c'">Curve</button>
            <button v-if="config.asymptoteTool" type="button" :aria-pressed="tool === 'a'" @click="tool = 'a'">Asymptote</button>
            <button type="button" :disabled="!strokes.length" @click="undo">Undo</button>
            <button type="button" :disabled="!strokes.length" @click="clear">Clear</button>
        </div>
        <p v-if="!readOnly" class="graph-help">Draw the graph on the grid. Lift your finger or pen between separate curves.</p>
        <canvas ref="canvas" class="graph-canvas" :class="{ 'graph-editable': !readOnly }" tabindex="0" role="img" aria-label="Coordinate graph with x and y axes"
            @pointerdown="start" @pointermove="move" @pointerup="finish" @pointercancel="finish" @lostpointercapture="finish" />
        <p v-if="limit" class="graph-help" role="status">The graph has reached its drawing limit. Undo a stroke to continue.</p>
        <label v-if="config.extraPrompt" class="extra-answer">{{ config.extraPrompt }}
            <textarea v-model="extra" :readonly="readOnly" rows="2" maxlength="140" @input="publish" />
        </label>
    </section>
</template>

<script setup>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({ modelValue: { type: String, default: '' }, config: { type: Object, required: true }, readOnly: Boolean });
const emit = defineEmits(['update:modelValue']);
const canvas = ref(null), strokes = ref([]), extra = ref(''), tool = ref('c'), limit = ref(false);
let active = null, pointerId = null, observer, plot;
const MAX_POINTS = 180;

function decode(value) {
    if (!value?.startsWith('G1|')) return { strokes: [], extra: '' };
    const [, encoded, ...parts] = value.split('|');
    const decoded = [];
    for (const stroke of encoded.split(';')) {
        if (!/^[ca](?:[0-9a-z]{4}){2,180}$/.test(stroke)) continue;
        const points = stroke.slice(1).match(/.{4}/g).map(p => [parseInt(p.slice(0, 2), 36), parseInt(p.slice(2), 36)]);
        if (points.every(p => p.every(n => n >= 0 && n <= 1000))) decoded.push({ type: stroke[0], points });
    }
    return { strokes: decoded, extra: parts.join('|') };
}
function encode() {
    const part = number => number.toString(36).padStart(2, '0');
    const data = strokes.value.filter(s => s.points.length >= 2).map(s => s.type + s.points.map(p => part(p[0]) + part(p[1])).join('')).join(';');
    if (!data && !extra.value.trim()) return '';
    return `G1|${data}|${extra.value.trim()}`;
}
function publish() {
    if (props.readOnly) return;
    emit('update:modelValue', encode());
}
function draw() {
    const element = canvas.value;
    if (!element) return;
    const bounds = element.getBoundingClientRect();
    if (!bounds.width || !bounds.height) return;
    const ratio = Math.min(2, window.devicePixelRatio || 1);
    const width = bounds.width, height = bounds.height;
    element.width = Math.round(width * ratio); element.height = Math.round(height * ratio);
    const ctx = element.getContext('2d'); ctx.scale(ratio, ratio);
    plot = { left: 43, top: 15, width: width - 59, height: height - 49 };
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, width, height);
    const cfg = props.config;
    const mapX = value => plot.left + (value - cfg.xMin) / (cfg.xMax - cfg.xMin) * plot.width;
    const mapY = value => plot.top + (1 - (value - cfg.yMin) / (cfg.yMax - cfg.yMin)) * plot.height;
    const line = (x1, y1, x2, y2, color = '#dbe4ef', weight = 1) => {
        ctx.beginPath(); ctx.strokeStyle = color; ctx.lineWidth = weight;
        ctx.moveTo(x1, y1); ctx.lineTo(x2, y2); ctx.stroke();
    };
    const label = (value, x, y, alignment = 'center') => {
        ctx.font = '11px system-ui, sans-serif'; ctx.fillStyle = '#475569'; ctx.textAlign = alignment; ctx.fillText(value, x, y);
    };
    const fractionLabel = value => {
        if (Math.abs(value) < 1e-6) return '0';
        const sign = value < 0 ? '−' : '';
        for (let den = 1; den <= 12; den++) {
            const num = Math.round(Math.abs(value) * den);
            if (Math.abs(num / den - Math.abs(value)) < 1e-5) return `${sign}${num === 1 ? '' : num}π${den === 1 ? '' : `/${den}`}`;
        }
        return `${Number(value.toFixed(2))}π`;
    };
    let xStep;
    if (cfg.xUnit === 'number') xStep = 1;
    else if (cfg.xUnit === 'pi') xStep = cfg.xMax - cfg.xMin <= 1 ? 1 / 6 : 0.5;
    else xStep = cfg.xMax - cfg.xMin <= 180 ? 15 : cfg.xMax - cfg.xMin <= 480 ? 60 : 90;
    const xTicks = [];
    for (let value = Math.ceil(cfg.xMin / xStep - 1e-6) * xStep; value <= cfg.xMax + 1e-6; value += xStep) xTicks.push(value);
    if (Math.abs(xTicks[0] - cfg.xMin) > 1e-5) xTicks.unshift(cfg.xMin);
    if (Math.abs(xTicks.at(-1) - cfg.xMax) > 1e-5) xTicks.push(cfg.xMax);
    const labelStride = plot.width / Math.max(1, xTicks.length - 1) < 32 ? 2 : 1;
    xTicks.forEach((value, index) => {
        const x = mapX(value); line(x, plot.top, x, plot.top + plot.height);
        if (index % labelStride === 0 || index === xTicks.length - 1) label(cfg.xUnit === 'pi' ? fractionLabel(value) : `${Math.round(value)}${cfg.xUnit === 'deg' ? '°' : ''}`, x, height - 17);
    });
    const yStep = cfg.yMax - cfg.yMin > 15 ? 2 : 1;
    for (let value = Math.ceil(cfg.yMin / yStep) * yStep; value <= cfg.yMax; value += yStep) {
        const y = mapY(value); line(plot.left, y, plot.left + plot.width, y);
        label(String(value), plot.left - 6, y + 4, 'right');
    }
    if (cfg.xMin <= 0 && cfg.xMax >= 0) line(mapX(0), plot.top, mapX(0), plot.top + plot.height, '#334155', 1.5);
    if (cfg.yMin <= 0 && cfg.yMax >= 0) line(plot.left, mapY(0), plot.left + plot.width, mapY(0), '#334155', 1.5);
    ctx.strokeStyle = '#94a3b8'; ctx.strokeRect(plot.left, plot.top, plot.width, plot.height);
    label('y', plot.left - 15, 11); label('x', width - 9, height - 5);
    ctx.save(); ctx.beginPath(); ctx.rect(plot.left, plot.top, plot.width, plot.height); ctx.clip();
    for (const stroke of strokes.value) {
        if (!stroke.points.length) continue;
        ctx.beginPath(); ctx.strokeStyle = stroke.type === 'a' ? '#0f766e' : '#1d4ed8'; ctx.lineWidth = 2.4;
        ctx.setLineDash(stroke.type === 'a' ? [6, 5] : []); ctx.lineJoin = 'round'; ctx.lineCap = 'round';
        stroke.points.forEach(([x, y], index) => {
            const px = plot.left + x / 1000 * plot.width, py = plot.top + (1 - y / 1000) * plot.height;
            if (index === 0) ctx.moveTo(px, py); else ctx.lineTo(px, py);
        });
        ctx.stroke();
    }
    ctx.restore();
}
function point(event) {
    const bounds = canvas.value.getBoundingClientRect();
    const x = (event.clientX - bounds.left - plot.left) / plot.width;
    const y = 1 - (event.clientY - bounds.top - plot.top) / plot.height;
    const clamp = value => Math.round(1000 * Math.max(0, Math.min(1, value)));
    return [clamp(x), clamp(y)];
}
function count() { return strokes.value.reduce((n, stroke) => n + stroke.points.length, 0); }
function start(event) {
    if (props.readOnly || active || !plot || (event.pointerType === 'mouse' && event.button !== 0)) return;
    if (count() > MAX_POINTS - 2) { limit.value = true; return; }
    const bounds = canvas.value.getBoundingClientRect();
    if (event.clientX - bounds.left < plot.left || event.clientX - bounds.left > plot.left + plot.width || event.clientY - bounds.top < plot.top || event.clientY - bounds.top > plot.top + plot.height) return;
    event.preventDefault();
    strokes.value.push({ type: tool.value, points: [point(event)] }); active = strokes.value.at(-1);
    pointerId = event.pointerId; canvas.value.setPointerCapture(pointerId); draw();
}
function move(event) {
    if (!active || pointerId !== event.pointerId) return;
    if (count() >= MAX_POINTS) { limit.value = true; return; }
    const next = point(event), last = active.points.at(-1);
    if (Math.hypot(next[0] - last[0], next[1] - last[1]) < 13) return;
    active.points.push(next); draw();
}
function finish(event) {
    if (!active || (event.pointerId !== undefined && pointerId !== event.pointerId)) return;
    const last = active.points.at(-1), next = point(event);
    if (event.type === 'pointerup' && count() < MAX_POINTS && Math.hypot(next[0] - last[0], next[1] - last[1]) >= 3) active.points.push(next);
    if (active.points.length < 2) strokes.value.pop();
    active = null; pointerId = null; draw(); publish();
}
function undo() { if (!active) { strokes.value.pop(); limit.value = false; draw(); publish(); } }
function clear() { if (!active) { strokes.value = []; limit.value = false; draw(); publish(); } }
watch(() => props.modelValue, value => {
    if (active || value === encode()) return;
    const decoded = decode(value); strokes.value = decoded.strokes; extra.value = decoded.extra; draw();
});
watch(() => props.config, draw);
onMounted(() => {
    const decoded = decode(props.modelValue); strokes.value = decoded.strokes; extra.value = decoded.extra;
    observer = new ResizeObserver(draw); observer.observe(canvas.value); draw();
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<style scoped>
.graph-input { display: grid; gap: 8px; min-width: 0; }
.graph-tools { display: flex; flex-wrap: wrap; gap: 6px; }
.graph-tools button { border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; color: #334155; min-height: 42px; padding: 6px 12px; }
.graph-tools button[aria-pressed=true] { color: #fff; background: #1d4ed8; border-color: #1d4ed8; }
.graph-tools button:disabled { opacity: .45; }
.graph-help { color: #475569; font-size: .85rem; margin: 0; }
.graph-canvas { display: block; width: 100%; height: clamp(260px, 58vw, 440px); border: 1px solid #cbd5e1; border-radius: 6px; background: #fff; }
.graph-editable { touch-action: none; cursor: crosshair; }
.extra-answer { display: grid; gap: 4px; font-size: .9rem; font-weight: 600; }
.extra-answer textarea { width: 100%; min-height: 64px; resize: vertical; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px; background: white; color: #172a44; font: inherit; }
</style>
