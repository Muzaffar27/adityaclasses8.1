<template>
    <Layout title="">
        <main id="test-reader" class="papers-page paper-reader paper practice">
            <header ref="actionPanel" class="reader-header" :class="{ 'reader-active': test && !test.results, 'reader-results': test?.results }">
                <router-link class="back-link" :to="{name:'testPapers'}" aria-label="Back to test papers"><ArrowLeftIcon aria-hidden="true" /></router-link>
                <div class="reader-heading">
                    <div class="reader-title">
                        <div class="reader-meta">Topic practice</div>
                        <h1>{{ opening ? 'Opening practice…' : test ? (test.topic_name || 'Topic test') : 'Topic practice' }}</h1>
                    </div>
                </div>
                <template v-if="test && !test.results">
                    <button class="primary-action submit-compact" type="button" :disabled="saving || confirmSubmission" @click="submit">
                        <CheckCircleIcon aria-hidden="true" /> Submit test
                    </button>
                    <div class="submission-progress" aria-label="Answer saving and progress">
                        <div class="progress-label">
                            <p><i class="answered-dot" aria-hidden="true"></i> <strong>{{ test.questions.length - missing.length }}/{{ test.questions.length }}</strong> answered</p>
                            <p class="save-status" role="status"><CheckCircleIcon v-if="!saving && !dirty && !error" aria-hidden="true" />{{ saving ? 'Saving…' : error && dirty ? 'Save failed' : dirty ? 'Autosaving…' : 'Saved' }}</p>
                        </div>
                        <progress :value="test.questions.length - missing.length" :max="test.questions.length" aria-label="Final answers entered" />
                    </div>
                    <nav class="question-picker" aria-label="Jump to question">
                        <div class="question-numbers">
                            <button v-for="number in test.questions.length" :key="number" type="button"
                                :class="{ answered: !missing.includes(number) }" :aria-current="number === questionIndex + 1 ? 'step' : undefined"
                                :aria-label="`Question ${number}, ${missing.includes(number) ? 'unanswered' : 'answered'}`"
                                :disabled="submitting" @click="goToQuestion(number - 1, false)">{{ number }}</button>
                        </div>
                    </nav>
                    <StudentHelp v-if="auth.isStudent" type="practice" :attempt="test.id" :number="questionIndex + 1" active :classroom="classroom" />
                    <div v-if="error" class="reader-save-error">
                        <p class="error" role="alert">{{ error }}</p>
                        <button v-if="dirty" class="draft-action" :disabled="saving" @click="save(false)">Retry save</button>
                    </div>
                </template>
                <div v-else-if="test?.results" class="reader-stats">
                    <div class="score-summary" role="status">
                        <div class="score-stamp"><span class="score-caption">Your mark</span><strong>{{ correctCount }}<span>/{{ test.questions.length }}</span></strong></div>
                        <div class="score-comment">
                            <strong>Practice score</strong>
                            <p><span class="score-percent">{{ Math.round(correctCount / test.questions.length * 100) }}%</span>
                                <span class="score-correct">{{ correctCount }} correct</span>
                                <span v-if="correctCount < test.questions.length" class="score-mistakes">{{ test.questions.length - correctCount }} to review</span></p>
                        </div>
                    </div>
                </div>
                <p v-else-if="!opening" class="reader-note">Your practice score stays separate from your grades.</p>
            </header>
            <section v-if="!test && !opening">
                <button v-if="error" @click="load">Retry opening practice</button>
                <button @click="router.push({ name: 'myCourses' })">My courses</button>
            </section>
            <template v-else-if="test?.results">
                <div class="result-panel">
                    <button v-if="selectedTopic" :data-practice-state="practiceState" :disabled="loading" @click="start">{{ loading ? 'Opening practice…' : practiceAction }}</button>
                    <button :disabled="loading" @click="router.push(courseRoute)">{{ selectedTopic ? 'Back to course' : 'My courses' }}</button>
                </div>
            </template>
            <p v-if="error && (!test || test.results)" role="alert">{{ error }}</p>
            <StudentHelp v-if="auth.isStudent && test?.results" type="practice" :attempt="test.id"
                :number="questionIndex + 1" :active="false" :classroom="classroom" />
            <nav v-if="test?.results" class="review-tools with-results" aria-label="Jump to reviewed question">
                <h2>Review answers</h2>
                <div class="result-picker result-numbers">
                    <button v-for="(result,i) in test.results" :key="i" :data-result="result.correct ? 'correct' : 'incorrect'" @click="reviewQuestion(i)">
                        <span>{{ i + 1 }}</span><component :is="result.correct ? CheckIcon : XMarkIcon" class="question-result-icon" aria-hidden="true" />
                    </button>
                </div>
            </nav>
            <div v-if="test && !test.results" class="page-summary question-anchor" />
            <template v-for="(question,i) in test?.questions" :key="test.id + i">
            <article v-if="test.results || i === questionIndex" :id="'practice-question-' + i" class="question"
                :class="{ 'answer-workspace': !test.results, 'corrected-question': test.results }"
                :data-result="test.results ? (test.results[i].correct ? 'correct' : 'incorrect') : undefined" :tabindex="test.results ? -1 : undefined">
                <WorkingQuestion :ref="el => { questionPrompts[i] = el }" :number="i+1" :content="question" :answered="test.results ? undefined : !missing.includes(i+1)"
                    :disabled="submitting" @pin-change="pinnedQuestions[i] = $event" @answer="answerEditors[i]?.focusAnswer()">
                    <template #result>
                        <span v-if="test.results" class="result-label">
                            <component :is="test.results[i].correct ? CheckIcon : XMarkIcon" class="pen-mark" aria-hidden="true" />
                            {{ test.results[i].correct ? 'Correct' : 'Incorrect' }}
                        </span>
                    </template>
                </WorkingQuestion>
                <section v-if="test.results" class="answer-review" aria-label="Answer review">
                    <h4>Your answer</h4>
                    <MathsEntryField v-if="completeFinalAnswer(test.answers[i].answer)" :model-value="test.answers[i].answer" :label="`Question ${i+1} submitted final answer`" :maximum="1000" read-only />
                    <p v-else class="unanswered-response">No final answer submitted</p>
                    <div v-if="!test.results[i].correct" class="answer-correction">
                        <p><strong>Correct answer</strong> <span><AnswerMathText :text="String(test.results[i].answer ?? '')" /></span></p>
                        <details v-if="practiceWorking(question, test.results[i].working).length">
                            <summary><ChevronRightIcon class="disclosure-icon" aria-hidden="true" /> Show worked solution</summary>
                            <ul><li v-for="(step,j) in practiceWorking(question, test.results[i].working)" :key="j"><AnswerMathText :text="step" /></li></ul>
                        </details>
                    </div>
                    <details v-if="test.answers[i].working || test.answers[i].working_ink" class="submitted-working" @toggle="openWorking[i] = $event.target.open">
                        <summary><ChevronRightIcon class="disclosure-icon" aria-hidden="true" /> View your working</summary>
                        <MathsAnswerEditor v-if="openWorking[i]" :model-value="test.answers[i]" :number="i+1" read-only :handwriting-available="Boolean(test.answers[i].working_ink)" />
                    </details>
                </section>
                <MathsAnswerEditor v-else :ref="el => { answerEditors[i] = el }" :number="i+1" :model-value="test.answers[i]" :read-only="submitting" handwriting-available @update:model-value="edit(i,$event)">
                    <template #paper-actions>
                        <div class="paper-writing-actions">
                            <button type="button" :aria-pressed="Boolean(pinnedQuestions[i])" :aria-label="pinnedQuestions[i] ? 'Unlock question' : 'View & lock question'"
                                @click="answerEditors[i]?.closeKeyboard(); questionPrompts[i]?.viewAndTogglePin()">
                                <component :is="pinnedQuestions[i] ? LockClosedIcon : LockOpenIcon" aria-hidden="true" />
                                <span>{{ pinnedQuestions[i] ? 'Unlock' : 'Lock Q' }}</span>
                            </button>
                            <button class="writing-submit" type="button" aria-label="Submit test" :disabled="saving || confirmSubmission" @click="submit">
                                <CheckCircleIcon aria-hidden="true" /> <span>Submit</span>
                            </button>
                        </div>
                    </template>
                </MathsAnswerEditor>
            </article>
            </template>
            <nav v-if="test && !test.results" class="reader-nav reader-actions" aria-label="Question pages">
                <button :disabled="submitting || questionIndex === 0" @click="goToQuestion(questionIndex - 1)">← Previous</button>
                <span>Question {{ questionIndex + 1 }} / {{ test.questions.length }}</span>
                <button :disabled="submitting || questionIndex === test.questions.length - 1" @click="goToQuestion(questionIndex + 1)">Next →</button>
            </nav>
        </main>
    </Layout>
</template>
<script setup>
import { computed, ref, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router';
import { ArrowLeftIcon, CheckCircleIcon, CheckIcon, XMarkIcon, ChevronRightIcon, LockClosedIcon, LockOpenIcon } from '@heroicons/vue/24/outline';
import api from '../api';
import { showConfirm } from '../composables/dialog';
import { useTestPresence } from '../composables/useTestPresence';
import StudentHelp from './common/StudentHelp.vue';
import { useAuthStore } from '../stores/auth';
import Layout from './common/Layout.vue';
import MathsAnswerEditor from './common/MathsAnswerEditor.vue';
import WorkingQuestion from './common/WorkingQuestion.vue';
import AnswerMathText from './common/AnswerMathText.vue';
import MathsEntryField from './common/MathsEntryField.vue';
import { completeFinalAnswer } from '../utils/mathsKeypad.mjs';
import { practiceWorking } from '../utils/mathPresentation.mjs';

const selectedTopic = ref(null), pool = ref(''), test = ref(null), error = ref('');
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const questionIndex = ref(0);
const answerEditors = [];
const questionPrompts = [];
const pinnedQuestions = ref({}), openWorking = ref({});
const actionPanel = ref(null), confirmSubmission = ref(false);
const missing = computed(() => (test.value?.answers || []).flatMap((answer, i) => completeFinalAnswer(answer.answer) ? [] : [i + 1]));
const correctCount = computed(() => test.value?.results?.filter(result => result.correct).length || 0);
const classroom = useTestPresence('practice', () => test.value && !test.value.results ? test.value.id : null, () => questionIndex.value + 1,
    () => test.value?.answers.map((_, i) => missing.value.includes(i + 1) ? '0' : '1').join(''));
async function goToQuestion(index, scrollToQuestion = true) {
    if (submitting.value || index < 0 || index >= test.value.questions.length) return;
    answerEditors[questionIndex.value]?.closeKeyboard();
    questionIndex.value = index;
    if (!scrollToQuestion) return;
    await nextTick();
    document.getElementById('practice-question-' + index)?.scrollIntoView({block:'start'});
}
function reviewQuestion(index) {
    questionIndex.value = index;
    const question = document.getElementById('practice-question-' + index);
    question?.focus({ preventScroll: true });
    question?.scrollIntoView({ block: 'start' });
}
const loading = ref(true), saving = ref(false), submitting = ref(false), dirty = ref(false);
const opening = computed(() => !test.value && loading.value && Boolean(route.query.attempt || route.query.pool || pool.value));
const courseRoute = computed(() => selectedTopic.value?.grade_id && selectedTopic.value?.subject_id
    ? { name: 'lesson', params: { gradeId: selectedTopic.value.grade_id, subjectId: selectedTopic.value.subject_id } }
    : { name: 'myCourses' });
const practiceState = computed(() => selectedTopic.value?.resume ? 'resume'
    : test.value?.results || selectedTopic.value?.completed ? 'again' : 'start');
const practiceAction = computed(() => ({ start: 'Start practice', resume: 'Resume practice', again: 'Practice again' })[practiceState.value]);
let timer, version = 0;
async function load() {
    loading.value = true; error.value = ''; pool.value = ''; selectedTopic.value = null;
    try {
        if (route.query.attempt) {
            test.value = (await api.get('/test-papers/practice/' + encodeURIComponent(String(route.query.attempt)))).data;
            pool.value = test.value.pool;
            try {
                const { data } = await api.get('/test-papers/practice/topics', { params: { pool: pool.value }, timeout: 60000 });
                selectedTopic.value = data.topics.find(topic => topic.id === pool.value) ?? null;
            } catch { error.value = 'Could not check whether this topic is still available.'; }
            return;
        }
        if (typeof route.query.pool === 'string' && /^[a-f0-9]{64}$/.test(route.query.pool)) {
            pool.value = route.query.pool;
            await start();
        } else if (route.query.pool) {
            error.value = 'Practice is no longer available for this topic.';
        } else {
            await router.replace({ name: 'myCourses' });
        }
    }
    catch { error.value = route.query.attempt ? 'Could not open this topic test.' : 'Could not load practice topics.'; }
    finally { loading.value = false; }
}
async function start() {
    loading.value = true; error.value = '';
    try {
        test.value = (await api.post('/test-papers/practice/' + pool.value + '/start', {}, { timeout: 60000 })).data;
        if (route.query.attempt || route.query.pool !== pool.value) await router.replace({ name: 'topicPractice', query: { pool: pool.value } });
        selectedTopic.value = { grade_id: test.value.grade_id, subject_id: test.value.subject_id, resume: true };
        questionIndex.value = 0;
        pinnedQuestions.value = {}; openWorking.value = {};
        confirmSubmission.value = false; dirty.value = false;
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
            answers: test.value.answers, revision: test.value.revision, submit, confirm_incomplete: submit,
        });
        test.value.revision = data.revision;
        if (data.results) {
            test.value = data;
            if (selectedTopic.value) {
                selectedTopic.value.resume = false;
                selectedTopic.value.completed = true;
            }
            await router.replace({ name: 'topicPractice', query: { attempt: data.id } });
            await nextTick();
            actionPanel.value?.scrollIntoView({ block: 'start' });
        }
        dirty.value = !data.results && current !== version;
        if (dirty.value) timer = setTimeout(() => save(false), 800);
    } catch (e) {
        error.value = [409,422].includes(e.response?.status) ? e.response.data.message : 'Save failed. Keep this page open and retry.';
    } finally { saving.value = false; submitting.value = false; }
}
async function submit() {
    if (saving.value || confirmSubmission.value) return;
    confirmSubmission.value = true;
    answerEditors[questionIndex.value]?.closeKeyboard();
    clearTimeout(timer);
    try {
        const unanswered = missing.value;
        const confirmed = await showConfirm({
            title: 'Submit your test?',
            message: (unanswered.length ? `You have ${unanswered.length} unanswered questions (${unanswered.join(', ')}). They will receive zero marks. ` : '') + 'After submission, you cannot change your answers.',
            confirmText: 'Submit test',
            cancelText: 'Keep working',
        });
        if (confirmed && confirmSubmission.value) await save(true);
    } finally {
        confirmSubmission.value = false;
        if (dirty.value && !test.value?.results && !error.value) timer = setTimeout(() => save(false), 800);
    }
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
.practice { width:100%; min-width:0; color:var(--app-text); overflow-wrap:anywhere; }
.practice button { min-height:44px; max-width:100%; padding:8px 12px; border:1px solid var(--app-border); border-radius:8px; font:inherit; }
.practice button { font-weight:650; cursor:pointer; }
.practice button:disabled { opacity:.62; cursor:default; }
.practice > section, .result-panel { margin:10px 0; padding:12px; border:1px solid var(--app-border); background:var(--app-panel); border-radius:12px; }
.result-panel { display:flex; gap:8px; flex-wrap:wrap; }
.practice button[data-practice-state] { background:var(--practice-surface); border-color:var(--practice-outline); color:var(--practice-ink); }
.practice button[data-practice-state]:enabled:hover, .practice button[data-practice-state]:focus-visible { color:white; box-shadow:inset 0 0 0 1px var(--practice-outline); }
[role=alert] { color:#fda4af; }
</style>
<style scoped src="./common/test-reader.css"></style>
