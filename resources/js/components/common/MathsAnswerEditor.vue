<template>
    <section ref="editor" @keydown.esc="closeKeyboard" class="answer-editor" :class="{ 'is-editable': !readOnly }" :aria-label="`Answer for question ${number}`">
        <div class="response-sheet" :style="{ paddingBottom: opened ? panelHeight + 'px' : undefined }">
            <HandwritingPad ref="pad" :model-value="modelValue.working_ink" :label="'Question ' + number + ' working'"
                :available="handwritingAvailable" :active="handwritingAvailable" :read-only="readOnly"
                :typing="typingMode && handwritingAvailable" :keyboard-open="opened && field === 'working'" :legacy-working="handwritingAvailable || readOnly ? modelValue.working : ''"
                :keyboard-height="opened ? panelHeight : 0" :shared-vertical="handwritingAvailable && !readOnly"
                :final-answer-open="opened && field === 'answer'"
                @update:model-value="updateWorkspace" @pen="selectPen" @block-selected="activateWorkingAtCursor" @limit="limitReached = $event">
                <template #tools>
                    <button type="button" class="keyboard-toggle" aria-label="Keyboard" :aria-pressed="typingMode" :aria-expanded="opened && field === 'working'" @click="toggleKeyboard"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M6 9h1m3 0h1m3 0h1m3 0h1M6 12h1m3 0h1m3 0h1m3 0h1M7 15h10" stroke-linecap="round"/></svg><span>{{ $slots['paper-actions'] ? 'Keys' : 'Keyboard' }}</span></button>
                </template>
                <template v-if="$slots['paper-actions']" #paper-actions>
                    <slot name="paper-actions" />
                </template>
                <template #working>
                    <div v-if="!handwritingAvailable && !readOnly" class="pad-working" :class="{ 'typing-working': opened && field === 'working' }">
                        <label>Typed working</label>
                        <MathsEntryField :ref="element => inputs.working = element" :model-value="modelValue.working"
                            :label="'Question ' + number + ' working'" :maximum="8000" :read-only="readOnly" multiline
                            @update:model-value="typed('working', $event)" @activate="openKeyboard('working')" @limit="limitReached = $event" />
                    </div>
                </template>
            </HandwritingPad>
            <div v-if="!readOnly && !handwritingAvailable" class="standalone-tools">
                <button type="button" :aria-expanded="opened" @click="toggleKeyboard">Keyboard</button>
                <slot name="paper-actions" />
            </div>
            <div ref="answerBody" class="response-body" :class="{ 'selected-field': opened && field === 'answer' }">
                <div class="response-label">Final answer <button v-if="!readOnly" type="button" class="question-return" @click="viewQuestion">View question</button></div>
                <GraphSketchInput v-if="graphConfig" :model-value="modelValue.answer" :config="graphConfig" :read-only="readOnly"
                    @pointerdown="closeKeyboard" @focusin="closeKeyboard" @update:model-value="typed('answer', $event)" />
                <template v-else-if="answerInput">
                    <p class="structured-help" v-if="!readOnly">{{ answerInputHelp }}</p>
                    <details v-if="!readOnly && answerInputLayout" class="structured-layout">
                        <summary>Answer layout</summary>
                        <pre>{{ answerInputLayout }}</pre>
                    </details>
                    <textarea ref="plainAnswer" class="structured-answer" :value="modelValue.answer" :aria-label="'Question ' + number + ' final answer'"
                        :readonly="readOnly" rows="5" maxlength="1000" @focus="closeKeyboard" @input="typed('answer', $event.target.value)" />
                </template>
                <MathsEntryField v-else :ref="element => inputs.answer = element" :model-value="modelValue.answer"
                    :label="'Question ' + number + ' final answer'" :maximum="1000" :read-only="readOnly"
                    @update:model-value="typed('answer', $event)" @activate="openKeyboard('answer')" @limit="limitReached = $event" />
                <HandwritingPad v-if="modelValue.answer_ink?.strokes?.length"
                    :model-value="modelValue.answer_ink" :label="'Question ' + number + ' earlier final answer'" read-only />
            </div>
        </div>
        <Teleport to="body">
            <TestPageScrollbar v-if="!readOnly" :keyboard-height="opened ? panelHeight : 0" />
            <div v-if="opened && !readOnly" ref="panel" class="answer-keyboard docked"
                 role="region" aria-label="Maths keypad" @keydown.esc.prevent="closeKeyboard">
                <div class="keyboard-header">
                    <strong>Q{{ number }} · {{ field === 'answer' ? 'Final answer' : 'Working' }}</strong>
                    <div v-if="pageCount > 1" class="key-pages">
                        <button type="button" aria-label="Previous keys" :disabled="slice === 0" @pointerdown.prevent @click="slice--">‹</button>
                        <span aria-live="polite">{{ slice + 1 }}/{{ pageCount }}</span>
                        <button type="button" aria-label="Next keys" :disabled="slice + 1 === pageCount" @pointerdown.prevent @click="slice++">›</button>
                    </div>
                    <button v-if="field === 'working'" type="button" class="final-shortcut" @click="openKeyboard('answer')">Final answer</button>
                </div>
                <div class="keyboard-tabs" role="group" aria-label="Choose keypad keys">
                    <button v-for="tab in tabs" :key="tab" type="button" :aria-pressed="page === tab || (tab === 'Vars' && page === 'ABC')"
                            @pointerdown.prevent @click="selectPage(tab)">{{ tab === 'Vars' && page === 'ABC' ? '‹ Vars' : tab }}</button>
                </div>
                <div ref="grid" class="maths-keypad" :class="{ functions: page === 'Trig' || page === 'More' }" :style="{ '--columns': columns }">
                    <button v-for="key in visibleKeys" :key="key.name" type="button" :aria-label="key.name" @pointerdown.prevent @click="insert(key.value)">
                        <span v-if="key.label === 'Power'" class="power-icon" aria-hidden="true">x<sup>□</sup></span><span v-else-if="key.value === 'mixed'" class="mixed-icon" aria-hidden="true"><span>□</span><span class="fraction-icon"><span>□</span><span>□</span></span></span><span v-else-if="key.label === 'Fraction'" class="fraction-icon" aria-hidden="true"><span>□</span><span>□</span></span><span v-else>{{ key.symbol }}</span><small v-if="key.label">{{ key.label }}</small>
                    </button>
                </div>
                <div v-if="page === '123'" class="quick-maths" role="group" aria-label="Common maths symbols">
                    <button v-for="key in quickMathsKeys" :key="key.name" type="button" :aria-label="key.name" @pointerdown.prevent @click="insert(key.value)">
                        <span v-if="key.value === 'mixed'" class="mixed-icon" aria-hidden="true"><span>□</span><span class="fraction-icon"><span>□</span><span>□</span></span></span>
                        <span v-else-if="key.label === 'Fraction'" class="fraction-icon" aria-hidden="true"><span>□</span><span>□</span></span>
                        <span v-else>{{ key.symbol }}</span>
                    </button>
                </div>
                <div class="keyboard-footer">
                    <button v-if="field === 'working'" type="button" class="line-key" aria-label="New working line" @pointerdown.prevent @click="insert('\n')">↵ Line</button>
                    <button type="button" aria-label="Space" @pointerdown.prevent @click="insert(' ')">Space</button>
                    <button type="button" aria-label="Left" @pointerdown.prevent @click="navigate('moveToPreviousChar')">←</button>
                    <button type="button" aria-label="Right" @pointerdown.prevent @click="navigate('moveToNextChar')">→</button>
                    <button type="button" class="repeat-backspace" aria-label="Delete previous character"
                        @pointerdown="backspaceRepeat.start($event, () => insert('backspace'))"
                        @pointerup="backspaceRepeat.stop" @pointercancel="backspaceRepeat.stop" @lostpointercapture="backspaceRepeat.stop"
                        @contextmenu.prevent @click="backspaceRepeat.click($event, () => insert('backspace'))">⌫</button>
                    <button type="button" class="done-key" aria-label="Close keyboard" title="Close keyboard" @click="closeKeyboard"><ChevronDownIcon /></button>
                </div>
            </div>
        </Teleport>
        <p v-if="limitReached && !readOnly" class="error" role="alert">This field has reached its length limit.</p>
    </section>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { ChevronDownIcon } from '@heroicons/vue/24/outline';
import { keyGroups, quickMathsKeys } from '../../utils/mathsKeypad.mjs';
import { usePressRepeat } from '../../composables/pressRepeat';

import MathsEntryField from './MathsEntryField.vue';
import HandwritingPad from './HandwritingPad.vue';
import GraphSketchInput from './GraphSketchInput.vue';
import TestPageScrollbar from './TestPageScrollbar.vue';

const props = defineProps({ modelValue: { type: Object, required: true }, number: { type: Number, required: true }, readOnly: Boolean, handwritingAvailable: Boolean, graphConfig: Object, answerInput: String });
const emit = defineEmits(['update:modelValue']);
const field = ref('working');
const inputs = { answer: null, working: null };
const limitReached = ref(false);
const opened = ref(false);
const typingMode = ref(false);
const backspaceRepeat = usePressRepeat(65);
const page = ref('123');
const editor = ref(null), panel = ref(null), grid = ref(null), answerBody = ref(null), pad = ref(null);
const plainAnswer = ref(null);
const answerInputHelp = computed(() => ({
    spinner_table: 'Enter the five rows in the requested order, separated by semicolons or new lines, followed by (ii)(a) and (b).',
    cosine_readings: 'Label each part, including any subparts, and enter all requested values.',
    cubic_readings: 'Label (a) the equation and (b) the solution intervals.',
    gp_divergence: 'Label each part and include the reason for convergence or divergence.',
    trial_balance: 'Write Debit and Credit sections with every account name and amount, separated by semicolons. State the total on each side.',
    income_statement: 'Include revenue, inventory and purchases adjustments, cost of sales, gross profit, other income, each expense and profit. Label the amounts and totals.',
    financial_position: 'Use Non-current assets, Current assets, Capital, Non-current loan (if applicable) and Current liabilities sections. Include the totals.',
    cash_account: 'Use Debit and Credit sections with the date, account and amount for each entry. Include the total and balance brought down.',
    three_column_cash_book: 'Use debit and credit sections with dates, accounts, cash, bank and discount amounts. Include the balances brought down and any requested purchases journal.',
    reviewed_short_answer: 'Write your complete answer in words.',
    verified_proof: 'Write the complete chain of equations, including the intermediate steps.',
    progression_proof: 'Label all parts and write the complete sum derivation and the requested values.',
}[props.answerInput] || 'Include all requested parts.'));
const answerInputLayout = computed(() => ({
    spinner_table: '(i) row 1 values; row 2 values; row 3 values; row 4 values; row 5 values. (ii)(a) fraction; (b) fraction',
    trial_balance: 'Debit: account amount; account amount; … .\nCredit: account amount; account amount; … .\nTotal each amount.',
    income_statement: 'Revenue amount [less returns inwards amount = net sales amount].\nOpening inventory amount + purchases amount [− returns outwards amount] [+ carriage inwards amount] − closing inventory amount = cost of sales amount.\nGross profit amount. Add other income name amount = amount.\nExpenses: expense name amount; expense name amount; …; total amount.\nProfit for year amount.',
    financial_position: 'Non-current assets: name amount; …; total amount.\nCurrent assets: name amount; …; total amount.\nTotal assets amount. Capital amount + profit amount − drawings amount = closing equity amount.\n[Non-current loan amount.] Current liabilities: name amount; …; total amount.\nTotal equity and liabilities amount.',
    cash_account: 'Debit: Month day account amount; … .\nCredit: Month day account amount; … .\nTotal each amount. Month day balance b/d amount debit or credit.',
    three_column_cash_book: '[Purchases journal if requested.]\nCash book debit: Month day account cash amount, discount allowed amount; … .\nCredit: Month day account bank amount, discount received amount; … .\nMonth day balances b/d cash amount and bank amount; discount allowed total amount; discount received total amount.',
    verified_proof: 'First expression = intermediate expression = … = final expression',
}[props.answerInput] || ''));
const tabs = ['123', 'Maths', 'Vars', 'Trig', 'More'];
const slice = ref(0), gridWidth = ref(320), panelHeight = ref(0);
const hasSlots = computed(() => props.modelValue[field.value]?.includes('\\placeholder'));
const columns = computed(() => {
    const max = page.value === 'More' ? 4 : page.value === 'Trig' ? 5 : 6;
    const target = page.value === 'More' ? 60 : page.value === 'Trig' ? 54 : 44;
    return Math.max(1, Math.min(max, Math.floor((gridWidth.value + 3) / (target + 3))));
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

function updateWorkspace(value) {
    if (props.readOnly) return;
    const working = value.v >= 3
        ? value.pages.flatMap(page => page.blocks.map(block => block.value)).filter(Boolean).join('\n')
        : props.modelValue.working;
    emit('update:modelValue', { ...props.modelValue, working_ink: value, working });
}
function keepBlockVisible() {
    if (!opened.value || field.value !== 'working' || !panel.value) return;
    requestAnimationFrame(() => {
        const bounds = pad.value?.activeBounds();
        if (!bounds || !panel.value || field.value !== 'working') return;
        const top = panel.value.getBoundingClientRect().top;
        const toolbarBottom = editor.value?.querySelector('.ink-tools')?.getBoundingClientRect().bottom ?? 0;
        const lowerEdge = Math.max(75, toolbarBottom + 4);
        const delta = bounds.bottom > top - 12 ? bounds.bottom - top + 12 : Math.min(0, bounds.top - lowerEdge);
        if (Math.abs(delta) > 2) window.scrollBy({ top: delta, behavior: 'smooth' });
    });
}
function keepAnswerVisible() {
    if (!opened.value || field.value !== 'answer' || !panel.value || !answerBody.value) return;
    requestAnimationFrame(() => {
        if (!opened.value || field.value !== 'answer' || !panel.value || !answerBody.value) return;
        const bounds = answerBody.value.getBoundingClientRect();
        const top = panel.value.getBoundingClientRect().top;
        const delta = bounds.bottom > top - 12 ? bounds.bottom - top + 12 : Math.min(0, bounds.top - 75);
        if (Math.abs(delta) > 2) window.scrollBy({ top: delta, behavior: 'instant' });
    });
}
function measure() {
    if (grid.value) gridWidth.value = grid.value.clientWidth;
    if (panel.value) panelHeight.value = Math.ceil(panel.value.getBoundingClientRect().height);
}
function alignWorkingPad() {
    if (!opened.value || field.value !== 'working' || !panel.value) return;
    if (editor.value?.querySelector('.shared-vertical')) {
        keepBlockVisible();
        return;
    }
    const tools = editor.value?.querySelector('.ink-tools');
    if (!tools) return;
    const pinned = editor.value.closest('article')?.querySelector('.working-question.is-pinned');
    const writingArea = editor.value.querySelector('.pad-viewport');
    if (pinned && writingArea && window.innerWidth < 1100) {
        // Align the actual canvas beneath the two sticky controls.
        requestAnimationFrame(() => {
            if (!opened.value || field.value !== 'working') return;
            const top = pinned.offsetHeight + tools.offsetHeight;
            window.scrollBy({ top: writingArea.getBoundingClientRect().top - top, behavior: 'instant' });
        });
        return;
    }
    const available = panel.value.getBoundingClientRect().top - tools.getBoundingClientRect().bottom;
    if (available < 160) tools.scrollIntoView({ block: 'start' });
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
        measure();
        nextTick(alignWorkingPad);
    }
}, { flush: 'post' });

async function focusAnswer() {
    if (props.graphConfig || props.answerInput) {
        closeKeyboard();
        answerBody.value?.scrollIntoView({ block: 'start' });
        if (props.graphConfig) answerBody.value?.querySelector('canvas')?.focus();
        else plainAnswer.value?.focus();
        return;
    }
    await openKeyboard('answer');
    if (hasSlots.value) activeInput()?.navigate('moveToNextPlaceholder');
}
defineExpose({ focusAnswer, closeKeyboard });
function closeKeyboard() {
    backspaceRepeat.stop();
    opened.value = false;
}
function selectPen() {
    typingMode.value = false;
    closeKeyboard();
}
async function activateWorkingAtCursor() {
    if (props.readOnly || !typingMode.value) return;
    field.value = 'working';
    opened.value = true;
    await nextTick();
    keepBlockVisible();
}
function viewQuestion() {
    closeKeyboard();
    editor.value?.closest('article')?.scrollIntoView({ block: 'start' });
}
function activeInput() {
    if (field.value === 'answer') return inputs.answer;
    return handwritingAvailableInput();
}
function handwritingAvailableInput() {
    return props.handwritingAvailable ? pad.value?.activeInput() : inputs.working;
}
async function openKeyboard(name) {
    if (props.readOnly) return;
    if (opened.value && field.value === name) return;
    field.value = name;
    if (name === 'working') typingMode.value = true;
    limitReached.value = false;
    opened.value = true;
    await nextTick();
    if (name === 'working' && props.handwritingAvailable) {
        await pad.value?.beginTyping();
        await nextTick();
        alignWorkingPad();
    } else {
        activeInput()?.focus();
        if (name === 'answer') keepAnswerVisible();
    }
}
function toggleKeyboard() {
    openKeyboard('working');
}
async function insert(key) {
    if (props.readOnly) return;
    if (key === 'letters') return selectPage('ABC');
    if (key === '\n' && field.value === 'working' && props.handwritingAvailable) {
        await pad.value?.newLine();
        nextTick(keepBlockVisible);
        return;
    }
    if (key === 'backspace' && field.value === 'working' && props.handwritingAvailable
        && await pad.value?.backspaceIndent()) {
        nextTick(keepBlockVisible);
        return;
    }
    if (field.value === 'working' && props.handwritingAvailable && !activeInput()) {
        await pad.value?.beginTyping();
    }
    activeInput()?.insert(key);
    if (key === '/' || key === '^' || key === 'mixed') selectPage('123');
    if (field.value === 'working') nextTick(keepBlockVisible);
    else nextTick(keepAnswerVisible);
}
function navigate(command) {
    const input = activeInput();
    input?.navigate(command);
}
function outsidePress(event) {
    if (event.target.closest?.('.test-page-scroll')) return;
    const path = event.composedPath();
    if (!path.includes(editor.value) && !path.includes(panel.value)) closeKeyboard();
}
watch(() => props.readOnly, value => { if (value) closeKeyboard(); });
onMounted(() => {
    // Close the previous keypad before a submit click can open another question.
    document.addEventListener('click', outsidePress, true);
});
onUnmounted(() => {
    document.removeEventListener('click', outsidePress, true);
    observer.disconnect();
    cancelAnimationFrame(measurement);
});
</script>

<style scoped>
.answer-editor{display:grid;gap:10px;margin-top:20px;min-width:0;color:#172a44}
.response-sheet{overflow:visible;border:1px solid #c7d4df;border-radius:10px;background:#fffefa;box-shadow:0 2px 5px #183b5908}
.pad-working{padding:7px 10px;background:#fff;border-bottom:1px solid #dce4eb;min-width:0}
.pad-working label{display:block;font-size:12px;color:#526479;font-weight:700;margin-bottom:3px}
.pad-working :deep(math-field){min-height:44px;padding:4px 8px;font-size:23px}
.pad-working.typing-working{position:sticky;top:61px;z-index:94;background:#f0f6fd;max-height:28dvh;overflow:auto}
.standalone-tools{padding:6px;background:#f5f8fa}
.response-body{padding:10px 12px;min-width:0;border-top:1px solid #dce4eb}
.response-label{display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:14px;font-weight:700;margin-bottom:5px}
.answer-editor .question-return{font-size:12px;padding:5px 8px;min-height:44px;background:#f5f8fa}
.response-body :deep(math-field){min-height:64px;padding:10px 8px}
.structured-help{font-size:.85rem;color:#475569;margin:4px 0 8px}
.structured-layout{margin:4px 0 8px;color:#475569;font-size:.85rem}
.structured-layout summary{cursor:pointer;text-decoration:underline;min-height:32px;display:list-item}
.structured-layout pre{font:inherit;white-space:pre-wrap;overflow-wrap:anywhere;margin:4px 0;padding:8px;border-radius:6px;background:#f1f5f9}
.structured-answer{width:100%;min-height:120px;resize:vertical;border:1px solid #cbd5e1;border-radius:6px;background:#fff;color:#172a44;padding:10px;font:inherit;line-height:1.5}
.selected-field{background:#eaf3fc}
.keyboard-toggle[aria-pressed=true]{background:#dceafa!important;border-color:#729ac0!important}
.answer-editor button,.answer-keyboard button{font:inherit;min-height:44px;padding:8px;border:1px solid #bac4d2;border-radius:8px;background:white;color:#172b45;cursor:pointer}
.answer-editor :deep(.ink-tools button){height:50px;min-height:50px;margin:0;padding:4px 1px;font:600 11px/1.1 system-ui}
.answer-editor :deep(.ink-tools .keyboard-toggle){font-size:10px}
.answer-editor button:focus-visible,.answer-keyboard button:focus-visible{outline:3px solid #2563eb;outline-offset:2px}

.answer-keyboard{box-sizing:border-box;width:100%;max-width:none;margin:auto;padding:8px;background:#edf2f9;border:1px solid #c1cede;border-radius:12px;font-family:system-ui;min-width:0;color:#172a44;container-type:inline-size}
.answer-keyboard :deep(math-field){min-height:48px;padding:5px 8px;font-size:24px}
.answer-keyboard button{min-width:44px;touch-action:manipulation;padding:4px;line-height:1.15}
.answer-keyboard button:active{background:#d0e4fb}
.answer-keyboard button:focus-visible{outline-offset:-3px}
@media (hover:hover){.answer-keyboard button:hover:not([aria-pressed=true]){background:#e1edff;color:#123b72}}
.keyboard-header,.key-pages,.keyboard-tabs,.keyboard-footer{display:flex;align-items:center;gap:4px;flex-wrap:wrap}
.keyboard-header{margin-bottom:4px}
.keyboard-header strong,.key-pages{color:#233f60;font-size:13px;margin-right:auto}
.key-pages button{font-size:22px}
.keyboard-header button{font-weight:650;font-size:14px}
.keyboard-header .final-shortcut{color:#fff;background:#274e7b;padding-inline:8px;font-size:12px}
.keyboard-tabs{margin-bottom:5px}
.keyboard-tabs button{flex:1 0 48px;font-size:14px;font-weight:600;background:transparent;border-color:transparent;color:#405670}
.answer-keyboard .keyboard-tabs button[aria-pressed=true]{background:#254f86;color:white;box-shadow:inset 0 -3px #153961}
.maths-keypad{display:grid;grid-template-columns:repeat(var(--columns),minmax(0,1fr));grid-template-rows:repeat(2,minmax(50px,auto));gap:3px}
.maths-keypad button{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:2px;box-shadow:0 1px 1px #10224a14}
.maths-keypad span{font-size:21px;font-weight:600;line-height:1.1}
.maths-keypad.functions span{font:600 18px/1.15 Georgia,serif}
.maths-keypad .power-icon{display:inline-flex;align-items:center;gap:2px;font-family:Georgia,serif;font-style:italic}.maths-keypad .power-icon sup{font:14px/1 system-ui;align-self:flex-start;color:#356ba2;background:#e6f0fb;border-radius:3px;padding:1px 2px}
.fraction-icon{display:inline-flex;flex-direction:column;line-height:1;width:22px;position:relative;gap:3px}
.fraction-icon span,.mixed-icon>span:first-child{font:12px/13px system-ui;color:#356ba2;background:#e6f0fb;border-radius:3px;margin:1px 2px}
.fraction-icon::after{content:"";position:absolute;left:0;right:0;top:50%;border-top:1.5px solid #356ba2}
.mixed-icon{display:inline-flex;align-items:center;gap:1px}
.quick-maths{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:3px;margin-top:4px}
.quick-maths button{display:flex;align-items:center;justify-content:center;min-width:0;background:#dfe9f5;border-color:#c8d6e8;font-size:20px}
.maths-keypad small{font-size:10px;line-height:1.3}
.keyboard-footer{margin-top:5px}
.keyboard-footer button{flex:1 0 44px;font-size:20px;background:#dfe9f5;border-color:#c8d6e8}
.keyboard-footer button:first-child{flex-grow:1.35;font-size:14px;font-weight:600}
.keyboard-footer .done-key{display:flex;align-items:center;justify-content:center;color:#184f91;background:white}
.keyboard-footer .done-key svg{width:23px;height:23px;stroke-width:2}
.keyboard-footer .repeat-backspace{touch-action:none;user-select:none;-webkit-user-select:none;-webkit-touch-callout:none;-webkit-tap-highlight-color:transparent}
.keyboard-footer .line-key{font-size:12px;font-weight:650}
.keyboard-footer button[aria-label="Space"]{font-size:14px}
.entry-hint{font-size:12px;line-height:1.5;color:#526479;margin:8px 0}
.error{color:#8c2430;font-size:13px;margin:6px 0}
/* Override the framework's 300px document minimum only on answer screens. */
:global(html:has(.answer-editor)){min-width:0}
/* Keep the writing toolbar at the top while the site header scrolls away. */
:global(body:has(.answer-editor.is-editable) .smooth-header){position:relative}
.answer-keyboard.docked{position:fixed;z-index:1100;bottom:0;left:0;right:0;max-width:680px;max-height:65dvh;overflow-y:auto;overscroll-behavior:contain;border-radius:14px 14px 0 0;box-shadow:0 -5px 24px #172a4426}
@media(max-width:640px),(max-height:480px){
    :global(.content-body:has(.answer-editor)){padding-inline:4px!important}
    .answer-keyboard{padding:4px max(4px,env(safe-area-inset-right)) max(4px,env(safe-area-inset-bottom)) max(4px,env(safe-area-inset-left))}
    .answer-keyboard>div{max-width:620px;margin-inline:auto}
    .answer-keyboard.docked{max-width:none}
    .response-body :deep(math-field){min-height:64px}
}
@media(max-height:700px){
    .answer-keyboard .maths-keypad{grid-template-rows:repeat(2,minmax(44px,auto))}
    .keyboard-header,.keyboard-tabs{margin-bottom:3px}
    .keyboard-footer{margin-top:3px}
}
@media(max-height:480px){
    .answer-keyboard{padding-top:3px;padding-bottom:max(3px,env(safe-area-inset-bottom))}
    .answer-keyboard .maths-keypad{grid-template-rows:repeat(2,minmax(44px,auto))}
    .keyboard-tabs,.keyboard-header{margin-bottom:3px}
    .keyboard-footer{margin-top:3px}
    .response-body :deep(math-field){min-height:54px;padding-block:4px}
}
@container (max-width:285px){
    .keyboard-tabs button{font-size:12px;flex-basis:44px;padding-inline:1px}
    .keyboard-footer button:first-child{font-size:12px}
    .maths-keypad small{font-size:9px}
}
</style>
