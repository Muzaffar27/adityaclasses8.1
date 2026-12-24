<template>
    <section v-if="available || hasInk || $slots.working" class="handwriting-pad" :class="{ 'active-pad': writing }" :aria-label="`${label} handwriting area`">
            <div v-if="writing" class="ink-tools">
                <button type="button" class="page-tool" aria-label="Previous writing page" :disabled="pageIndex === 0" @click="changePage(pageIndex - 1)"><ChevronLeftIcon /><span>Prev</span></button>
                <button type="button" :aria-pressed="!erasing && !typing" @click="selectPen(false)"><PencilIcon /><span>Pen</span></button>
                <button type="button" :aria-pressed="erasing && !typing" @click="selectPen(true)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="m4 13 9-9 7 7-9 9H8l-4-4a2 2 0 0 1 0-3Z"/><path d="m8 9 7 7M11 20h10"/></svg><span>Eraser</span></button>
                <button type="button" :disabled="!history.length && !strokes.length" @click="undo"><ArrowUturnLeftIcon /><span>Undo</span></button>
                <slot name="tools" />
                <button type="button" class="page-tool" aria-label="Next writing page" :title="'Page ' + (pageIndex + 1) + ' of ' + pages.length" :disabled="pageIndex === pages.length - 1" @click="changePage(pageIndex + 1)"><ChevronRightIcon /><span>{{ pageIndex + 1 }}/{{ pages.length }}</span></button>
            </div>
            <template v-if="writing && controls.arrowsVisible">
                <button type="button" class="pad-control scroll-up" :style="{ top: controls.up + 'px', left: (controls.upLeft ?? controls.left) + 'px' }"
                    aria-label="Scroll up" title="Scroll up" @pointerdown="startScroll($event, -1)"
                    @pointerup="stopScroll" @pointercancel="stopScroll" @lostpointercapture="stopScroll"
                    @contextmenu.prevent @click="scrollRepeat.click($event, () => scrollPage(-1))"><ChevronUpIcon /></button>
                <button type="button" class="pad-control scroll-down" :style="{ top: controls.down + 'px', left: controls.left + 'px' }"
                    aria-label="Scroll down" title="Scroll down" @pointerdown="startScroll($event, 1)"
                    @pointerup="stopScroll" @pointercancel="stopScroll" @lostpointercapture="stopScroll"
                    @contextmenu.prevent @click="scrollRepeat.click($event, () => scrollPage(1))"><ChevronDownIcon /></button>
            </template>
            <slot name="working" />
            <div v-if="!writing && pages.length > 1" class="ink-pages" aria-label="Working pages">
                <button type="button" aria-label="Previous writing page" :disabled="pageIndex === 0" @click="changePage(pageIndex - 1)"><ChevronLeftIcon /></button>
                <span>Page {{ pageIndex + 1 }} / {{ pages.length }}</span>
                <button type="button" aria-label="Next writing page" :disabled="pageIndex === pages.length - 1" @click="changePage(pageIndex + 1)"><ChevronRightIcon /></button>
            </div>
            <div v-if="writing || hasInk || $slots.overlay" ref="surface" class="page-surface" :class="{ 'typing-mode': typing }">
                <slot name="overlay" :page="pageIndex" />
                <canvas ref="canvas" :class="{ writing: writing && !typing, erasing: erasing && !typing }" :aria-label="label + ' handwriting'" role="img"
                    @pointerdown="startStroke" @pointermove="continueStroke" @pointerup="finishStroke" @pointercancel="finishStroke" @lostpointercapture="finishStroke"></canvas>
                <div v-for="(block, index) in blocks" v-show="block.value || (typing && index === activeBlock)"
                    :key="pageIndex + '-' + index" class="typed-block"
                    :class="{ 'active-block': typing && index === activeBlock }"
                    :style="blockStyle(block)">
                    <MathsEntryField :ref="element => blockInputs[index] = element" :model-value="block.value"
                        :label="label + ' typed block ' + (index + 1)" :maximum="blockMaximum(index)"
                        :read-only="!typing || readOnly" multiline
                        @activate="selectBlock(index, $event)" @update:model-value="updateBlock(index, $event)" @limit="emit('limit', $event)" />
                </div>
                <div v-if="writing" class="scroll-rail" aria-hidden="true" @pointerdown.prevent @contextmenu.prevent></div>
                <template v-if="writing && controls.visible">
                    <button type="button" class="pad-control add-page" :style="{ top: controls.bottom + 'px' }"
                        aria-label="Add writing page" title="Add writing page" :disabled="pages.length >= 5" @click="addPage"><PlusIcon /></button>
                </template>
            </div>
            <p v-if="message" class="ink-message sr-only" role="status">{{ message }}</p>
    </section>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { PencilIcon, ArrowUturnLeftIcon, ChevronUpIcon, ChevronDownIcon, ChevronLeftIcon, ChevronRightIcon, PlusIcon } from '@heroicons/vue/24/outline';
import { eraseInk, scrollArrowPositions } from '../../utils/handwriting.mjs';
import MathsEntryField from './MathsEntryField.vue';
import { usePressRepeat } from '../../composables/pressRepeat';

const props = defineProps({ modelValue: { type: Object, default: null }, label: { type: String, required: true }, available: Boolean, active: Boolean, readOnly: Boolean, typing: Boolean, keyboardOpen: Boolean, legacyWorking: { type: String, default: '' }, keyboardHeight: { type: Number, default: 0 } });
const emit = defineEmits(['update:modelValue', 'writing', 'pen', 'block-selected', 'limit']);
const canvas = ref(null);
const surface = ref(null);
const controls = ref({ visible: false, arrowsVisible: false, left: 0, up: 0, down: 0, bottom: 0 });
const scrollRepeat = usePressRepeat(32);
let heldScroll = null;
let controlFrame;
const writing = computed(() => props.active && props.available && !props.readOnly);
const history = ref([]);
const erasing = ref(false);
let eraserPoint = null;
const message = ref('');
const pageIndex = ref(0);
const pages = computed(() => {
    if (props.modelValue?.v === 3) return props.modelValue.pages;
    const ink = props.modelValue?.v === 2 ? props.modelValue.pages : [props.modelValue?.strokes ?? []];
    return ink.map((strokes, index) => ({
        strokes,
        blocks: index === 0 && props.legacyWorking ? [{ x: 0.03, y: 0.03, value: props.legacyWorking }] : [],
    }));
});
const currentPage = computed(() => pages.value[pageIndex.value] ?? { strokes: [], blocks: [] });
const strokes = computed(() => currentPage.value.strokes);
const blocks = computed(() => currentPage.value.blocks);
const hasInk = computed(() => pages.value.length > 1 || pages.value.some(page => page.strokes.length || page.blocks.length));
const activeBlock = ref(-1);
const blockInputs = {};
const ruleHeight = 40;
let observer;
let pointer = null;
let baseStrokes = [];
let activeStroke = [];
let frame = null;

function redraw() {
    if (!canvas.value) return;
    const rect = canvas.value.getBoundingClientRect();
    const scale = Math.min(window.devicePixelRatio || 1, 3);
    const width = Math.round(rect.width * scale);
    const height = Math.round(rect.height * scale);
    if (canvas.value.width !== width) canvas.value.width = width;
    if (canvas.value.height !== height) canvas.value.height = height;
    const context = canvas.value.getContext('2d');
    context.clearRect(0, 0, width, height);
    context.lineWidth = Math.min(4, Math.max(2, rect.width * 0.008)) * scale;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.strokeStyle = '#183b59';
    context.fillStyle = '#183b59';
    const visible = pointer === null ? strokes.value : erasing.value ? baseStrokes : [...baseStrokes, activeStroke];
    for (const stroke of visible) {
        if (!stroke.length) continue;
        context.beginPath();
        context.moveTo(stroke[0][0] * width, stroke[0][1] * height);
        for (const [x, y] of stroke.slice(1)) context.lineTo(x * width, y * height);
        context.stroke();
        if (stroke.length === 1) {
            context.beginPath();
            context.arc(stroke[0][0] * width, stroke[0][1] * height, context.lineWidth / 2, 0, 2 * Math.PI);
            context.fill();
        }
    }
}
function remember() {
    history.value = [...history.value.slice(-19), strokes.value];
}
function update(value) { emit('update:modelValue', value); }
function savePages(next, last = props.modelValue?.last) {
    if (last || props.modelValue?.v === 3 || next.some(page => page.blocks.length)) {
        update({ v: 3, pages: next, ...(last ? { last } : {}) });
    } else if (next.length > 1 || props.modelValue?.v === 2) {
        update({ v: 2, pages: next.map(page => page.strokes) });
    } else {
        update({ v: 1, strokes: next[0].strokes });
    }
}
function updatePage(strokes, last) {
    const next = [...pages.value];
    next[pageIndex.value] = { ...currentPage.value, strokes };
    savePages(next, last);
}
function updateBlocks(nextBlocks, last) {
    const next = [...pages.value];
    next[pageIndex.value] = { ...currentPage.value, blocks: nextBlocks };
    savePages(next, last);
}
function changePage(index, bringIntoView = true) {
    finishStroke();
    pageIndex.value = index;
    activeBlock.value = -1;
    history.value = [];
    message.value = '';
    nextTick(() => {
        redraw();
        if (props.typing && props.keyboardOpen) beginTyping();
        else if (bringIntoView) canvas.value?.parentElement.scrollIntoView({ block: 'start', behavior: 'smooth' });
    });
}
async function addPage() {
    if (pages.value.length >= 5) return;
    finishStroke();
    const next = [...pages.value, { strokes: [], blocks: [] }];
    savePages(next);
    await nextTick();
    changePage(next.length - 1);
}
function selectPen(erase) {
    finishStroke();
    erasing.value = erase;
    emit('pen');
}
function blockStyle(block) {
    return {
        left: block.x * 100 + '%',
        top: block.y * 100 + '%',
        maxWidth: 'calc(' + (1 - block.x) * 100 + '% - ' + (block.x > 0.85 ? 2 : 48) + 'px)',
        maxHeight: (1 - block.y) * 100 + '%',
    };
}
function blockMaximum(index) {
    const others = pages.value.flatMap((page, i) => page.blocks.filter((_, j) => i !== pageIndex.value || j !== index));
    return Math.max(1, 8000 - others.reduce((sum, block) => sum + block.value.length + 1, 0));
}
function updateBlock(index, value) {
    const block = blocks.value[index];
    const rect = canvas.value?.getBoundingClientRect();
    const bounds = blockInputs[index]?.activeBounds();
    const y = rect && bounds ? Math.max(block.y, Math.min(1, (bounds.bottom - rect.top) / rect.height)) : block.y;
    updateBlocks(blocks.value.map((item, i) => i === index ? { ...item, value } : item),
        value ? { page: pageIndex.value, y, block: index } : undefined);
}
async function selectBlock(index, event) {
    if (!props.typing || props.readOnly) return;
    if (event && blocks.value[index]?.value && !blockInputs[index]?.nearText(event.clientX, event.clientY)) {
        event.preventDefault();
        event.stopPropagation();
        await placeBlock(position(event));
        return;
    }
    activeBlock.value = index;
    await nextTick();
    if (event) blockInputs[index]?.focusAt(event.clientX, event.clientY);
    else blockInputs[index]?.focus();
    emit('block-selected');
}
async function placeBlock(point) {
    if (!canvas.value) return;
    const rect = canvas.value.getBoundingClientRect();
    const x = Math.max(0.01, Math.min(point[0], 1 - 66 / rect.width));
    const lastLine = Math.max(0, Math.floor((rect.height - 64) / ruleHeight));
    const line = Math.min(Math.max(0, Math.floor(point[1] * rect.height / ruleHeight + 0.0001)), lastLine);
    const y = (line * ruleHeight + 5) / rect.height;
    const next = blocks.value.filter(block => block.value);
    if (next.length >= 20) {
        message.value = 'Page limit reached.';
        return;
    }
    next.push({ x: Math.round(x * 10000) / 10000, y: Math.round(y * 10000) / 10000, value: '' });
    activeBlock.value = next.length - 1;
    updateBlocks(next);
    await nextTick();
    await selectBlock(activeBlock.value);
}
function activeInput() {
    return blockInputs[activeBlock.value];
}
async function newLine() {
    if (!props.typing || !canvas.value) return;
    const block = blocks.value[activeBlock.value];
    if (!block) return beginTyping();
    const rect = canvas.value.getBoundingClientRect();
    const element = surface.value?.querySelectorAll('.typed-block')[activeBlock.value];
    const lines = Math.max(1, Math.ceil(((element?.getBoundingClientRect().height ?? 0) - 10) / ruleHeight));
    const line = Math.floor(block.y * rect.height / ruleHeight) + lines;
    if (line * ruleHeight + 64 > rect.height) {
        if (pages.value.length < 5) await addPage();
        else message.value = 'Page limit reached.';
        return;
    }
    await placeBlock([0.01, line * ruleHeight / rect.height]);
}
async function backspaceIndent() {
    const block = blocks.value[activeBlock.value];
    if (!block || !activeInput()?.atStart() || !canvas.value) return false;
    const width = canvas.value.getBoundingClientRect().width;
    const x = Math.max(0.01, block.x - 12 / width);
    if (x < block.x) {
        updateBlocks(blocks.value.map((item, i) => i === activeBlock.value ? { ...item, x } : item));
        await nextTick();
        activeInput()?.focus();
    }
    return true;
}
async function beginTyping() {
    if (!props.typing || !canvas.value) return;
    finishStroke();
    const rect = canvas.value.getBoundingClientRect();
    const occupied = workingBottom(rect);
    const line = Math.ceil((occupied + (occupied ? 5 : 0)) / ruleHeight);
    if (line * ruleHeight + 64 > rect.height) {
        activeBlock.value = -1;
        message.value = 'Page limit reached.';
        return;
    }
    await placeBlock([0.03, line * ruleHeight / rect.height]);
}
function workingBottom(rect) {
    const ink = Math.max(0, ...strokes.value.flatMap(stroke => stroke.map(point => point[1] * rect.height)));
    const elements = canvas.value.parentElement.querySelectorAll('.typed-block');
    const text = blocks.value.reduce((bottom, block, index) => block.value && elements[index]
        ? Math.max(bottom, elements[index].getBoundingClientRect().bottom - rect.top)
        : bottom, 0);
    return Math.max(ink, text);
}
function activeBounds() {
    return activeInput()?.activeBounds();
}
defineExpose({ beginTyping, activeInput, activeBounds, backspaceIndent, newLine });
function publishStroke() {
    frame = null;
    if (pointer === null) return;
    const last = erasing.value ? undefined : { page: pageIndex.value, y: Math.max(...activeStroke.map(point => point[1])), block: null };
    updatePage(erasing.value ? baseStrokes : [...baseStrokes, [...activeStroke]], last);
    redraw();
}
function position(event) {
    const rect = canvas.value.getBoundingClientRect();
    return [event.clientX - rect.left, event.clientY - rect.top].map((value, index) =>
        Math.round(Math.max(0, Math.min(1, value / (index === 0 ? rect.width : rect.height))) * 10000) / 10000);
}
function startStroke(event) {
    if (!writing.value || props.readOnly || !props.available || pointer !== null || !event.isPrimary
        || (event.pointerType === 'mouse' && event.button !== 0)) return;
    if (heldScroll || event.clientX >= canvas.value.getBoundingClientRect().right - 48) return;
    if (props.typing) {
        event.preventDefault();
        placeBlock(position(event));
        return;
    }
    const count = strokes.value.reduce((sum, stroke) => sum + stroke.length, 0);
    if (!erasing.value && (strokes.value.length >= 200 || count >= 5000)) {
        message.value = 'This page is full. Add a page or erase some writing.';
        return;
    }
    event.preventDefault();
    emit('writing');
    remember();
    pointer = event.pointerId;
    baseStrokes = strokes.value;
    activeStroke = [position(event)];
    eraserPoint = activeStroke[0];
    message.value = '';
    canvas.value.setPointerCapture(pointer);
    if (erasing.value) eraseAt(eraserPoint);
    else publishStroke();
}
function eraseAt(point) {
    const rect = canvas.value.getBoundingClientRect();
    const remaining = eraseInk(baseStrokes, point, rect.width, rect.height);
    if (remaining.length > 200 || remaining.some(stroke => stroke.length > 500)
        || remaining.reduce((total, stroke) => total + stroke.length, 0) > 5000) {
        message.value = 'This page has too many ink fragments. Undo or continue on a new page.';
        return;
    }
    if (JSON.stringify(remaining) === JSON.stringify(baseStrokes)) return;
    baseStrokes = remaining;
    publishStroke();
}
function eraseBetween(point) {
    const rect = canvas.value.getBoundingClientRect();
    const steps = Math.max(1, Math.ceil(Math.hypot((point[0] - eraserPoint[0]) * rect.width, (point[1] - eraserPoint[1]) * rect.height) / 7));
    for (let i = 1; i <= steps; i++) eraseAt(eraserPoint.map((v, axis) => v + (point[axis] - v) * i / steps));
    eraserPoint = point;
}
function continueStroke(event) {
    if (event.pointerId !== pointer) return;
    event.preventDefault();
    const point = position(event);
    if (erasing.value) {
        eraseBetween(point);
        return;
    }
    const previous = activeStroke.at(-1);
    const rect = canvas.value.getBoundingClientRect();
    if (Math.hypot((point[0] - previous[0]) * rect.width, (point[1] - previous[1]) * rect.height) < 1.5) return;
    const count = baseStrokes.reduce((sum, stroke) => sum + stroke.length, 0) + activeStroke.length;
    if (activeStroke.length >= 500 || count >= 5000) {
        message.value = 'Lift your finger or stylus to finish this stroke.';
        finishStroke(event);
        return;
    }
    activeStroke.push(point);
    if (frame === null) frame = requestAnimationFrame(publishStroke);
}
function finishStroke(event) {
    if (pointer === null || (event && event.pointerId !== pointer)) return;
    if (frame !== null) cancelAnimationFrame(frame);
    publishStroke();
    const previousPointer = pointer;
    pointer = null;
    if (canvas.value?.hasPointerCapture(previousPointer)) canvas.value.releasePointerCapture(previousPointer);
}
function scrollPage(direction, step = 56, behavior = 'smooth') {
    const keyboard = document.querySelector('.answer-keyboard');
    const availableHeight = keyboard ? keyboard.getBoundingClientRect().top : window.innerHeight;
    let distance = step;
    if (keyboard && direction > 0 && canvas.value) {
        // Stop with the bottom of the writing area visible above the keypad.
        const answer = canvas.value.closest('.answer-editor')?.querySelector('.response-body');
        const bottom = !props.keyboardOpen && answer ? answer.getBoundingClientRect().bottom : canvas.value.getBoundingClientRect().bottom;
        const remaining = bottom - availableHeight + 12;
        distance = Math.min(distance, Math.max(0, remaining));
    }
    window.scrollBy({ top: direction * distance, behavior });
}
function startScroll(event, direction) {
    if (!event.isPrimary || event.button !== 0) return;
    heldScroll = { pointerId: event.pointerId };
    scrollRepeat.start(event, () => scrollPage(direction), () => scrollPage(direction, 8, 'instant'));
}
function stopScroll(event) {
    if (heldScroll && event?.pointerId != null && event.pointerId !== heldScroll.pointerId) return;
    scrollRepeat.stop(event);
    heldScroll = null;
    updateControls();
}
function updateControls() {
    cancelAnimationFrame(controlFrame);
    controlFrame = requestAnimationFrame(() => {
        if (!surface.value || !writing.value) {
            controls.value = { visible: false, arrowsVisible: false, left: 0, up: 0, down: 0, bottom: 0 };
            return;
        }
        const rect = surface.value.getBoundingClientRect();
        const workspace = surface.value.closest('.answer-editor')?.getBoundingClientRect();
        const availableHeight = window.innerHeight - props.keyboardHeight;
        const toolbar = surface.value.closest('.handwriting-pad')?.querySelector('.ink-tools')?.getBoundingClientRect();
        const top = Math.max(0, (toolbar?.bottom ?? 0) - rect.top);
        const bottom = Math.min(rect.height, availableHeight - rect.top);
        const height = bottom - top;
        const positions = scrollArrowPositions(availableHeight, toolbar);
        const left = Math.max(rect.left, rect.right - 48);
        controls.value = {
            visible: height >= 56,
            arrowsVisible: Boolean(positions && (heldScroll || (workspace && workspace.bottom > 60 && workspace.top < availableHeight - 60))),
            left,
            upLeft: positions?.sideBySide ? Math.max(rect.left, left - 52) : left,
            up: positions?.up ?? 0,
            down: positions?.down ?? 0,
            bottom: Math.max(top + 4, bottom - 52),
        };
    });
}
function undo() {
    finishStroke();
    updatePage(history.value.length ? history.value.at(-1) : strokes.value.slice(0, -1));
    history.value = history.value.slice(0, -1);
    message.value = '';
}
watch(canvas, element => {
    observer?.disconnect();
    if (!element) return;
    observer = new ResizeObserver(() => {
        redraw();
        updateControls();
    });
    observer.observe(element);
    redraw();
    updateControls();
});
watch(() => props.modelValue, () => {
    pageIndex.value = Math.min(pageIndex.value, pages.value.length - 1);
    nextTick(redraw);
});
watch(() => props.typing, value => { if (value) finishStroke(); });
watch(pageIndex, () => nextTick(updateControls));
watch(() => props.keyboardHeight, () => nextTick(updateControls));
watch(writing, async value => {
    if (!value) finishStroke();
    message.value = '';
    if (value) {
        emit('writing');
        await nextTick();
        redraw();
    }
});
onBeforeUnmount(() => {
    finishStroke();
    observer?.disconnect();
    cancelAnimationFrame(controlFrame);
    window.removeEventListener('scroll', updateControls);
    window.removeEventListener('resize', updateControls);
    window.removeEventListener('blur', stopScroll);
});
onMounted(() => {
    window.addEventListener('scroll', updateControls, { passive: true });
    window.addEventListener('resize', updateControls);
    window.addEventListener('blur', stopScroll);
    updateControls();
});
</script>

<style scoped>
.handwriting-pad{display:grid;gap:8px;min-width:0;color:#183b59}
.active-pad{display:contents}
.ink-tools{position:sticky;top:0;z-index:125;display:grid;grid-template-columns:44px repeat(4,minmax(0,1fr)) 44px;align-items:stretch;gap:3px;padding:5px;background:#e8eff7;border-bottom:1px solid #b9cadd;box-shadow:0 3px 8px #183b5914;border-radius:10px 10px 0 0}
.ink-tools button,.ink-tools :deep(button){display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-width:0;min-height:50px;padding:4px 1px;font:600 11px/1.1 system-ui;border:1px solid #bac4d2;border-radius:8px;background:#fff;color:#183b59;cursor:pointer;touch-action:manipulation}
.ink-tools svg,.ink-tools :deep(svg){width:19px;height:19px;flex:none}
.ink-tools .page-tool{background:#f4f7fa;border-color:#b6c6d6;color:#244f73}
.pad-control{position:absolute;z-index:5;width:44px;height:44px;min-height:44px;padding:9px!important;border-radius:50%!important;border:1px solid #a7adb34d!important;background:rgba(218,222,226,.7)!important;color:#242b32!important;display:grid;place-items:center;touch-action:manipulation;box-shadow:0 1px 4px #172a4412}
.pad-control svg{width:24px;height:24px;stroke-width:2}
.pad-control.scroll-up,.pad-control.scroll-down{position:fixed;z-index:122}
.pad-control.scroll-up,.pad-control.scroll-down{touch-action:none;user-select:none;-webkit-user-select:none;-webkit-touch-callout:none;-webkit-tap-highlight-color:transparent}
.pad-control.add-page{left:4px}
.pad-control:disabled{opacity:.4}
.ink-tools button:disabled{opacity:.45;cursor:default}
.ink-tools button:focus-visible{outline:3px solid #3975bc;outline-offset:2px}
.page-surface{position:relative;min-width:0;overflow:hidden;background:#fff;scroll-margin-top:64px}
.typed-block{position:absolute;width:max-content;min-width:18px;z-index:2;overflow:auto;pointer-events:none}
.typing-mode .typed-block{pointer-events:auto}
.typed-block :deep(.maths-entry),.inline-final :deep(.maths-entry){border:0!important;border-radius:0;background:transparent!important;box-shadow:none!important;outline:0!important}
.typed-block :deep(math-field){min-width:18px;width:auto;max-width:100%;min-height:28px;font-size:23px;line-height:1.5;padding:2px 3px;background:transparent;border-radius:0;outline:none!important;box-shadow:none!important}
.scroll-rail{position:absolute;top:0;right:0;bottom:0;width:48px;z-index:4;touch-action:none;user-select:none}
.typing-mode canvas{touch-action:none;cursor:text}
canvas{display:block;box-sizing:border-box;width:100%;height:clamp(420px,72vh,720px);height:clamp(420px,72svh,720px);border:0;border-radius:0;background:repeating-linear-gradient(to bottom,#fff 0,#fff 39px,#e7eff7 39px,#e7eff7 40px);touch-action:pan-y}
canvas.writing{touch-action:none;cursor:crosshair}
canvas.erasing{cursor:cell}
.ink-tools button[aria-pressed=true]{background:#dceafa;border-color:#729ac0;font-weight:700}
.ink-message.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.ink-pages{display:flex;align-items:center;gap:5px;padding:5px 8px;background:#f5f8fa;border-bottom:1px solid #dce4eb;font-size:13px;font-weight:600}
.ink-pages button{display:flex;align-items:center;justify-content:center;gap:4px;min-height:44px;min-width:44px;padding:5px 8px;background:white;color:#244f73;border:1px solid #bac4d2;border-radius:8px;font:inherit}
.ink-pages button:disabled{opacity:.45}
.ink-pages svg{width:18px;height:18px}
.ink-pages .add-page{margin-left:auto}
</style>
