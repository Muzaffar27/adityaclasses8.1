<template>
    <div class="lesson-question-editor">
        <div class="editor-main">
            <form class="card editor-fields" @submit.prevent="save">
                <h3>{{ reviewMode ? 'Review question from PDF' : question ? 'Correct question from PDF' : 'Create question from PDF' }}</h3>
                <nav v-if="reviewMode" class="editor-actions" aria-label="Questions in this lesson">
                    <button type="button" :disabled="saving || dirty || reviewPosition <= 1" @click="emit('previous')">Previous question</button>
                    <span>{{ reviewPosition }} of {{ reviewTotal }}</span>
                    <button type="button" :disabled="saving || dirty || reviewPosition >= reviewTotal" @click="emit('next')">Next question</button>
                </nav>
                <p v-if="error" role="alert">{{ error }}</p>
                <fieldset v-if="!approved" class="question-fields" :disabled="saving">
                    <label>Instructions
                        <textarea v-model="instructions" placeholder="e.g. Expand the following" maxlength="5000" rows="2" />
                    </label>
                    <div class="editor-actions" role="group" aria-label="Question format">
                        <button type="button" :aria-pressed="format === 'text'" @click="format = 'text'">Text &amp; maths</button>
                        <button type="button" :aria-pressed="format === 'math'" @click="format = 'math'">Formula layout</button>
                    </div>
                    <label v-if="format === 'text'">Question
                        <textarea ref="questionInput" v-model="text" placeholder="e.g. −3(x + 1)" maxlength="15000" rows="5" required />
                    </label>
                    <MathExpressionEditor v-else v-model="math" />
                </fieldset>
                <p v-else class="approved-status" role="status">{{ question?.status === 'saving_approval' ? 'Saving approval…' : 'Question approved' }}</p>
                <div class="editor-actions">
                    <button v-if="!approved" class="save-question" type="submit"
                        :disabled="!canSave">{{ saveLabel }}</button>
                    <button v-if="reviewMode && dirty" type="button" :disabled="saving" @click="resetFields">Reset edits</button>
                    <button v-if="!reviewMode" type="button" :disabled="saving" @click="emit('close')">Back to review</button>
                </div>
            </form>
            <ReviewQuestionContent label="Question preview">
                <StructuredQuestion v-if="format === 'math' || text.trim()" :content="questionContent" />
                <template v-else>
                    <p v-if="instructions.trim()" class="instructions">{{ instructions }}</p>
                    <p class="preview-placeholder">Enter a question to see it here.</p>
                </template>
                <QuestionDiagrams v-if="reviewMode && question?.content.diagrams?.length" :key="question.id"
                    :question-id="question.id" :diagrams="question.content.diagrams" @ready="diagramsReady = $event" />
            </ReviewQuestionContent>
        </div>
        <aside class="card editor-source" aria-label="Original question PDF" :aria-busy="sourceLoading">
            <h3>Original question PDF</h3>
            <label v-if="recoveryCandidates.length">Pages and regions to check
                <select :value="recoveryId" :disabled="saving" @change="selectRecovery($event.target.value)">
                    <option value="">Browse the PDF</option>
                    <option v-for="item in recoveryCandidates" :key="item.id" :value="item.id">
                        {{ item.kind === 'rejected' ? `Rejected · page ${item.page} · ${item.label}` : `Skipped · page ${item.page}` }}
                    </option>
                </select>
            </label>
            <label v-if="sources.length > 1 && !question">Question PDF
                <select v-model.number="sourceId" :disabled="saving" @change="page = 1; recoveryId = ''">
                    <option v-for="item in sources" :key="item.id" :value="item.id">{{ item.slot === 'question2' ? 'Question PDF 2' : 'Question PDF 1' }}</option>
                </select>
            </label>
            <div class="editor-actions">
                <button type="button" :disabled="saving || page <= 1" @click="page--; recoveryId = ''">Previous page</button>
                <span>Page {{ page }}<template v-if="pageCount"> of {{ pageCount }}</template></span>
                <button type="button" :disabled="saving || page >= pageCount" @click="page++; recoveryId = ''">Next page</button>
            </div>
            <p v-if="sourceLoading" role="status">Loading PDF…</p>
            <p v-if="sourceError" role="alert">{{ sourceError }} <button type="button" @click="loadPdf">Retry PDF</button></p>
            <PdfDocumentViewer v-if="sourceUrl" :url="sourceUrl" :page-number="page" :focus-rect="recoveryRegion?.rect" @ready="pdfReady" />
        </aside>
    </div>
</template>

<script setup>
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import api from '../../api';
import StructuredQuestion from '../common/StructuredQuestion.vue';
import MathExpressionEditor from './MathExpressionEditor.vue';
import ReviewQuestionContent from './ReviewQuestionContent.vue';
import { mathMarkup } from '../../../../scripts/questions/structured-maths.mjs';

const PdfDocumentViewer = defineAsyncComponent(() => import('../common/PdfDocumentViewer.vue'));
const QuestionDiagrams = defineAsyncComponent(() => import('./QuestionDiagrams.vue'));
const props = defineProps({ lessonId: Number, sources: Array, origin: Object, question: Object, syncLesson: Function,
    questionNumber: Number, reviewMode: Boolean, reviewPosition: Number, reviewTotal: Number, queueApproval: Function,
    recoveryCandidates: { type: Array, default: () => [] } });
const emit = defineEmits(['close', 'busy', 'previous', 'next']);
const sourceId = ref(props.origin?.source_id ?? props.sources[0]?.id);
const source = computed(() => props.sources.find(item => item.id === sourceId.value));
const page = ref(props.origin?.page || 1), pageCount = ref(0);
const recoveryId = ref(props.origin?.id || '');
const recoveryRegion = computed(() => props.recoveryCandidates.find(item => item.id === recoveryId.value));
function selectRecovery(id) {
    recoveryId.value = id;
    if (!recoveryRegion.value) return;
    sourceId.value = recoveryRegion.value.source_id;
    page.value = recoveryRegion.value.page;
}
const questionInput = ref(null);
const instructions = ref(''), text = ref('');
const format = ref('text');
const math = ref({ type: 'number', value: '' });
const questionContent = computed(() => ({
    instructions: instructions.value,
    ...(format.value === 'text' ? { text: text.value } : { math: math.value }),
}));
const saving = ref(false), error = ref('');
const diagramsReady = ref(false);
const correctionRevision = ref(null);
const approved = computed(() => props.reviewMode && ['approved', 'saving_approval'].includes(props.question?.status));
const baseline = ref('');
const dirty = computed(() => !approved.value && JSON.stringify(questionContent.value) !== baseline.value);
const canApproveUnchanged = computed(() => props.reviewMode && !dirty.value && !correctionRevision.value
    && (format.value === 'math' || text.value.trim()) && ['pending', 'review_again'].includes(props.question?.status));
const canSave = computed(() => !saving.value && !approved.value && source.value
    && (props.reviewMode || pageCount.value)
    && (format.value === 'math' || text.value.trim())
    && !(props.reviewMode && props.question?.content.diagrams?.length && !diagramsReady.value));
const saveLabel = computed(() => saving.value ? 'Saving…' : props.reviewMode
    ? (canApproveUnchanged.value ? 'Approve question' : 'Save & approve') : 'Save question');
const sourceUrl = ref(''), sourceLoading = ref(false), sourceError = ref('');
let request;

function resetFields() {
    const content = props.question?.content;
    instructions.value = content?.instructions || '';
    text.value = content?.text || '';
    format.value = 'text';
    math.value = { type: 'number', value: '' };
    if (props.reviewMode && !text.value && content?.math) {
        try {
            mathMarkup(content.math);
            math.value = JSON.parse(JSON.stringify(content.math));
            format.value = 'math';
        } catch {
            // The PDF is available to transcribe an unsupported expression.
        }
    }
    baseline.value = JSON.stringify(questionContent.value);
}

function clearPdf() {
    request?.abort();
    if (sourceUrl.value) URL.revokeObjectURL(sourceUrl.value);
    sourceUrl.value = '';
    pageCount.value = 0;
}
async function loadPdf() {
    clearPdf();
    if (!source.value) return;
    const active = new AbortController();
    request = active;
    sourceError.value = '';
    sourceLoading.value = true;
    try {
        const { data } = await api.get(`/lessons/${props.lessonId}/pdf/${source.value.slot}`, {
            responseType: 'blob', signal: active.signal, timeout: 60000,
        });
        if (!active.signal.aborted) sourceUrl.value = URL.createObjectURL(data);
    } catch {
        if (!active.signal.aborted) sourceError.value = 'Could not load the original PDF.';
    } finally {
        if (!active.signal.aborted) sourceLoading.value = false;
    }
}
function pdfReady(url, count) {
    if (url !== sourceUrl.value) return;
    pageCount.value = count;
    page.value = Math.min(page.value, count);
}
async function save() {
    if (!canSave.value) return;
    if (props.reviewMode) {
        error.value = '';
        try { props.queueApproval(props.question, canApproveUnchanged.value ? undefined : questionContent.value); }
        catch (e) { error.value = e.message; }
        return;
    }
    saving.value = true;
    emit('busy', true);
    error.value = '';
    const content = questionContent.value;
    try {
        const question = props.question;
        let response;
        if (question) {
            if (!correctionRevision.value) {
                const { data } = await api.post(`/admin/question-reviews/${question.id}/flag`, { revision: question.revision });
                correctionRevision.value = data.revision;
            }
            response = await api.put(`/admin/question-corrections/${question.id}`, { revision: correctionRevision.value, content, approve: props.reviewMode });
        } else {
            response = await api.post(`/admin/question-corrections/lesson-sources/${source.value.id}`, {
                revision: source.value.revision, page: page.value, label: `Starter question ${props.questionNumber}`, content,
            });
            text.value = ''; math.value = { type: 'number', value: '' };
            format.value = 'text';
        }
        await props.syncLesson(response.data.id || question?.id);
    } catch (e) {
        error.value = e.response?.data?.message || 'Could not save the question. Try again.';
    } finally {
        saving.value = false;
        emit('busy', false);
        await nextTick();
        questionInput.value?.focus();
    }
}
watch(() => props.question?.id, () => {
    correctionRevision.value = props.question?.status === 'needs_correction' ? props.question.revision : null;
    diagramsReady.value = false;
    error.value = '';
    resetFields();
    if (props.question && props.origin) {
        sourceId.value = props.origin.source_id;
        page.value = props.origin.page;
    }
}, { immediate: true });
watch(sourceId, loadPdf, { immediate: true });
onBeforeUnmount(clearPdf);
</script>

<style scoped>
.lesson-question-editor { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); align-items:start; gap:16px; }
.editor-main { min-width:0; }
.preview-placeholder { margin:0; color:var(--app-muted); font-size:.9rem; }
.editor-main .instructions { white-space:pre-line; overflow-wrap:anywhere; }
.editor-fields,.editor-source { display:grid; gap:12px; min-width:0; padding:16px; }
.question-fields { display:grid; gap:12px; min-width:0; margin:0; padding:0; border:0; }
.approved-status { color:#4ade80; }
.editor-fields h3,.editor-source h3,.editor-source p { margin:0; }
.editor-fields label,.editor-source label { display:grid; gap:6px; min-width:0; font-size:.88rem; }
button,select,textarea { min-width:0; min-height:44px; padding:8px 10px; border:1px solid var(--app-border); border-radius:8px; background:var(--app-panel); color:var(--app-text); font:inherit; }
button { cursor:pointer; }
button:disabled { opacity:.55; cursor:default; }
button[aria-pressed="true"] { border-color:var(--app-accent); }
select,textarea { width:100%; }
.editor-actions { display:flex; gap:8px; align-items:center; flex-wrap:wrap; font-size:.85rem; }
.save-question { background:#166534; color:#fff; }
.editor-source { position:sticky; top:110px; }
.editor-source :deep(.pdf-document-viewer) { height:min(62dvh,640px); min-height:280px; }
@media(max-width:900px) {
    .lesson-question-editor { grid-template-columns:minmax(0,1fr); }
    .editor-source { position:static; }
    select,textarea { font-size:16px; }
}
</style>
