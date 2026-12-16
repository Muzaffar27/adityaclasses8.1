<template>
    <section ref="editor" @keydown.esc="closeKeyboard" class="answer-editor" :aria-label="`Answer for question ${number}`">
        <div class="response-sheet">
            <div class="response-parts" role="tablist" aria-label="Response section">
                <button :id="`working-tab-${number}`" type="button" role="tab" :aria-selected="field === 'working'" :aria-controls="`working-panel-${number}`" :tabindex="field === 'working' ? 0 : -1" @click="selectPart('working')" @keydown.left.prevent="switchPart($event)" @keydown.right.prevent="switchPart($event)">Working</button>
                <button :id="`answer-tab-${number}`" type="button" role="tab" :aria-selected="field === 'answer'" :aria-controls="`answer-panel-${number}`" :tabindex="field === 'answer' ? 0 : -1" @click="selectPart('answer')" @keydown.left.prevent="switchPart($event)" @keydown.right.prevent="switchPart($event)">Final answer</button>
            </div>
            <div v-if="!readOnly && field === 'working'" class="entry-method" role="group" aria-label="Entry method">
                <button type="button" :aria-pressed="mode === 'keypad'" @click="selectMode('keypad')">Keypad</button>
                <button v-if="handwritingAvailable" type="button" :aria-pressed="mode === 'handwrite'" @click="selectMode('handwrite')">Handwrite</button>
            </div>
            <div v-for="part in parts" v-show="field === part.name" :id="`${part.name}-panel-${number}`" :key="part.name" class="response-body" role="tabpanel" :aria-labelledby="`${part.name}-tab-${number}`">
                <MathsEntryField v-if="!readOnly || modelValue[part.name] || !modelValue[`${part.name}_ink`]?.strokes?.length"
                    v-show="mode === 'keypad' || readOnly || modelValue[part.name]"
                    :ref="element => inputs[part.name] = element" :model-value="modelValue[part.name]"
                    :label="`Question ${number} ${part.label}`" :maximum="part.maximum" :read-only="readOnly || mode === 'handwrite'"
                    @update:model-value="typed(part.name, $event)" @activate="activate(part.name); keepFieldVisible()" @limit="limitReached = $event" />
                <p v-if="!readOnly && field === part.name && mode === 'keypad'" class="entry-hint">{{ hasSlots ? 'Fill every box. Tap Next to move to an empty box.' : 'Tap where you want to write, or use ← and →.' }}</p>
                <p v-if="part.name === 'answer' && modelValue.answer_ink?.strokes?.length" class="entry-hint">{{ readOnly ? 'Earlier handwritten response' : 'Earlier handwriting. Enter your final answer using the maths keypad.' }}</p>
                <HandwritingPad :model-value="modelValue[`${part.name}_ink`]" :label="`Question ${number} ${part.label}`"
                    :available="handwritingAvailable && part.name === 'working'" :active="mode === 'handwrite' && field === part.name && part.name === 'working'" :read-only="readOnly || part.name === 'answer'"
                    @update:model-value="typed(`${part.name}_ink`, $event)" @writing="closeKeyboard" />
            </div>
        </div>
        <Teleport to="body" :disabled="!docked">
            <div v-if="opened && docked" :style="{ height: panelHeight + 'px' }" aria-hidden="true"></div>
            <div v-if="opened && !readOnly" ref="panel" class="answer-keyboard" :class="{ docked }"
                 role="region" aria-label="Maths keypad" @keydown.esc.prevent="closeKeyboard">
                <div class="keyboard-header">
                    <strong v-if="pageCount === 1">Q{{ number }} · {{ field === 'answer' ? 'Final answer' : 'Working' }}</strong>
                    <div v-else class="key-pages">
                        <button type="button" aria-label="Previous keys" :disabled="slice === 0" @pointerdown.prevent @click="slice--">‹</button>
                        <span aria-live="polite">{{ slice + 1 }}/{{ pageCount }}</span>
                        <button type="button" aria-label="Next keys" :disabled="slice + 1 === pageCount" @pointerdown.prevent @click="slice++">›</button>
                    </div>
                    <button v-if="field === 'working'" type="button" aria-label="New working line" @pointerdown.prevent @click="insert('\n')">↵ Line</button>
                    <button type="button" class="done-key" @click="closeKeyboard">Done</button>
                </div>
                <div class="keyboard-tabs" role="group" aria-label="Choose keypad keys">
                    <button v-for="tab in tabs" :key="tab" type="button" :aria-pressed="page === tab || (tab === 'Vars' && page === 'ABC')"
                            @pointerdown.prevent @click="selectPage(tab)">{{ tab === 'Vars' && page === 'ABC' ? '‹ Vars' : tab }}</button>
                </div>
                <div ref="grid" class="maths-keypad" :class="{ functions: page === 'Trig' || page === 'More' }" :style="{ '--columns': columns }">
                    <button v-for="key in visibleKeys" :key="key.name" type="button" :aria-label="key.name" @pointerdown.prevent @click="insert(key.value)">
                        <span v-if="key.label === 'Power'" class="power-icon" aria-hidden="true">x<sup>□</sup></span><span v-else-if="key.label === 'Fraction'" class="fraction-icon" aria-hidden="true"><span>□</span><span>□</span></span><span v-else>{{ key.symbol }}</span><small v-if="key.label">{{ key.label }}</small>
                    </button>
                </div>
                <div class="keyboard-footer">
                    <button type="button" aria-label="Space" @pointerdown.prevent @click="insert(' ')">Space</button>
                    <button type="button" aria-label="Left" @pointerdown.prevent @click="navigate('moveToPreviousChar')">←</button>
                    <button type="button" aria-label="Right" @pointerdown.prevent @click="navigate('moveToNextChar')">→</button>
                    <button v-if="hasSlots" type="button" aria-label="Next slot" @pointerdown.prevent @click="navigate('moveToNextPlaceholder')">Next</button>
                    <button type="button" aria-label="Delete previous character" @pointerdown.prevent @click="insert('backspace')">⌫</button>
                </div>
            </div>
        </Teleport>
        <p v-if="limitReached && !readOnly" class="error" role="alert">This field has reached its length limit.</p>
    </section>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { keyGroups } from '../../utils/mathsKeypad.mjs';

import MathsEntryField from './MathsEntryField.vue';
import HandwritingPad from './HandwritingPad.vue';

const props = defineProps({ modelValue: { type: Object, required: true }, number: { type: Number, required: true }, readOnly: Boolean, handwritingAvailable: Boolean });
const emit = defineEmits(['update:modelValue']);
const field = ref('answer');
const workingMode = ref(props.modelValue.working_ink?.strokes?.length ? 'handwrite' : 'keypad');
const mode = computed(() => field.value === 'answer' ? 'keypad' : workingMode.value);
const parts = [
    { name: 'answer', label: 'final answer', maximum: 1000 },
    { name: 'working', label: 'working', maximum: 8000 },
];
const inputs = { answer: null, working: null };
const limitReached = ref(false);
const opened = ref(false);
const page = ref('123');
const editor = ref(null), panel = ref(null), grid = ref(null);
const media = window.matchMedia('(max-width: 640px), (max-height: 480px)');
const mobile = ref(media.matches);
const tabs = ['123', 'Maths', 'Vars', 'Trig', 'More'];
const slice = ref(0), gridWidth = ref(320), panelHeight = ref(0);
const viewportHeight = ref(window.visualViewport?.height ?? window.innerHeight);
// During pinch zoom the fixed layout viewport can extend beyond the visible screen.
const zoomed = ref((window.visualViewport?.scale ?? 1) > 1.01);
const docked = computed(() => mobile.value && !zoomed.value && viewportHeight.value >= panelHeight.value + 94);
const hasSlots = computed(() => props.modelValue[field.value]?.includes('\\placeholder'));
const columns = computed(() => {
    const max = page.value === 'More' ? 4 : page.value === 'Trig' ? 5 : 6;
    const target = page.value === 'More' ? 60 : page.value === 'Trig' ? 54 : 44;
    return Math.max(1, Math.min(max, Math.floor((gridWidth.value + 4) / (target + 4))));
});
const capacity = computed(() => columns.value * 2);
const pageCount = computed(() => Math.ceil(keyGroups[page.value].length / capacity.value));
const visibleKeys = computed(() => keyGroups[page.value].slice(slice.value * capacity.value, (slice.value + 1) * capacity.value));
watch(capacity, () => { slice.value = 0; });
function selectPage(tab) {
    page.value = tab;
    slice.value = 0;
}

function typed(name, value) {
    if (!props.readOnly && name !== 'answer_ink') emit('update:modelValue', { ...props.modelValue, [name]: value });
}

let frame;
function keepFieldVisible() {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        if (!opened.value || !panel.value || zoomed.value) return;
        const bounds = inputs[field.value]?.activeBounds();
        if (!bounds) return;
        const bottom = docked.value ? panel.value.getBoundingClientRect().top : viewportHeight.value;
        const delta = bounds.bottom > bottom - 12 ? bounds.bottom - bottom + 12 : Math.min(0, bounds.top - 12);
        if (Math.abs(delta) > 1) window.scrollBy({ top: delta, behavior: 'instant' });
    });
}
function measure() {
    if (!panel.value || !grid.value) return;
    gridWidth.value = grid.value.clientWidth;
    panelHeight.value = Math.ceil(panel.value.getBoundingClientRect().height);
    keepFieldVisible();
}
// Defer reactive grid changes until after the current resize delivery.
let measurement;
const observer = new ResizeObserver(() => {
    cancelAnimationFrame(measurement);
    measurement = requestAnimationFrame(measure);
});
watch(panel, element => {
    observer.disconnect();
    if (element) {
        observer.observe(element);
        observer.observe(editor.value);
        measure();
    }
}, { flush: 'post' });

async function focusAnswer() {
    selectPart('answer');
    await nextTick();
    activate('answer');
    inputs.answer?.focus();
    if (hasSlots.value) navigate('moveToNextPlaceholder');
    keepFieldVisible();
}
defineExpose({ focusAnswer });
function activate(name) {
    field.value = name;
    if (props.readOnly || mode.value !== 'keypad') return;
    opened.value = true;
}
function closeKeyboard() { opened.value = false; }
function selectPart(name) {
    field.value = name;
    limitReached.value = false;
    if (opened.value) keepFieldVisible();
}
async function switchPart(event) {
    const tabs = event.currentTarget.parentElement;
    selectPart(field.value === 'answer' ? 'working' : 'answer');
    await nextTick();
    tabs.querySelector('[aria-selected="true"]')?.focus();
}
function selectMode(value) {
    if (field.value !== 'working') return;
    workingMode.value = value;
    limitReached.value = false;
    closeKeyboard();
}
function insert(key) {
    if (props.readOnly) return;
    if (key === 'letters') return selectPage('ABC');
    inputs[field.value]?.insert(key);
    if (key === '/' || key === '^') selectPage('123');
    keepFieldVisible();
}
function navigate(command) {
    const input = inputs[field.value];
    input?.navigate(command);
    keepFieldVisible();
}
function outsidePress(event) {
    const path = event.composedPath();
    if (!path.includes(editor.value) && !path.includes(panel.value)) closeKeyboard();
}
function resized() {
    mobile.value = media.matches;
    zoomed.value = (window.visualViewport?.scale ?? 1) > 1.01;
    viewportHeight.value = window.visualViewport?.height ?? window.innerHeight;
    if (opened.value) keepFieldVisible();
}
watch(() => props.readOnly, value => { if (value) closeKeyboard(); });
onMounted(() => {
    // Close the previous keypad before a submit click can open another question.
    document.addEventListener('click', outsidePress, true);
    window.addEventListener('resize', resized);
    window.visualViewport?.addEventListener('resize', resized);
});
onUnmounted(() => {
    document.removeEventListener('click', outsidePress, true);
    window.removeEventListener('resize', resized);
    window.visualViewport?.removeEventListener('resize', resized);
    observer.disconnect();
    cancelAnimationFrame(measurement);
    cancelAnimationFrame(frame);
});
</script>

<style scoped>
.answer-editor{display:grid;gap:10px;margin-top:20px;min-width:0;color:#172a44}
.response-sheet{overflow:hidden;border:1px solid #c7d4df;border-radius:10px;background:#fffefa;box-shadow:0 2px 5px #183b5908}
.response-parts{display:flex;border-bottom:1px solid #dce4eb;padding:0 12px;gap:16px;background:#f5f8fa}
.answer-editor .response-parts button{border:0;border-radius:0;padding:12px 4px;background:transparent;font-size:14px;color:#617083;border-bottom:2px solid transparent}
.answer-editor .response-parts button[aria-selected=true]{color:#183b59;border-bottom-color:#244f73;font-weight:700}
.entry-method{display:flex;gap:4px;padding:10px 14px;border-bottom:1px solid #e1e9ef}
.answer-editor .entry-method button{min-height:44px;padding:7px 14px;font-size:13px;border-color:transparent;background:transparent;color:#617083}
.answer-editor .entry-method button[aria-pressed=true]{background:#e7eef4;color:#183b59;border-color:#d2dfe9;font-weight:650}
.response-body{padding:14px;min-width:0}
.response-body :deep(.maths-entry),.response-body :deep(.maths-entry:focus-within){border:0;box-shadow:none;border-radius:0;background:transparent}
.response-body :deep(math-field){min-height:110px;border-radius:0;background:transparent;padding:12px 4px}
.answer-editor button,.answer-keyboard button{font:inherit;min-height:44px;padding:8px;border:1px solid #bac4d2;border-radius:8px;background:white;color:#172b45;cursor:pointer}
.answer-editor button:focus-visible,.answer-keyboard button:focus-visible{outline:3px solid #2563eb;outline-offset:2px}

.answer-keyboard{box-sizing:border-box;width:100%;max-width:620px;margin:auto;padding:8px;background:#edf2f9;border:1px solid #c1cede;border-radius:12px;font-family:system-ui;min-width:0;color:#172a44;container-type:inline-size}
.answer-keyboard button{min-width:44px;touch-action:manipulation;padding:4px;line-height:1.15}
.answer-keyboard button:active{background:#d0e4fb}
.answer-keyboard button:focus-visible{outline-offset:-3px}
@media (hover:hover){.answer-keyboard button:hover:not([aria-pressed=true]){background:#e1edff;color:#123b72}}
.keyboard-header,.key-pages,.keyboard-tabs,.keyboard-footer{display:flex;align-items:center;gap:4px;flex-wrap:wrap}
.keyboard-header{margin-bottom:4px}
.keyboard-header strong,.key-pages{color:#233f60;font-size:13px;margin-right:auto}
.key-pages button{font-size:22px}
.keyboard-header button{font-weight:650;font-size:14px}
.keyboard-header .done-key{color:#184f91;padding-inline:10px}
.keyboard-tabs{margin-bottom:5px}
.keyboard-tabs button{flex:1 0 48px;font-size:14px;font-weight:600;background:transparent;border-color:transparent;color:#405670}
.answer-keyboard .keyboard-tabs button[aria-pressed=true]{background:#254f86;color:white;box-shadow:inset 0 -3px #153961}
.maths-keypad{display:grid;grid-template-columns:repeat(var(--columns),minmax(0,1fr));grid-template-rows:repeat(2,minmax(50px,auto));gap:4px}
.maths-keypad button{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2px;box-shadow:0 1px 1px #10224a14}
.maths-keypad span{font-size:21px;font-weight:600;line-height:1.1}
.maths-keypad.functions span{font:600 18px/1.15 Georgia,serif}
.maths-keypad .power-icon{display:inline-flex;align-items:center;gap:2px;font-family:Georgia,serif;font-style:italic}.maths-keypad .power-icon sup{font:14px/1 system-ui;align-self:flex-start;color:#356ba2;background:#e6f0fb;border-radius:3px;padding:1px 2px}
.maths-keypad .fraction-icon{display:inline-flex;flex-direction:column;line-height:1;width:22px}
.maths-keypad .fraction-icon span{font:12px/13px system-ui;color:#356ba2;background:#e6f0fb;border-radius:3px;margin:1px 2px}
.maths-keypad .fraction-icon{position:relative;gap:3px}.maths-keypad .fraction-icon::after{content:"";position:absolute;left:0;right:0;top:50%;border-top:1.5px solid #356ba2}
.maths-keypad small{font-size:10px;line-height:1.3}
.keyboard-footer{margin-top:5px}
.keyboard-footer button{flex:1 0 44px;font-size:20px;background:#dfe9f5;border-color:#c8d6e8}
.keyboard-footer button:first-child,.keyboard-footer button[aria-label="Next slot"]{flex-grow:1.35;font-size:14px;font-weight:600}
.keyboard-footer button[aria-label="Next slot"]{color:#184f91;background:white}
.entry-hint{font-size:12px;line-height:1.5;color:#526479;margin:8px 0}
.error{color:#8c2430;font-size:13px;margin:6px 0}
/* Override the framework's 300px document minimum only on answer screens. */
:global(html:has(.answer-editor)){min-width:0}
/* Let the site header scroll away so it cannot cover the caret on short screens. */
:global(body:has(.answer-keyboard) .smooth-header){position:relative}
.answer-keyboard.docked{position:fixed;z-index:1100;bottom:0;left:0;right:0;max-width:none;border-radius:14px 14px 0 0;box-shadow:0 -5px 24px #172a4426}
@media(max-width:640px),(max-height:480px){
    .answer-keyboard{padding:8px max(8px,env(safe-area-inset-right)) max(8px,env(safe-area-inset-bottom)) max(8px,env(safe-area-inset-left))}
    .answer-keyboard>div{max-width:620px;margin-inline:auto}
    .response-body :deep(math-field){min-height:84px}
}
@media(max-height:480px){
    .answer-keyboard{padding-top:3px;padding-bottom:max(3px,env(safe-area-inset-bottom))}
    .answer-keyboard .maths-keypad{grid-template-rows:repeat(2,minmax(44px,auto))}
    .keyboard-tabs,.keyboard-header{margin-bottom:3px}
    .keyboard-footer{margin-top:3px}
    .response-body :deep(math-field){min-height:54px;padding-block:4px}
}
@media(max-height:480px) and (min-width:500px){
    .answer-keyboard{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:3px 8px;justify-content:center}
    .answer-keyboard>div{width:100%;margin-block:0}
    .keyboard-header{grid-column:2;grid-row:1;justify-content:flex-end}
    .keyboard-header strong{display:none}
    .keyboard-tabs{grid-column:1;grid-row:1}
    .maths-keypad,.keyboard-footer{grid-column:1/-1}
}
@container (max-width:285px){
    .keyboard-tabs button{font-size:12px;flex-basis:44px;padding-inline:1px}
    .keyboard-footer button:first-child{font-size:12px}
    .maths-keypad small{font-size:9px}
}
</style>
