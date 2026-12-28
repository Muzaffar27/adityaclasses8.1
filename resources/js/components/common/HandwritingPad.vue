<template>
    <section v-if="available || hasInk || $slots.working" class="handwriting-pad" :class="{ 'active-pad': writing }" :aria-label="`${label} handwriting area`">
            <div v-if="writing" class="ink-tools">
                <button type="button" :aria-pressed="!erasing && !typing" @click="selectPen(false)"><PencilIcon /><span>Pen</span></button>
                <button type="button" :aria-pressed="erasing && !typing" @click="selectPen(true)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" aria-hidden="true"><path d="m4 13 9-9 7 7-9 9H8l-4-4a2 2 0 0 1 0-3Z"/><path d="m8 9 7 7M11 20h10"/></svg><span>Eraser</span></button>
                <button type="button" :disabled="!history.length && !strokes.length" @click="undo"><ArrowUturnLeftIcon /><span>Undo</span></button>
                <slot name="tools" />
                <div class="page-tools">
                    <button type="button" class="page-tool" aria-label="Previous writing page" :disabled="pageIndex === 0" @click="changePage(pageIndex - 1)"><ChevronLeftIcon /><span>Prev</span></button>
                    <button type="button" class="page-tool add-page" aria-label="Add writing page" title="Add writing page"
                        :disabled="pageCount >= maxPages" @click="addPage">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M11.5 4H16l4 4v11a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1v-7.5M16 4v4h4" />
                            <path d="M3 6.5h7M6.5 3v7M10.5 13h6M10.5 16.5h6" />
                        </svg>
                        <span>New</span>
                    </button>
                    <button type="button" class="page-tool" aria-label="Next writing page" :title="'Page ' + (pageIndex + 1) + ' of ' + pageCount" :disabled="pageIndex >= pageLayout.length - 1" @click="changePage(pageIndex + 1)"><ChevronRightIcon /><span>{{ pageIndex + 1 }}/{{ pageCount }}</span></button>
                </div>
            </div>
            <slot name="working" />
            <div v-if="!writing && pages.length > 1" class="ink-pages" aria-label="Working pages">
                <button type="button" aria-label="Previous writing page" :disabled="pageIndex === 0" @click="changePage(pageIndex - 1)"><ChevronLeftIcon /></button>
                <span>Page {{ pageIndex + 1 }} / {{ pages.length }}</span>
                <button type="button" aria-label="Next writing page" :disabled="pageIndex === pages.length - 1" @click="changePage(pageIndex + 1)"><ChevronRightIcon /></button>
            </div>
            <div v-if="writing || hasInk || $slots.overlay" class="pad-workspace"
                :class="{ 'with-scrollbars': scrollable, 'shared-vertical': sharedVertical && writing }" :style="{ '--keypad-height': keyboardHeight + 'px' }">
              <div :id="viewportId" ref="viewport" class="pad-viewport" @scroll.passive="onScroll">
                <div v-for="({ page, extent }, index) in pageLayout" :key="index" class="page-surface"
                    :class="{ 'typing-mode': writing && typing }" :data-page="index"
                    :style="{ '--columns': extent[0], '--rows': extent[1] }">
                    <slot name="overlay" :page="index" />
                    <template v-if="visiblePages.includes(index) || index === pageIndex">
                        <div v-for="(block, blockIndex) in page.blocks" v-show="block.value || (typing && index === pageIndex && blockIndex === activeBlock)"
                            :key="blockIndex" class="typed-block" :style="blockStyle(block, extent)">
                            <MathsEntryField :ref="element => setBlockInput(index, blockIndex, element)" :model-value="block.value"
                                :label="label + ' typed block ' + (blockIndex + 1)" :maximum="blockMaximum(blockIndex, index)"
                                :read-only="!writing || !typing" multiline
                                @activate="selectBlock(blockIndex, $event, index)" @update:model-value="updateBlock(blockIndex, $event, index)" @limit="emit('limit', $event)" />
                        </div>
                    </template>
                </div>
                <canvas ref="canvas" :class="{ writing: writing && !typing, erasing: erasing && !typing, 'typing-mode': writing && typing }"
                    :aria-label="label + ' handwriting'" role="img" @pointerdown="startStroke" @pointermove="continueStroke"
                    @pointerup="finishStroke" @pointercancel="finishStroke" @lostpointercapture="finishStroke"></canvas>
              </div>
              <template v-if="scrollable">
                <PadScrollbar v-if="!sharedVertical || !writing" class="pad-vertical" vertical label="Scroll working pad up or down" :controls="viewportId"
                    :value="scroll.y" :max="scroll.maxY" :viewport="scroll.height"
                    @scroll="move('top', $event)" />
                <PadScrollbar class="pad-horizontal" label="Scroll working pad left or right" :controls="viewportId"
                    :value="scroll.x" :max="scroll.maxX" :viewport="scroll.width"
                    @scroll="(value, extend) => move('left', value, extend)" @extend="extendAtEdge(0)" />
              </template>
            </div>
            <p v-if="message" class="ink-message" :class="{ 'sr-only': !offerPage }" role="status">{{ message }}</p>
    </section>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import { PencilIcon, ArrowUturnLeftIcon, ChevronLeftIcon, ChevronRightIcon } from '@heroicons/vue/24/outline';
import { eraseInk, workingExtent, growWorkingExtent } from '../../utils/handwriting.mjs';
import MathsEntryField from './MathsEntryField.vue';
import PadScrollbar from './PadScrollbar.vue';

const props = defineProps({ modelValue: { type: Object, default: null }, label: { type: String, required: true }, available: Boolean, active: Boolean, readOnly: Boolean, typing: Boolean, keyboardOpen: Boolean, legacyWorking: { type: String, default: '' }, keyboardHeight: { type: Number, default: 0 }, sharedVertical: Boolean, finalAnswerOpen: Boolean });
const emit = defineEmits(['update:modelValue', 'writing', 'pen', 'block-selected', 'limit']);
const canvas = ref(null);
const viewport = ref(null);
const viewportId = useId();
const scroll = ref({ x: 0, y: 0, maxX: 0, maxY: 0, width: 0, height: 0 });
const extraColumns = ref(2);
const offerPage = ref(false);
const writing = computed(() => props.active && props.available && !props.readOnly);
const documentScrolling = computed(() => props.sharedVertical && writing.value);
const histories = ref({});
const erasing = ref(false);
let eraserPoint = null;
const message = ref('');
const pageIndex = ref(0);
const maxPages = 5;
const blankPage = { strokes: [], blocks: [] };
const visitedPages = ref(1);
const visiblePages = ref([0]);
let topPage = 0;
const pages = computed(() => {
    if (props.modelValue?.v >= 3) return props.modelValue.pages;
    const ink = props.modelValue?.v === 2 ? props.modelValue.pages : [props.modelValue?.strokes ?? []];
    return ink.map((strokes, index) => ({
        strokes,
        blocks: index === 0 && props.legacyWorking ? [{ x: 0.03, y: 0.03, value: props.legacyWorking }] : [],
    }));
});
const currentPage = computed(() => pages.value[pageIndex.value] ?? blankPage);
const strokes = computed(() => currentPage.value.strokes);
const blocks = computed(() => currentPage.value.blocks);
const hasInk = computed(() => pages.value.length > 1 || pages.value.some(page => page.strokes.length || page.blocks.length));
const pageCount = computed(() => writing.value ? Math.max(pages.value.length, visitedPages.value) : pages.value.length);
const savedExtents = computed(() => pages.value.map((page, index) => {
    if (props.modelValue?.v !== 4) return [1, 1];
    const last = props.modelValue.last;
    return workingExtent(page, last?.page === index ? last.y : 0);
}));
const pageLayout = computed(() => {
    // Keep one blank sheet below the visited pages. Scrolling alone does not save it.
    const count = writing.value ? Math.min(maxPages, pageCount.value + 1) : pageCount.value;
    const columns = Math.max(extraColumns.value, ...savedExtents.value.map(size => size[0]));
    return Array.from({ length: count }, (_, index) => {
        const extent = savedExtents.value[index] ?? [1, 1];
        return { page: pages.value[index] ?? blankPage, extent: writing.value ? [columns, extent[1]] : extent };
    });
});
const extent = computed(() => pageLayout.value[pageIndex.value]?.extent ?? [1, 1]);
const history = computed(() => histories.value[pageIndex.value] ?? []);
const scrollable = computed(() => writing.value || pageCount.value > 1 || savedExtents.value.some(size => size.some(units => units > 1)));
const activeBlock = ref(-1);
const blockInputs = {};
const ruleHeight = 40;
let observer;
let pointer = null;
let baseStrokes = [];
let activeStroke = [];
let frame = null;

function pageSurface(index = pageIndex.value) {
    return viewport.value?.querySelector(`[data-page="${index}"]`);
}

function paperSize() {
    const rect = pageSurface().getBoundingClientRect();
    return { width: rect.width / extent.value[0], height: rect.height / extent.value[1] };
}

function visibleArea() {
    const element = viewport.value;
    const rect = element.getBoundingClientRect();
    if (!documentScrolling.value) {
        return { top: rect.top, bottom: rect.bottom, offset: element.scrollTop, height: element.clientHeight };
    }
    const toolbar = element.closest('.handwriting-pad')?.querySelector('.ink-tools');
    const toolbarBottom = toolbar?.getBoundingClientRect().bottom ?? 0;
    const railTop = element.parentElement.querySelector('.pad-horizontal')?.getBoundingClientRect().top ?? Infinity;
    const top = Math.max(rect.top, toolbarBottom, 0);
    const bottom = Math.min(rect.bottom, window.innerHeight - props.keyboardHeight, railTop);
    const offset = Math.max(0, Math.min(element.clientHeight - 1, top - rect.top));
    return { top, bottom, offset, height: Math.max(0, bottom - top) };
}

function redraw() {
    if (!canvas.value || !viewport.value) return;
    const { scrollLeft, clientWidth } = viewport.value;
    const view = visibleArea();
    const scale = Math.min(window.devicePixelRatio || 1, 3);
    const width = Math.round(clientWidth * scale);
    const height = Math.max(1, Math.round(view.height * scale));
    canvas.value.style.width = clientWidth + 'px';
    canvas.value.style.height = Math.max(1, view.height) + 'px';
    canvas.value.style.transform = `translate(${scrollLeft}px, ${view.offset}px)`;
    if (canvas.value.width !== width) canvas.value.width = width;
    if (canvas.value.height !== height) canvas.value.height = height;
    const context = canvas.value.getContext('2d');
    context.clearRect(0, 0, width, height);
    context.lineWidth = Math.min(4, Math.max(2, clientWidth * 0.008)) * scale;
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.strokeStyle = '#183b59';
    context.fillStyle = '#183b59';
    const visible = [];
    if (view.height === 0) {
        if (visiblePages.value.length) visiblePages.value = visible;
        return;
    }
    for (const [index, element] of viewport.value.querySelectorAll('.page-surface').entries()) {
        const rect = element.getBoundingClientRect();
        if (rect.bottom <= view.top || rect.top >= view.bottom) continue;
        visible.push(index);
        const { page, extent: [columns, rows] } = pageLayout.value[index];
        const pageInk = pointer !== null && index === pageIndex.value
            ? erasing.value ? baseStrokes : [...baseStrokes, activeStroke]
            : page.strokes;
        const top = (rect.top - view.top) * scale;
        context.save();
        context.beginPath();
        context.rect(-scrollLeft * scale, top, rect.width * scale, rect.height * scale);
        context.clip();
        const xAt = x => (x * rect.width / columns - scrollLeft) * scale;
        const yAt = y => top + y * rect.height / rows * scale;
        drawStrokes(context, pageInk, xAt, yAt);
        context.restore();
    }
    if (visible.join() !== visiblePages.value.join()) visiblePages.value = visible;
}

function drawStrokes(context, pageInk, xAt, yAt) {
    for (const stroke of pageInk) {
        if (!stroke.length) continue;
        context.beginPath();
        context.moveTo(xAt(stroke[0][0]), yAt(stroke[0][1]));
        for (let index = 1; index < stroke.length; index++) {
            const [x, y] = stroke[index];
            context.lineTo(xAt(x), yAt(y));
        }
        context.stroke();
        if (stroke.length === 1) {
            context.beginPath();
            context.arc(xAt(stroke[0][0]), yAt(stroke[0][1]), context.lineWidth / 2, 0, 2 * Math.PI);
            context.fill();
        }
    }
}
function remember() {
    histories.value[pageIndex.value] = [...history.value.slice(-19), strokes.value];
}
function update(value) { emit('update:modelValue', value); }
function savePages(next, last = props.modelValue?.last, index = pageIndex.value) {
    const extended = props.modelValue?.v === 4 || last?.y > 1
        || workingExtent(next[index]).some(size => size > 1);
    if (extended || last || props.modelValue?.v === 3 || next.some(page => page.blocks.length)) {
        update({ v: extended ? 4 : 3, pages: next, ...(last ? { last } : {}) });
    } else if (next.length > 1 || props.modelValue?.v === 2) {
        update({ v: 2, pages: next.map(page => page.strokes) });
    } else {
        update({ v: 1, strokes: next[0].strokes });
    }
}
function updatePageAt(index, changes, last) {
    const count = Math.max(index + 1, pages.value.length);
    const next = Array.from({ length: count }, (_, i) => pages.value[i] ?? blankPage);
    next[index] = { ...next[index], ...changes };
    savePages(next, last, index);
}

function selectPage(index) {
    if (index === pageIndex.value) return;
    const focused = document.activeElement;
    if (focused && pageSurface()?.contains(focused)) focused.blur();
    pageIndex.value = index;
    if (writing.value) visitedPages.value = Math.max(visitedPages.value, index + 1);
    activeBlock.value = -1;
    message.value = '';
    offerPage.value = false;
}

async function changePage(index, focusWorking = true) {
    if (index < 0 || index >= pageLayout.value.length) return;
    finishStroke();
    selectPage(index);
    await nextTick();
    const surface = pageSurface(index);
    if (documentScrolling.value && surface) {
        const toolbar = viewport.value.closest('.handwriting-pad').querySelector('.ink-tools');
        const inset = toolbar.offsetHeight + (parseFloat(getComputedStyle(toolbar).top) || 0);
        window.scrollBy({ top: surface.getBoundingClientRect().top - inset, behavior: 'instant' });
    } else viewport.value?.scrollTo({ top: surface?.offsetTop ?? 0 });
    topPage = index;
    measureViewport();
    if (focusWorking && props.typing && props.keyboardOpen) await beginTyping();
}
async function addPage() {
    if (pageCount.value >= maxPages) return;
    finishStroke();
    const index = pageCount.value;
    updatePageAt(index, {});
    await nextTick();
    await changePage(index);
}
function selectPen(erase) {
    finishStroke();
    erasing.value = erase;
    emit('pen');
}
function blockStyle(block, [columns, rows]) {
    return {
        left: block.x / columns * 100 + '%',
        top: block.y / rows * 100 + '%',
        maxWidth: `calc(${Math.min(1 / columns, 1 - block.x / columns) * 100}% - 4px)`,
        maxHeight: (1 - block.y / rows) * 100 + '%',
    };
}
function blockMaximum(index, pageIndex) {
    const others = pages.value.flatMap((page, i) => page.blocks.filter((_, j) => i !== pageIndex || j !== index));
    return Math.max(1, 8000 - others.reduce((sum, block) => sum + block.value.length + 1, 0));
}
function setBlockInput(page, index, element) {
    blockInputs[page] ??= {};
    blockInputs[page][index] = element;
}
function updateBlock(index, value, page) {
    const pageBlocks = pageLayout.value[page].page.blocks;
    const block = pageBlocks[index];
    if (!block) return;
    const rect = pageSurface(page)?.getBoundingClientRect();
    const bounds = blockInputs[page]?.[index]?.activeBounds();
    const rows = pageLayout.value[page].extent[1];
    const y = rect?.height && bounds ? Math.max(block.y, Math.min(rows, (bounds.bottom - rect.top) / rect.height * rows)) : block.y;
    updatePageAt(page, { blocks: pageBlocks.map((item, i) => i === index ? { ...item, value } : item) },
        value ? { page, y, block: index } : undefined);
}
async function selectBlock(index, event, page = pageIndex.value) {
    if (!props.typing || !writing.value) return;
    selectPage(page);
    if (event && blocks.value[index]?.value && !blockInputs[page]?.[index]?.nearText(event.clientX, event.clientY)) {
        event.preventDefault();
        event.stopPropagation();
        await placeBlock(position(event));
        return;
    }
    activeBlock.value = index;
    await nextTick();
    if (event) blockInputs[page]?.[index]?.focusAt(event.clientX, event.clientY);
    else blockInputs[page]?.[index]?.focus();
    emit('block-selected');
}
async function placeBlock(point) {
    if (!canvas.value) return;
    const { width, height } = paperSize();
    const x = Math.max(0.01, Math.min(point[0], extent.value[0] - 66 / width));
    const lastLine = Math.max(0, Math.floor((height * extent.value[1] - 64) / ruleHeight));
    const line = Math.min(Math.max(0, Math.floor(point[1] * height / ruleHeight + 0.0001)), lastLine);
    const y = (line * ruleHeight + 5) / height;
    const next = blocks.value.filter(block => block.value);
    if (next.length >= 20) {
        message.value = 'Page limit reached.';
        offerPage.value = true;
        return;
    }
    next.push({ x: Math.round(x * 10000) / 10000, y: Math.round(y * 10000) / 10000, value: '' });
    activeBlock.value = next.length - 1;
    updatePageAt(pageIndex.value, { blocks: next });
    await nextTick();
    await selectBlock(activeBlock.value);
}
function activeInput() {
    return blockInputs[pageIndex.value]?.[activeBlock.value];
}
async function newLine() {
    if (!props.typing || !canvas.value) return;
    const block = blocks.value[activeBlock.value];
    if (!block) return beginTyping();
    const { width, height } = paperSize();
    const element = pageSurface()?.querySelectorAll('.typed-block')[activeBlock.value];
    const lines = Math.max(1, Math.ceil(((element?.getBoundingClientRect().height ?? 0) - 10) / ruleHeight));
    const line = Math.floor(block.y * height / ruleHeight) + lines;
    const x = viewport.value.scrollLeft / width + 0.01;
    await placeLine(x, line, height);
}
async function backspaceIndent() {
    const block = blocks.value[activeBlock.value];
    if (!block || !activeInput()?.atStart() || !canvas.value) return false;
    const { width } = paperSize();
    const x = Math.max(0.01, block.x - 12 / width);
    if (x < block.x) {
        updatePageAt(pageIndex.value, { blocks: blocks.value.map((item, i) => i === activeBlock.value ? { ...item, x } : item) });
        await nextTick();
        activeInput()?.focus();
    }
    return true;
}
async function beginTyping() {
    if (!props.typing || !canvas.value) return;
    finishStroke();
    const surface = pageSurface();
    const rect = surface.getBoundingClientRect();
    const { width, height } = paperSize();
    const occupied = Math.max(visibleArea().offset - surface.offsetTop, workingBottom(rect, height));
    const line = Math.ceil((occupied + (occupied ? 5 : 0)) / ruleHeight);
    await placeLine(viewport.value.scrollLeft / width + 0.03, line, height);
}
async function placeLine(x, line, height) {
    const rows = Math.ceil((line * ruleHeight + 64) / height);
    if (rows > extent.value[1] || blocks.value.filter(block => block.value).length >= 20) {
        if (pageIndex.value >= pageLayout.value.length - 1) {
            activeBlock.value = -1;
            message.value = 'Page limit reached.';
            offerPage.value = true;
            return;
        }
        await changePage(pageIndex.value + 1, false);
        await beginTyping();
        return;
    }
    await placeBlock([x, line * ruleHeight / height]);
}
function workingBottom(rect, height) {
    const ink = Math.max(0, ...strokes.value.flatMap(stroke => stroke.map(point => point[1] * height)));
    const elements = pageSurface().querySelectorAll('.typed-block');
    const text = blocks.value.reduce((bottom, block, index) => block.value && elements[index]
        ? Math.max(bottom, elements[index].getBoundingClientRect().bottom - rect.top)
        : bottom, 0);
    return Math.max(ink, text);
}
function activeBounds() {
    const bounds = activeInput()?.activeBounds();
    if (!bounds || !viewport.value) return bounds;
    const rect = viewport.value.getBoundingClientRect();
    const vertical = bounds.bottom > rect.bottom - 8 ? bounds.bottom - rect.bottom + 8 : Math.min(0, bounds.top - rect.top);
    const horizontal = bounds.right > rect.right - 8 ? bounds.right - rect.right + 8 : Math.min(0, bounds.left - rect.left);
    if (vertical || horizontal) viewport.value.scrollBy(horizontal, documentScrolling.value ? 0 : vertical);
    return activeInput()?.activeBounds();
}
defineExpose({ beginTyping, activeInput, activeBounds, backspaceIndent, newLine });
function publishStroke() {
    frame = null;
    if (pointer === null) return;
    const last = erasing.value ? undefined : { page: pageIndex.value, y: Math.max(...activeStroke.map(point => point[1])), block: null };
    updatePageAt(pageIndex.value, { strokes: erasing.value ? baseStrokes : [...baseStrokes, [...activeStroke]] }, last);
    redraw();
}
function position(event) {
    const rect = pageSurface().getBoundingClientRect();
    const visible = viewport.value.getBoundingClientRect();
    const { width, height } = paperSize();
    const x = (Math.max(visible.left, Math.min(visible.right, event.clientX)) - rect.left) / width;
    const y = (Math.max(visible.top, Math.min(visible.bottom, event.clientY)) - rect.top) / height;
    return [x, y].map((value, axis) => Math.round(Math.max(0, Math.min(extent.value[axis], value)) * 10000) / 10000);
}
function startStroke(event) {
    if (!writing.value || props.readOnly || !props.available || pointer !== null || !event.isPrimary
        || (event.pointerType === 'mouse' && event.button !== 0)) return;
    const targetPage = document.elementsFromPoint(event.clientX, event.clientY)
        .find(element => element.parentElement === viewport.value && element.classList.contains('page-surface'));
    if (!targetPage) return;
    selectPage(Number(targetPage.dataset.page));
    if (props.typing) {
        event.preventDefault();
        placeBlock(position(event));
        return;
    }
    const count = strokes.value.reduce((sum, stroke) => sum + stroke.length, 0);
    if (!erasing.value && (strokes.value.length >= 200 || count >= 5000)) {
        message.value = 'This page is full. Add a page or erase some writing.';
        offerPage.value = true;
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
    offerPage.value = false;
    canvas.value.setPointerCapture(pointer);
    if (erasing.value) eraseAt(eraserPoint);
    else publishStroke();
}
function eraseAt(point) {
    const rect = paperSize();
    const remaining = eraseInk(baseStrokes, point, rect.width, rect.height);
    if (remaining.length > 200 || remaining.some(stroke => stroke.length > 500)
        || remaining.reduce((total, stroke) => total + stroke.length, 0) > 5000) {
        message.value = 'This page has too many ink fragments. Undo or continue on a new page.';
        offerPage.value = true;
        return;
    }
    if (JSON.stringify(remaining) === JSON.stringify(baseStrokes)) return;
    baseStrokes = remaining;
    publishStroke();
}
function eraseBetween(point) {
    const rect = paperSize();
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
    const rect = paperSize();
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
    if (!erasing.value) extendAtEdge();
}
function move(axis, value, extend) {
    finishStroke();
    viewport.value?.scrollTo({ [axis]: value });
    if (extend) extendAtEdge();
}
function extendAtEdge() {
    if (!viewport.value || !writing.value) return;
    const { scrollLeft, scrollWidth, clientWidth } = viewport.value;
    extraColumns.value = growWorkingExtent(extent.value[0], 0, scrollWidth - clientWidth - scrollLeft, clientWidth);
}
function measureViewport() {
    if (!viewport.value) return;
    const { scrollLeft, scrollTop, scrollWidth, scrollHeight, clientWidth, clientHeight } = viewport.value;
    scroll.value = { x: scrollLeft, y: scrollTop, width: clientWidth, height: clientHeight,
        maxX: scrollWidth - clientWidth, maxY: scrollHeight - clientHeight };
    redraw();
}
function onScroll() {
    if (!viewport.value) return;
    measureViewport();
    if (pointer !== null || !visiblePages.value.length || (documentScrolling.value && props.finalAnswerOpen)) return;
    const surfaces = [...viewport.value.querySelectorAll('.page-surface')];
    const offset = visibleArea().offset;
    const index = surfaces.findLastIndex(page => page.offsetTop <= offset + 1);
    // A direct jump to the end should reach the final answer. Entering a blank
    // preview by drawing or by the page buttons can still create the next sheet.
    if (documentScrolling.value && index >= pageCount.value
        && window.scrollY + document.documentElement.clientHeight >= document.documentElement.scrollHeight - 2) return;
    if (index >= 0 && (index !== topPage || !visiblePages.value.includes(pageIndex.value))) selectPage(index);
    topPage = index;
}
let scrollFrame;
function onDocumentScroll() {
    if (!documentScrolling.value || scrollFrame) return;
    scrollFrame = requestAnimationFrame(() => {
        scrollFrame = null;
        onScroll();
    });
}
onMounted(() => {
    window.addEventListener('scroll', onDocumentScroll, { passive: true });
    window.addEventListener('resize', onDocumentScroll);
});
watch(() => props.keyboardHeight, onDocumentScroll);
function undo() {
    finishStroke();
    updatePageAt(pageIndex.value, { strokes: history.value.length ? history.value.at(-1) : strokes.value.slice(0, -1) });
    histories.value[pageIndex.value] = history.value.slice(0, -1);
    message.value = '';
    offerPage.value = false;
}
watch(viewport, element => {
    observer?.disconnect();
    if (!element) return;
    observer = new ResizeObserver(measureViewport);
    observer.observe(element);
    measureViewport();
}, { flush: 'post' });
watch(pageLayout, () => {
    if (pageIndex.value >= pageLayout.value.length) selectPage(pageLayout.value.length - 1);
    measureViewport();
}, { flush: 'post' });
watch(() => props.typing, value => { if (value) finishStroke(); });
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
    cancelAnimationFrame(scrollFrame);
    window.removeEventListener('scroll', onDocumentScroll);
    window.removeEventListener('resize', onDocumentScroll);
});
</script>

<style scoped>
.handwriting-pad{display:grid;gap:8px;min-width:0;color:#183b59}
.active-pad{display:contents}
.ink-tools{position:sticky;top:0;z-index:125;display:grid;grid-template-columns:repeat(4,minmax(0,1fr)) auto;align-items:stretch;gap:3px;padding:5px;background:#e8eff7;border-bottom:1px solid #b9cadd;box-shadow:0 3px 8px #183b5914;border-radius:10px 10px 0 0}
.ink-tools button,.ink-tools :deep(button){display:flex;flex-direction:column;align-items:center;justify-content:center;gap:2px;min-width:0;min-height:50px;padding:4px 1px;font:600 11px/1.1 system-ui;border:1px solid #bac4d2;border-radius:8px;background:#fff;color:#183b59;cursor:pointer;touch-action:manipulation}
.ink-tools svg,.ink-tools :deep(svg){width:19px;height:19px;flex:none}
.ink-tools .page-tool{background:#f4f7fa;border-color:#b6c6d6;color:#244f73}
.page-tools{display:grid;grid-template-columns:repeat(3,minmax(44px,1fr));gap:3px}
@media (max-width: 375px) {
    .ink-tools{grid-template-columns:repeat(4,minmax(0,1fr));padding:3px;gap:3px}
    .page-tools{grid-column:1/-1}
    .ink-tools .page-tools button{flex-direction:row;min-height:44px;height:44px}
}
@media (max-width: 375px) and (max-height: 650px) {
    :global(body:has(.answer-keyboard.docked) .answer-workspace:has(.working-question.is-pinned) .ink-tools .page-tools) {
        display: none;
    }
}
.ink-tools button:disabled{opacity:.45;cursor:default}
.ink-tools button:focus-visible{outline:3px solid #3975bc;outline-offset:2px}
.pad-workspace{--paper-height:clamp(420px,72svh,720px);min-width:0;background:#e8eff7}
.pad-workspace.with-scrollbars{display:grid;grid-template-columns:minmax(0,1fr) 44px;grid-template-rows:auto 44px;--app-scroll-track:#d4dfee;--app-scroll-thumb:#617ca9;--app-scroll-active:#345d91}
.pad-workspace.shared-vertical .pad-viewport{grid-column:1 / -1;height:auto;overflow-x:auto;overflow-y:hidden}
.pad-workspace.shared-vertical .pad-horizontal{position:sticky;bottom:var(--keypad-height);z-index:5;background:#e8eff7}
.pad-viewport{position:relative;min-width:0;height:var(--paper-height);overflow:hidden;overflow-anchor:none;scroll-margin-top:64px}
.with-scrollbars .pad-viewport{height:min(var(--paper-height),max(96px,calc(100dvh - var(--keypad-height) - 110px)));overflow:auto;scrollbar-width:none}
.with-scrollbars .pad-viewport::-webkit-scrollbar{display:none}
.pad-vertical{grid-area:1 / 2}
.pad-horizontal{grid-area:2 / 1 / 3 / -1}
.add-page svg{width:22px;height:22px}
.add-page:disabled{opacity:.45;cursor:default}
.ink-message:not(.sr-only){padding:6px 10px;background:#e8eff7;color:#183b59;font-size:14px}
.page-surface{position:relative;width:calc(100% * var(--columns));height:calc(var(--paper-height) * var(--rows));overflow:clip;background:repeating-linear-gradient(to bottom,#fff 0,#fff 39px,#e7eff7 39px,#e7eff7 40px)}
.page-surface + .page-surface{margin-top:12px}
.typed-block{position:absolute;width:max-content;min-width:18px;z-index:2;overflow:auto;pointer-events:none}
.typing-mode .typed-block{pointer-events:auto}
.typed-block :deep(.maths-entry),.inline-final :deep(.maths-entry){border:0!important;border-radius:0;background:transparent!important;box-shadow:none!important;outline:0!important}
.typed-block :deep(math-field){min-width:18px;width:auto;max-width:100%;min-height:28px;font-size:23px;line-height:1.5;padding:2px 3px;background:transparent;border-radius:0;outline:none!important;box-shadow:none!important}
canvas{position:absolute;inset:0 auto auto 0;z-index:1;display:block;width:100%;height:100%;touch-action:pan-x pan-y}
canvas.typing-mode{touch-action:none;cursor:text}
canvas.writing{touch-action:none;cursor:crosshair}
canvas.erasing{cursor:cell}
.ink-tools button[aria-pressed=true]{background:#dceafa;border-color:#729ac0;font-weight:700}
.ink-message.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}
.ink-pages{display:flex;align-items:center;gap:5px;padding:5px 8px;background:#f5f8fa;border-bottom:1px solid #dce4eb;font-size:13px;font-weight:600}
.ink-pages button{display:flex;align-items:center;justify-content:center;gap:4px;min-height:44px;min-width:44px;padding:5px 8px;background:white;color:#244f73;border:1px solid #bac4d2;border-radius:8px;font:inherit}
.ink-pages button:disabled{opacity:.45}
.ink-pages svg{width:18px;height:18px}
</style>
