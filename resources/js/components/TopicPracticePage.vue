<template>
    <Layout title="">
        <main class="practice">
            <router-link :to="{name:'testPapers'}">← Test papers</router-link>
            <h1>Practise a topic</h1>
            <p>Your practice score stays separate from your grades.</p>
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
                <h2>{{ topics.find(t => t.id === pool)?.name }}</h2>
                <div v-if="test.results" role="status">
                    <h2>Practice score · {{ test.results.filter(r => r.correct).length }} / {{ test.questions.length }}</h2>
                    <button :disabled="loading" @click="start">Try again</button>
                    <button @click="test = null">Change topic</button>
                </div>
                <div v-else class="actions">
                    <button :disabled="saving" @click="submit">Submit practice test</button>
                    <span role="status">{{ saving ? 'Saving…' : dirty ? 'Unsaved changes' : 'Saved' }}</span>
                    <button v-if="error" :disabled="saving" @click="save(false)">Save draft</button>
                </div>
            </template>
            <p v-if="error" role="alert">{{ error }}</p>
            <nav v-if="test && !test.results" class="question-nav" aria-label="Question navigation">
                <button :disabled="questionIndex === 0" @click="goToQuestion(questionIndex - 1)">Previous</button>
                <span>Question {{ questionIndex + 1 }} / {{ test.questions.length }}</span>
                <button :disabled="questionIndex === test.questions.length - 1" @click="goToQuestion(questionIndex + 1)">Next</button>
            </nav>
            <article v-for="(question,i) in test?.questions" v-show="test.results || i === questionIndex" :key="test.id + i">
                <h3>Question {{ i+1 }}</h3>
                <StructuredQuestion :content="question" />
                <MathsAnswerEditor :number="i+1" :model-value="test.answers[i]" :read-only="!!test.results || submitting" handwriting-available @update:model-value="edit(i,$event)" />
                <template v-if="test.results">
                    <strong>{{ test.results[i].correct ? 'Correct' : 'Correct answer · ' + test.results[i].answer }}</strong>
                    <p v-for="(step,j) in test.results[i].working" :key="j">{{ step }}</p>
                </template>
            </article>
            <nav v-if="test && !test.results" class="question-nav" aria-label="Question navigation">
                <button :disabled="questionIndex === 0" @click="goToQuestion(questionIndex - 1)">Previous</button>
                <span>{{ questionIndex + 1 }} / {{ test.questions.length }}</span>
                <button :disabled="questionIndex === test.questions.length - 1" @click="goToQuestion(questionIndex + 1)">Next</button>
            </nav>
        </main>
    </Layout>
</template>
<script setup>
import { ref, nextTick, onMounted, onBeforeUnmount } from 'vue';
import { onBeforeRouteLeave, useRoute } from 'vue-router';
import api from '../api';
import Layout from './common/Layout.vue';
import MathsAnswerEditor from './common/MathsAnswerEditor.vue';
import StructuredQuestion from './common/StructuredQuestion.vue';
import { completeFinalAnswer } from '../utils/mathsKeypad.mjs';

const topics = ref([]), pool = ref(''), test = ref(null), error = ref('');
const route = useRoute();
const questionIndex = ref(0);
async function goToQuestion(index) {
    questionIndex.value = index;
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
        window.scrollTo(0,0);
    } catch { error.value = 'Could not start the test. Check your access and try again.'; }
    finally { loading.value = false; }
}
function edit(i, value) {
    test.value.answers[i] = value;
    dirty.value = true; version++; error.value = '';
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
function submit() {
    const missing = test.value.answers.flatMap((a,i) => completeFinalAnswer(a.answer) ? [] : [i+1]);
    if (missing.length) { error.value = 'Complete questions ' + missing.join(', ') + '.'; return; }
    save(true);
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
.practice{max-width:720px;margin:auto;color:var(--app-text);overflow-wrap:anywhere}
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
</style>
