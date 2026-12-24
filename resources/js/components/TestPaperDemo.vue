<template>
    <Layout title=""><main id="test-reader" class="demo"><router-link :to="{ name: 'testPapers' }">← Test papers</router-link><h1>Try answering a question</h1><p class="notice">Practice demo only. Your entries stay on this page; no student records are created and no score is calculated.</p>
        <div class="navigation"><button type="button" :disabled="index === 0" @click="index--">Previous</button><span>Question {{ index + 1 }} of {{ questions.length }}</span><button type="button" :disabled="index === questions.length - 1" @click="index++">Next</button></div>
        <article :class="{ 'answer-workspace': !submitted }">
            <WorkingQuestion :number="index + 1" :content="questions[index]"
                :answered="submitted ? undefined : completeFinalAnswer(answers[index].answer)" @answer="editor?.focusAnswer()" />
            <MathsAnswerEditor ref="editor" :key="index + '-' + resetCount" :number="index + 1" v-model="answers[index]" :read-only="submitted" handwriting-available />
        </article>
        <div class="navigation"><button type="button" :disabled="index === 0" @click="index--; scrollQuestion()">Previous</button><span>Question {{ index + 1 }} of {{ questions.length }}</span><button type="button" :disabled="index === questions.length - 1" @click="index++; scrollQuestion()">Next</button></div>
        <p v-if="submitted" class="notice" role="status">Demo submitted. On a real paper your answers would be saved and await review.</p><p v-else-if="unfinished.length" class="notice" role="status">Finish the answer boxes for question {{ unfinished.join(', ') }}.</p><button v-if="!submitted" type="button" :disabled="unfinished.length > 0 || !answers.some(a => a.answer.trim() || a.working.trim() || a.working_ink?.strokes?.length || a.working_ink?.pages?.some(page => page.length || page.strokes?.length || page.blocks?.some(block => block.value)))" @click="submitted = true">Submit demo</button><button v-if="submitted" type="button" @click="reset">Try again</button>
    </main></Layout>
</template>
<script setup>
import { computed, ref } from 'vue';
import { completeFinalAnswer } from '../utils/mathsKeypad.mjs';
import Layout from './common/Layout.vue';
import WorkingQuestion from './common/WorkingQuestion.vue';
import MathsAnswerEditor from './common/MathsAnswerEditor.vue';
const n = value => ({ type: 'number', value });
const editor = ref(null);
const questions = [
    { instructions: 'Simplify:', math: { type: 'expression', children: [{ type: 'fraction', numerator: n('3'), denominator: n('4') }, { type: 'operator', value: '+' }, { type: 'fraction', numerator: n('1'), denominator: n('2') }] } },
    { instructions: 'Evaluate:', math: { type: 'power', base: n('2'), exponent: n('3') } },
    { instructions: 'Solve for x:', text: 'x + 5 = 12' },
];
const index = ref(0), submitted = ref(false), resetCount = ref(0), answers = ref(questions.map(() => ({ answer: '', working: '' })));
const unfinished = computed(() => answers.value.flatMap((entry, i) => entry.answer && !completeFinalAnswer(entry.answer) ? [i + 1] : []));
function scrollQuestion() { document.querySelector('.demo article')?.scrollIntoView({block:'start'}); }
function reset() { answers.value = questions.map(() => ({ answer: '', working: '' })); submitted.value = false; index.value = 0; resetCount.value++; }
</script>
<style scoped>
.demo{max-width:620px;padding:18px;margin:auto;min-width:0}h1{font-size:1.6rem}h2{font-size:1.1rem}.notice{padding:14px;background:#edf4fb;border-radius:10px;line-height:1.6}.navigation{display:flex;gap:8px;justify-content:space-between;align-items:center;flex-wrap:wrap;margin:20px 0}article{padding:0;scroll-margin-top:80px;border:1px solid #ddd;border-radius:12px;background:#fffef8}button{font:inherit;min-height:44px;padding:10px 14px;background:white;color:#172b45;border:1px solid #bac4d2;border-radius:8px;cursor:pointer}button:disabled{opacity:.5;cursor:default}@media(max-width:640px){.demo{padding:4px}article{padding:0}.navigation{font-size:13px}.navigation button{padding:8px}}
</style>
<style scoped>
article:not(.answer-workspace) .working-question{padding:12px;--app-accent:#244f73}
.demo:has(.answer-workspace){max-width:1100px}
article :deep(.answer-editor){margin-top:0}
article :deep(.response-sheet){border:0;box-shadow:none}
article,.notice{--app-text:#172a44;--app-muted:#526479;color:#172a44}
</style>
