<template>
    <Layout title="">
        <main class="practice">
            <header class="practice-header" :class="{ 'practice-active': test && !test.results }">
                <router-link :to="{name:'testPapers'}" aria-label="Back to test papers">←<span v-if="!test || test.results">&nbsp;Test papers</span></router-link>
                <div><p v-if="!test || test.results" class="eyebrow">Topic practice</p><h1>{{ test ? topics.find(t => t.id === pool)?.name : 'Practise a topic' }}</h1></div>
                <p v-if="!test">Your practice score stays separate from your grades.</p>
            </header>
            <section v-if="!test">
                <p v-if="loading" role="status">Loading…</p>
                <p v-else-if="!topics.length && !error">No practice tests are available for your courses yet.</p>
                <template v-if="topics.length">
                    <label for="topic">Choose a topic</label>
                    <select id="topic" v-model="pool" :disabled="loading">
                        <option value="" disabled>Select a topic</option>
                        <option v-for="topic in topics" :key="topic.id" :value="topic.id">{{ topic.name }} · {{ topic.size }} questions</option>
                    </select>
                    <button :disabled="!pool || loading" @click="start">Start or resume test</button>
                </template>
                <button v-if="error" @click="load">Reload topics</button>
            </section>
            <template v-else>
                <div v-if="test.results" class="result-panel" role="status">
                    <h2>Practice score · {{ test.results.filter(r => r.correct).length }} / {{ test.questions.length }}</h2>
                    <button :disabled="loading" @click="start">Try again</button>
                    <button @click="test = null">Change topic</button>
                </div>
                <section v-else ref="actionPanel" class="action-panel" aria-label="Answer saving and submission">
                    <div class="practice-progress">
                        <div class="progress-summary"><strong>{{ test.questions.length - missing.length }}/{{ test.questions.length }} answered</strong><span role="status">{{ saving ? 'Saving…' : error && dirty ? 'Save failed' : dirty ? 'Autosaving…' : 'Saved' }}</span><progress :value="test.questions.length - missing.length" :max="test.questions.length" aria-label="Final answers entered" /></div>
                        <button v-if="!confirmSubmission" class="primary" :disabled="saving" @click="submit">Submit test</button>
                    </div>
                    <StudentHelp v-if="auth.isStudent" type="practice" :attempt="test.id"
                        :number="questionIndex + 1" active :classroom="classroom" />
                    <p v-if="showMissing && missing.length" role="alert">Complete the final answers for questions {{ missing.join(', ') }}.</p>
                    <div v-if="confirmSubmission" class="confirmation"><p>Ready to submit your answers and see your practice score?</p><button class="primary" :disabled="saving" @click="save(true)">Submit now</button><button class="secondary" @click="confirmSubmission = false">Keep working</button></div>
                    <p v-if="error" role="alert">{{ error }}</p>
                    <button v-if="error && dirty" class="secondary" :disabled="saving" @click="save(false)">Retry save</button>
                </section>
            </template>
            <p v-if="error && (!test || test.results)" role="alert">{{ error }}</p>
            <StudentHelp v-if="auth.isStudent && test?.results" type="practice" :attempt="test.id"
                :number="questionIndex + 1" :active="false" :classroom="classroom" />
            <nav v-if="test && !test.results" class="question-picker" aria-label="Jump to question">
                <div class="picker-heading"><strong>Questions</strong><span>● Answered</span></div>
                <div class="question-numbers"><button v-for="number in test.questions.length" :key="number" :class="{ answered: !missing.includes(number) }" :aria-current="number === questionIndex + 1 ? 'step' : undefined" :aria-label="`Question ${number}, ${missing.includes(number) ? 'unanswered' : 'answered'}`" :disabled="submitting" @click="goToQuestion(number - 1, false)">{{ number }}</button></div>
            </nav>
            <template v-for="(question,i) in test?.questions" :key="test.id + i">
            <article v-if="test.results || i === questionIndex" :class="{ 'answer-workspace': !test.results }">
                <div class="question-prompt"><div class="question-heading"><h3>Question {{ i+1 }}</h3><span v-if="!test.results" :class="{ complete: !missing.includes(i+1) }">{{ missing.includes(i+1) ? 'Unanswered' : 'Answered' }}</span></div>
                    <StructuredQuestion :content="question" />
                    <button v-if="!test.results" class="answer-shortcut" :disabled="submitting" @click="answerEditors[i]?.focusAnswer()">{{ missing.includes(i+1) ? 'Enter final answer' : 'Edit final answer' }} →</button>
                </div>
                <MathsAnswerEditor :ref="el => { answerEditors[i] = el }" :number="i+1" :model-value="test.answers[i]" :read-only="!!test.results || submitting" handwriting-available @update:model-value="edit(i,$event)" />
                <template v-if="test.results">
                    <strong v-if="test.results[i].correct">Correct</strong>
                    <strong v-else>Correct answer · <AnswerMathText :text="String(test.results[i].answer ?? '')" /></strong>
                    <p v-for="(step,j) in practiceWorking(question, test.results[i].working)" :key="j"><AnswerMathText :text="step" /></p>
                </template>
            </article>
            </template>
            <nav v-if="test && !test.results" class="question-nav question-actions" aria-label="Question actions">
                <button :disabled="questionIndex === 0" @click="goToQuestion(questionIndex - 1)">Previous</button>
                <span>Question {{ questionIndex + 1 }} / {{ test.questions.length }}</span>
                <button :disabled="questionIndex === test.questions.length - 1" @click="goToQuestion(questionIndex + 1)">Next</button>
            </nav>
        </main>
    </Layout>
</template>
<script setup>
import { computed, ref, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { onBeforeRouteLeave, useRoute } from 'vue-router';
import api from '../api';
import { useTestPresence } from '../composables/useTestPresence';
import StudentHelp from './common/StudentHelp.vue';
import { useAuthStore } from '../stores/auth';
import Layout from './common/Layout.vue';
import MathsAnswerEditor from './common/MathsAnswerEditor.vue';
import StructuredQuestion from './common/StructuredQuestion.vue';
import AnswerMathText from './common/AnswerMathText.vue';
import { completeFinalAnswer } from '../utils/mathsKeypad.mjs';
import { practiceWorking } from '../utils/mathPresentation.mjs';

const topics = ref([]), pool = ref(''), test = ref(null), error = ref('');
const route = useRoute();
const auth = useAuthStore();
const questionIndex = ref(0);
const answerEditors = [];
const actionPanel = ref(null), confirmSubmission = ref(false), showMissing = ref(false);
const missing = computed(() => (test.value?.answers || []).flatMap((answer, i) => completeFinalAnswer(answer.answer) ? [] : [i + 1]));
const classroom = useTestPresence('practice', () => test.value && !test.value.results ? test.value.id : null, () => questionIndex.value + 1,
    () => test.value?.answers.map((_, i) => missing.value.includes(i + 1) ? '0' : '1').join(''));
async function goToQuestion(index, scrollToQuestion = true) {
    if (submitting.value || index < 0 || index >= test.value.questions.length) return;
    questionIndex.value = index;
    if (!scrollToQuestion) return;
    await nextTick();
    document.querySelector('.practice article:not([style*="display: none"])')?.scrollIntoView({block:'start'});
}
const loading = ref(false), saving = ref(false), submitting = ref(false), dirty = ref(false);
let timer, version = 0;
async function load() {
    loading.value = true; error.value = ''; pool.value = '';
    try {
        topics.value = (await api.get('/test-papers/practice/topics', { timeout: 60000 })).data.topics;
        if (route.query.pool && topics.value.some(item => item.id === route.query.pool)) {
            pool.value = route.query.pool;
            await start();
        } else if (route.query.pool) {
            error.value = 'Practice is no longer available for this topic.';
        }
    }
    catch { error.value = 'Could not load practice topics.'; }
    finally { loading.value = false; }
}
async function start() {
    loading.value = true; error.value = '';
    try {
        test.value = (await api.post('/test-papers/practice/' + pool.value + '/start', {}, { timeout: 60000 })).data;
        questionIndex.value = 0;
        showMissing.value = false; confirmSubmission.value = false; dirty.value = false;
        window.scrollTo(0,0);
    } catch (e) { error.value = e.response?.data?.message || 'Could not start the test. Check your access and try again.'; }
    finally { loading.value = false; }
}
function edit(i, value) {
    test.value.answers[i] = value;
    dirty.value = true; version++; error.value = '';
    confirmSubmission.value = false;
    clearTimeout(timer);
    timer = setTimeout(() => save(false), 800);
}
async function save(submit) {
    if (saving.value || test.value.results) return;
    clearTimeout(timer);
    const current = version;
    saving.value = true; submitting.value = submit; error.value = '';
    try {
        const {data} = await api.put('/test-papers/practice/' + test.value.id, {
            answers: test.value.answers, revision: test.value.revision, submit,
        });
        test.value.revision = data.revision;
        if (data.results) test.value = data;
        dirty.value = !data.results && current !== version;
        if (dirty.value) timer = setTimeout(() => save(false), 800);
    } catch (e) {
        error.value = [409,422].includes(e.response?.status) ? e.response.data.message : 'Save failed. Keep this page open and retry.';
    } finally { saving.value = false; submitting.value = false; }
}
async function submit() {
    showMissing.value = true;
    if (missing.value.length) {
        await goToQuestion(missing.value[0] - 1);
        await answerEditors[questionIndex.value]?.focusAnswer();
        return;
    }
    confirmSubmission.value = true;
    await nextTick();
    actionPanel.value?.scrollIntoView({ block: 'start', behavior: 'smooth' });
}
function warn(e) { if (dirty.value) { e.preventDefault(); e.returnValue = ''; } }
onBeforeRouteLeave(async () => {
    if (saving.value) return false;
    if (dirty.value) await save(false);
    return !dirty.value || window.confirm('Leave with unsaved changes?');
});
onMounted(() => { load(); window.addEventListener('beforeunload', warn); });
onBeforeUnmount(() => { clearTimeout(timer); window.removeEventListener('beforeunload', warn); });
</script>
<style scoped>
.practice{max-width:1280px;margin:auto;color:var(--app-text);overflow-wrap:anywhere;min-width:0;padding-bottom:24px}
a{color:inherit}h1,h2,h3,strong{color:inherit;font-weight:700;margin:14px 0}h1{font-size:1.65rem}h2{font-size:1.15rem}
article,section{margin:16px 0;border:1px solid var(--app-border);border-radius:14px;background:var(--app-panel);padding:clamp(10px,3vw,22px)}
button,select{max-width:100%;min-height:44px;padding:10px 14px;border-radius:10px;font:inherit;border:1px solid var(--app-border);margin:8px 0}
select{display:block;width:100%;background:var(--app-inset);color:inherit}
button{background:#354da5;color:white;cursor:pointer;margin-right:6px}button:disabled{opacity:.65}
[role=alert]{color:#fc8297}strong{display:block}.actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.practice article{padding:0;background:#fffefa;color:#172a44;--app-text:#172a44;--app-muted:#526479;scroll-margin-top:80px}
.practice article>h3,.practice article>:deep(.structured-question){margin:12px}
.practice article :deep(.answer-editor){margin-top:0}
.practice article :deep(.response-sheet){border:0;box-shadow:none}
.question-nav{display:flex;align-items:center;justify-content:space-between;gap:8px}
.practice-header{display:grid;gap:8px;padding:12px 18px;border:1px solid #f472b64d;border-radius:14px;background:linear-gradient(120deg,#3b192d,#231c30 75%);color:#fff2fa}
.practice-header a{font-size:.85rem;color:#fbcfe8;font-weight:650;width:fit-content;min-height:32px;display:flex;align-items:center}
.practice-header h1,.practice-header p{margin:0}.practice-header h1{font-size:clamp(1.25rem,3vw,1.8rem);line-height:1.25}.practice-header .eyebrow{font-size:.78rem;color:#f9a8d4;font-weight:700}
.practice-header>p{color:#e6cad9;font-size:.85rem}
.practice-header.practice-active{grid-template-columns:auto minmax(0,1fr);align-items:center;gap:10px;padding:6px 10px;background:var(--app-panel);border-color:var(--app-border);color:var(--app-text)}
.practice-active h1{font-size:1.05rem}
.practice-active a{min-height:44px;min-width:44px;justify-content:center}
.practice-progress{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;align-items:center}
.practice .practice-progress button{min-height:44px;font-size:.82rem;white-space:nowrap}
.action-panel>.student-help{border-top:1px solid var(--app-border);padding-top:5px}
.question-actions span{align-self:center;text-align:center}
.action-panel,.result-panel,.question-picker{margin:10px 0;padding:12px;border:1px solid var(--app-border);border-radius:14px;background:var(--app-panel);scroll-margin-top:16px}
.actions{justify-content:space-between;gap:10px}.progress-summary{flex:1 1 160px;display:grid;gap:4px}.progress-summary strong{margin:0;font-size:1rem}.progress-summary span{font-size:.8rem;color:var(--app-muted)}.progress-summary progress{width:100%;height:5px;accent-color:#f9a8d4}
.action-buttons{display:flex;gap:8px}.practice button{margin:0;background:var(--app-raised);color:var(--app-text);font-weight:650}.practice button.primary{background:#f9a8d4;color:#40152c}.practice button.secondary{border-color:#a78ba4}.practice section>button{margin-top:10px}.confirmation{margin-top:10px;background:var(--app-inset);border-radius:10px;padding:12px}.confirmation button{margin:8px 6px 0 0}.action-panel [role=alert]{margin-top:8px;font-size:.875rem}
.picker-heading{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;font-size:.875rem}.picker-heading strong{margin:0}.picker-heading span{color:#65c9a4;font-size:.75rem}.question-numbers{display:grid;grid-template-columns:repeat(auto-fit,minmax(40px,1fr));gap:6px}.question-numbers button{padding:4px;min-height:42px}.question-numbers button.answered{background:#d9f3e8;color:#12543c;border-color:#77bda1}.question-numbers button[aria-current]{background:#f9a8d4;color:#40152c;outline:2px solid #f9a8d4;outline-offset:2px}
.question-nav{margin:8px 0}.question-nav span{font-size:.875rem;color:var(--app-muted)}
.question-nav.question-actions{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.3fr) minmax(0,1fr);gap:8px;align-items:stretch}.question-actions button{min-height:44px;padding:8px 4px;font-size:.875rem;white-space:nowrap}
.practice article.answer-workspace{display:grid;gap:12px;background:transparent;border:0;margin:8px 0;scroll-margin-top:16px}.question-prompt{min-width:0;padding:clamp(16px,2.5vw,24px);background:#fffefa;color:#172a44;border:1px solid #c7d4df;border-radius:12px}.question-heading{display:flex;align-items:center;justify-content:space-between;gap:8px;border-bottom:1px solid #dce4eb;padding-bottom:12px;margin-bottom:12px}.question-heading h3{margin:0;color:#244f73;font-size:1rem}.question-heading span{font-size:.75rem;padding:3px 9px;background:#edf1f5;color:#526479;border-radius:6px}.question-heading span.complete{background:#d9f3e8;color:#12543c}.practice .question-prompt :deep(.question-maths){padding-block:9px}.practice .answer-shortcut{margin-top:16px;background:#edf3f9;color:#244f73;border-color:#c7d4df}.practice article.answer-workspace :deep(.response-sheet){border:1px solid #c7d4df;border-radius:12px}
@media(min-width:1100px){.practice-header{grid-template-columns:auto minmax(0,1fr);align-items:center;gap:12px 24px}.practice-header>p{grid-column:2}.practice article.answer-workspace{grid-template-columns:minmax(0,2fr) minmax(0,3fr);align-items:start}.answer-workspace .question-prompt{position:sticky;top:12px;max-height:calc(100dvh - 24px);overflow:auto}}
@media(max-width:640px){.question-numbers{grid-template-columns:repeat(auto-fit,minmax(36px,1fr))}.question-nav button{padding-inline:8px}.practice article.answer-workspace{gap:8px}}
</style>
