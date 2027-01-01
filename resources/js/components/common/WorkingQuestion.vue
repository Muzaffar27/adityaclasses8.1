<template>
    <div ref="prompt" class="working-question" :class="{ 'is-pinned': pinned }">
        <div class="prompt-bar">
            <h3>Question {{ number }}</h3>
            <span v-if="answered !== undefined" class="answer-status" :class="{ complete: answered }">
                {{ answered ? 'Answered' : 'Unanswered' }}
            </span>
            <button v-if="answered !== undefined" type="button" class="answer-shortcut" :disabled="disabled"
                :aria-label="answered ? 'Edit final answer' : 'Enter final answer'" @click="$emit('answer')">
                Final answer <ArrowDownIcon aria-hidden="true" />
            </button>
            <button v-if="answered !== undefined" type="button" class="question-pin" :aria-pressed="pinned"
                :aria-label="pinned ? 'Unpin question' : 'Pin question at top'"
                :title="pinned ? 'Unpin question' : 'Pin question at top'" @click="togglePin">
                <LockClosedIcon v-if="pinned" aria-hidden="true" />
                <LockOpenIcon v-else aria-hidden="true" />
            </button>
            <slot name="result" />
        </div>
        <StructuredQuestion :content="content" />
        <slot />
    </div>
</template>

<script setup>
import { ArrowDownIcon, LockClosedIcon, LockOpenIcon } from '@heroicons/vue/24/outline';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import StructuredQuestion from './StructuredQuestion.vue';

defineProps({
    content: { type: Object, required: true },
    number: { type: Number, required: true },
    answered: { type: Boolean, default: undefined },
    disabled: Boolean,
});
const emit = defineEmits(['answer', 'pin-change']);
const prompt = ref(null);
const pinned = ref(false);
let workspace;
const observer = new ResizeObserver(measure);

function measure() {
    workspace?.style.setProperty('--pinned-question-height', pinned.value ? Math.ceil(prompt.value.offsetHeight) + 'px' : '0px');
}
async function togglePin() {
    pinned.value = !pinned.value;
    emit('pin-change', pinned.value);
    await nextTick();
    measure();
}
async function viewAndTogglePin() {
    await togglePin();
    if (pinned.value) prompt.value.scrollIntoView({ block: 'start' });
}
defineExpose({ viewAndTogglePin });
onMounted(() => {
    workspace = prompt.value.closest('article');
    pinned.value = Boolean(workspace?.classList.contains('answer-workspace') && window.matchMedia('(min-width: 1100px)').matches);
    emit('pin-change', pinned.value);
    observer.observe(prompt.value);
});
onBeforeUnmount(() => {
    observer.disconnect();
    workspace?.style.removeProperty('--pinned-question-height');
});
</script>

<style scoped>
.working-question { min-width: 0; }
.prompt-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; margin-bottom: 10px; }
.prompt-bar h3 { font-size: .94rem; font-weight: 700; margin: 0; color: var(--app-accent); }
.answer-status { font-size: .75rem; color: #c0cbdd; }
.answer-status.complete { color: #81e5bd; }
.answer-shortcut {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 0 2px;
    margin-left: auto;
    min-height: 44px;
    font: 650 .8rem system-ui;
    background: transparent;
    border: 0;
    color: #ced6ff;
    cursor: pointer;
}
.answer-shortcut svg { width: 15px; height: 15px; }
.question-pin {
    display: grid;
    place-items: center;
    flex: none;
    width: 36px;
    min-height: 44px;
    padding: 0;
    background: transparent;
    border: 0;
    color: #ced6ff;
    cursor: pointer;
}
.question-pin svg { width: 19px; height: 19px; }
.question-pin[aria-pressed="true"] { color: #ffb36b; background: #fb923c24; border-radius: 8px; }
.answer-shortcut:hover { color: white; text-decoration: underline; }
.answer-shortcut:focus-visible { outline: 2px solid var(--app-accent); }
.answer-workspace .working-question { padding: 2px clamp(12px, 2vw, 22px) 16px; }
.answer-workspace .prompt-bar { border-bottom: 1px solid #ffffff21; }
.answer-workspace .working-question :deep(.instructions) { font-size: .94rem; margin: 0 0 6px; color: #cbd5e1; }
.answer-workspace .working-question :deep(.question-text) { font-size: 1.06rem; line-height: 1.55; margin: 0; }
.answer-workspace .working-question :deep(.question-maths) { padding-block: 12px; }
.answer-workspace .working-question :deep(.question-options li) { background: #ffffff08; border-color: #ffffff26; }
.answer-workspace .working-question.is-pinned {
    position: sticky;
    top: 0;
    z-index: 126;
    max-height: min(36dvh, 220px);
    overflow: auto;
    background: #202e4a;
    box-shadow: 0 4px 10px #10182738;
}
.working-question.is-pinned .prompt-bar {
    position: sticky;
    top: -2px;
    z-index: 1;
    background: #202e4a;
}
@media (max-width: 380px) {
    .prompt-bar { gap: 5px; }
    .prompt-bar h3 { font-size: .84rem; }
    .answer-status, .answer-shortcut { font-size: .7rem; }
    .answer-shortcut svg { display: none; }
}
@media (min-width: 1100px) {
    .answer-workspace .working-question.is-pinned {
        max-height: calc(100dvh - 24px);
    }
}
</style>

<style>
#test-reader article.answer-workspace {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    padding: 0;
    scroll-margin-top: 12px;
    border: 1px solid #445478;
    border-radius: 14px;
    background: linear-gradient(125deg, #233255, var(--app-panel) 65%);
    box-shadow: 0 5px 20px #02061726;
    color: #f8fafc;
    --app-text: #f8fafc;
    --app-muted: #cbd5e1;
}
#test-reader .answer-workspace .answer-editor { margin-top: 0; }
#test-reader .answer-workspace .response-sheet {
    border: 0;
    border-radius: 0 0 13px 13px;
    background: #f5f8fc;
    color-scheme: light;
}
#test-reader .answer-workspace .ink-tools {
    border-radius: 0;
    background: #dfe8f5;
    border-top: 1px solid #b9cadd;
}
@media (max-width: 1099px) {
    #test-reader .answer-workspace .ink-tools {
        top: var(--pinned-question-height, 0px);
    }
    body:has(.answer-keyboard.docked) #test-reader .working-question.is-pinned {
        max-height: min(20dvh, 130px);
    }
}
@media (max-width: 375px) and (max-height: 650px) {
    body:has(.answer-keyboard.docked) #test-reader .working-question.is-pinned {
        max-height: 90px;
    }
}
@media (min-width: 1100px) {
    #test-reader article.answer-workspace {
        grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
        align-items: start;
    }
    #test-reader .answer-workspace .response-sheet { border-radius: 0 13px 13px 0; }
    #test-reader .answer-workspace .ink-tools { border-radius: 0 13px 0 0; }
}
</style>
