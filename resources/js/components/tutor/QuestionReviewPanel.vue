<template>
    <section class="review-panel" aria-labelledby="review-title">
        <header class="review-header">
            <h2 id="review-title">{{ answerMode ? 'Answer Approval' : 'Question Review' }}</h2>
            <button v-if="status !== 'approved'" type="button" :disabled="saving" @click="openVerified">Verified questions and answers</button>
        </header>
        <QuestionReviewSaveStatus v-if="!answerMode" @review="reviewFailedSave" />
        <div v-if="answerMode && answerJobs.length" class="feedback answer-save-status" aria-live="polite">
            <span v-if="pendingAnswers">{{ pendingAnswers === 1 ? 'Saving 1 answer approval…' : `Saving ${pendingAnswers} answer approvals…` }}</span>
            <div v-for="job in failedAnswers" :key="job.questionId" class="answer-save-error">
                <span>{{ job.label }} · {{ job.error }}</span>
                <button type="button" @click="retryAnswer(job)">Retry approval</button>
                <button type="button" @click="reviewFailedAnswer(job)">Review answer</button>
            </div>
        </div>
        <div v-if="message" class="feedback" role="status">{{ message }}</div>
        <div v-if="error" class="error" role="alert">{{ error }} <button type="button" @click="load()">Retry</button></div>
        <section v-if="recovery" ref="recoveryNotice" class="recovery-status notice" aria-label="Extraction recovery" role="status" tabindex="-1">
            <strong>{{ recovery.lesson_title }}</strong>
            <p v-if="recovery.status === 'pending'">{{ queuedLong ? 'Still queued. The background worker may be busy or stopped; it has not picked up this PDF yet.' : 'Queued successfully. Waiting for the background worker.' }}</p>
            <p v-else-if="recovery.status === 'processing'">Processing this PDF in the background.</p>
            <p v-else-if="['processed', 'processed_with_issues'].includes(recovery.status)">Finished: {{ recovery.question_count }} questions (was {{ recovery.before_count }}), {{ recovery.rejected_count }} rejected (was {{ recovery.before_rejected }}), {{ recovery.skipped_count }} skipped (was {{ recovery.before_skipped }}). {{ countsUnchanged ? 'Counts are unchanged; unresolved content still needs inspection.' : 'Review the extracted results before approval.' }}</p>
            <p v-else-if="recovery.status === 'failed'">{{ recovery.error || 'Extraction failed.' }} {{ recovery.retry_scheduled ? 'A background retry is scheduled.' : 'No automatic retry is scheduled; the worker needs attention.' }}</p>
            <p v-else>This PDF changed. Refresh to inspect its latest extraction.</p>
            <p v-if="recoveryError" role="alert">{{ recoveryError }}</p>
            <button v-if="['processed', 'processed_with_issues'].includes(recovery.status)" type="button" @click="reviewRecovered">Review extracted questions</button>
            <button v-else type="button" :disabled="recoveryChecking" @click="checkRecovery">{{ recoveryChecking ? 'Checking…' : 'Check progress' }}</button>
            <button v-if="!['pending', 'processing'].includes(recovery.status)" type="button" @click="recovery = null">Dismiss</button>
        </section>
        <PracticeReview v-if="showStarterTiles && generatedTopic" :topic="generatedTopic"
            @back="closeGenerated" @changed="loadGenerated" />
        <section v-else-if="showStarterTiles" :aria-label="generated ? 'Generated topics' : 'Starter bank lessons'">
            <div class="filters starter-filters">
                <label>Grade<select v-model="grade" aria-label="Grade" @change="changeStarterGrade"><option value="">All grades</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select></label>
                <label>Subject<select v-model="subject" aria-label="Subject" @change="changeFilters"><option value="">All subjects</option><option v-for="s in starterSubjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
                <label>Topic<select :value="activeTopicKey" aria-label="Topic" @change="selectTopic(visibleTopics.find(item => item.key === $event.target.value))"><option value="">All topics</option><option v-for="item in visibleTopics" :key="item.key" :value="item.key">{{ item.topic.replace(/^\d+\.\s*/, '') }}</option></select></label>
                <label>Question status
                    <select v-model="tileFilter" aria-label="Question status" @focus="!generatedCounts && loadGenerated()">
                        <option value="">All statuses</option>
                        <option value="red">Issues</option>
                        <option value="amber">Pending</option>
                        <option value="generated">Generated</option>
                        <option value="green">Approved</option>
                        <option value="black">No PDF</option>
                    </select>
                </label>
            </div>
            <p v-if="generated && generatedError" role="alert">Could not load generated questions. <button @click="loadGenerated">Retry</button></p>
            <p v-else-if="generated && generatedLoading && !generatedCounts" role="status">Loading generated topics…</p>
            <p v-else-if="loading && !starterLessons.length" role="status">Loading lessons…</p>
            <div v-else-if="starterLessons.length" class="lesson-tiles">
                <button v-for="item in starterLessons" :key="item.id" type="button" class="card glass-card lesson-tile"
                    :class="{
                        'generated-tile': generated,
                        'target-met': tileColour(item) === 'green',
                        'needs-validation': tileColour(item) === 'amber',
                        'no-upload': tileColour(item) === 'black',
                    }"
                    :data-lesson-id="generated ? undefined : item.id" :data-pool="generated ? item.id : undefined" :disabled="loading || (!generated && !hasQuestionUpload(item))"
                    :aria-label="`${item.title}, ${tileDescription(item)}`"
                    @click="generated ? openGenerated(item) : openStarterLesson(item)">
                    <strong>{{ item.title }}</strong>
                    <span class="tag" aria-hidden="true">{{ tileCount(item) }}</span>
                </button>
            </div>
            <p v-else-if="!error" class="empty">{{ generated ? 'No generated topics match these filters.' : 'No lessons match these filters.' }}</p>
        </section>
        <section v-if="showStarterLesson && selectedLesson" class="notice" aria-label="Starter lesson progress">
            <strong>{{ selectedLesson.title }} · {{ lessonFull ? selectedLesson.starter_approved : selectedLesson.starter_available }} / {{ starterTarget }} {{ lessonFull ? 'questions approved' : 'questions available' }}</strong>
            <p v-if="!selectedLesson.has_question_pdf && !selectedLesson.has_question_pdf_2">No question PDF is attached to this lesson.</p>
            <p v-else-if="!loading && !lessonSources.length">This PDF needs to finish processing before questions can be saved.</p>
            <div v-if="!lessonEditor && !loading && !lessonComplete" class="coverage-actions">
                <button v-if="lessonSources.length && selectedLesson.starter_available < starterTarget" type="button" :disabled="saving" @click="openLessonEditor()">Create question from PDF</button>
                <button v-if="lessonSources.length && recoveryCandidates.some(item => item.kind === 'rejected')" type="button" :disabled="saving" @click="openLessonEditor(null, 'rejected')">Inspect rejected regions ({{ counts.rejected }})</button>
                <button v-if="lessonSources.length && recoveryCandidates.some(item => item.kind === 'skipped')" type="button" :disabled="saving" @click="openLessonEditor(null, 'skipped')">Inspect skipped pages ({{ counts.skipped }})</button>
            </div>
        </section>
        <div v-if="!showStarterTiles" class="selection-toolbar" :class="{ 'answer-toolbar': answerMode }">
            <button v-if="!answerMode" type="button" :disabled="saving" @click="backToStarterLessons">Back to lessons</button>
            <span v-if="reviewScope === 'all'">{{ selectionSummary }}</span>
            <button v-if="status !== 'corrections' && !showStarterLesson" type="button" :disabled="saving" @click="openFilters">Filter</button>
            <div v-if="answerMode && !loading && (question || page > 1 || page < lastPage)" class="question-navigation">
                <button type="button" :disabled="index === 0 && page === 1" @click="previous">Previous</button>
                <button type="button" :disabled="index >= activeItems.length - 1 && page >= lastPage" @click="next">Next</button>
            </div>
        </div>
        <dialog ref="filterDialog" class="filter-dialog" aria-labelledby="filter-title" @click="closeFilterBackdrop">
            <header><h3 id="filter-title">Choose questions</h3><button type="button" class="filter-close" aria-label="Close filters" @click="filterDialog.close()">Close</button></header>
            <p v-if="filtersLoading" role="status">Updating filters…</p>
            <p v-else-if="filtersError" role="alert">Could not refresh filters. <button type="button" @click="refreshAnswerFilters">Retry</button></p>
            <div v-else class="filters">
                <label>Grade<select :disabled="saving" v-model="grade" @change="answerMode ? changeStarterGrade() : changeFilters()"><option value="">All grades</option><option v-for="g in grades" :key="g.id" :value="g.id">{{ g.name }}</option></select></label>
                <label>Subject<select :disabled="saving" v-model="subject" @change="changeFilters"><option value="">All subjects</option><option v-for="s in answerMode ? starterSubjects : subjects" :key="s.id" :value="s.id">{{ s.name }}</option></select></label>
                <label class="full-field">Topic<select :disabled="saving" :value="activeTopicKey" @change="selectTopic(reviewSelection?.topics.find(item => item.key === $event.target.value))"><option value="">All topics</option><option v-for="item in visibleTopics" :key="item.key" :value="item.key">{{ item.topic.replace(/^\d+\.\s*/, '') }} ({{ answerMode ? item.approved : `${item.available}/${item.target}` }})</option></select></label>
                <label class="full-field">Lesson<select :disabled="saving" v-model="lesson" @change="changeLesson"><option value="">All lessons</option><option v-for="l in visibleLessons" :key="l.id" :value="l.id">{{ l.title }}</option></select></label>
            </div>
            <section v-if="status === 'pending'" class="dialog-section" aria-label="Review layout"><h4>Review layout</h4><nav class="review-tabs"><button :disabled="saving" :aria-pressed="pdfMode" @click="pdfMode = true">By PDF</button><button :disabled="saving" :aria-pressed="!pdfMode" @click="pdfMode = false">One at a time</button></nav></section>
            <section v-if="!answerMode" class="dialog-section" aria-label="PDF processing"><h4>PDF processing</h4><nav class="review-tabs" aria-label="Extraction status"><button v-for="tab in extractionTabs" :key="tab.key" type="button" :disabled="saving" :aria-pressed="status === tab.key" @click="selectStatus(tab.key)">{{ tab.label }} <span>{{ counts[tab.key] || 0 }}</span></button></nav></section>
            <footer><button type="button" :disabled="saving" @click="resetFilters">Reset filters</button><button type="button" class="filter-done" @click="filterDialog.close()">Done</button></footer>
        </dialog>
        <p v-if="isCoverage" class="coverage-intro">{{ status === 'rejected' ? 'Rejected regions' : 'Skipped pages' }} · {{ total }} to inspect</p>
        <section v-if="showStarterLesson && reviewApproved && lessonComplete" aria-labelledby="lesson-review-title">
            <h3 id="lesson-review-title" role="status">All {{ starterTarget }} questions are approved</h3>
            <div class="review-workspace" :class="{ 'has-source': comparisonOpen }">
                <div class="lesson-preview-grid">
                    <article v-for="(item, position) in reviewQuestions" :key="item.id" class="question-card">
                        <div class="card-heading">
                            <h4>Question {{ position + 1 }}</h4>
                            <span v-if="item.status === 'saving_approval'" class="status-label" role="status">Saving approval…</span>
                        </div>
                        <ReviewQuestionContent>
                            <StructuredQuestion :content="item.content" />
                            <QuestionDiagrams v-if="item.content.diagrams?.length" :question-id="item.id" :diagrams="item.content.diagrams" />
                        </ReviewQuestionContent>
                        <button v-if="item.origins.length" type="button" @click="showReviewedSource(position)">Compare original PDF</button>
                        <QuestionAnswerKeyEditor v-if="item.status === 'approved'" :question-id="item.id" />
                    </article>
                </div>
                <aside v-if="comparisonOpen" class="source-card reviewed-source" aria-label="Original PDF">
                    <div class="card-heading"><h3>Original PDF · page {{ origin?.page }}</h3><button type="button" @click="closeSource">Close PDF</button></div>
                    <p v-if="sourceLoading" role="status">Loading PDF…</p>
                    <p v-if="sourceError" role="alert">{{ sourceError }} <button type="button" @click="openSource">Retry PDF</button></p>
                    <PdfDocumentViewer v-if="sourceUrl" :url="sourceUrl" :page-number="origin?.page" />
                </aside>
            </div>
        </section>
        <section v-else-if="showStarterLesson && !loading && lessonComplete" class="empty lesson-complete" aria-labelledby="lesson-complete-title">
            <h3 id="lesson-complete-title" role="status">All {{ starterTarget }} questions are approved</h3>
            <button v-if="reviewQuestions.length" type="button" @click="reviewApproved = true; index = 0">Review approved questions</button>
        </section>
        <p v-else-if="showStarterLesson && !loading && !question && pendingLessonApprovals" class="notice" role="status">Finishing the queued approvals…</p>
        <p v-else-if="showStarterLesson && !loading && !error && !question && !lessonEditor" class="empty">
            {{ lessonFull ? 'Reload this lesson to check for updated review items.' : `Add questions from the PDF to reach ${starterTarget} approved questions.` }}
        </p>
        <LessonQuestionEditor v-else-if="showStarterLesson && (lessonEditor || useLessonReview)" :lesson-id="Number(lesson)" :sources="lessonSources"
            :origin="lessonEditor ? lessonEditor.origin : questionOrigins.find(item => Number(item.lesson_id) === Number(lesson))"
            :question="lessonEditor ? lessonEditor.question : question"
            :recovery-candidates="lessonEditor && !lessonEditor.question ? recoveryCandidates.filter(item => !lessonEditor.kind || item.kind === lessonEditor.kind) : []"
            :review-mode="useLessonReview && !lessonEditor" :review-position="index + 1" :review-total="activeItems.length"
            :sync-lesson="lessonQuestionSaved" :queue-approval="queueLessonApproval"
            :question-number="(selectedLesson?.starter_available ?? 0) + 1"
            @busy="saving = $event" @close="lessonEditor = null" @previous="previous" @next="next" />
        <QuestionCorrectionPanel v-else-if="status === 'corrections'" :initial-id="correctionId" @busy="saving = $event" />
        <PdfQuestionReview v-else-if="status === 'pending' && reviewScope === 'all' && pdfMode" ref="pdfReview" :grade="grade" :subject="subject" :lesson="lesson" :scope="reviewScope" :topic="topic" />
        <p v-else-if="!showStarterTiles && loading" role="status">{{ status === 'approved' ? 'Loading verified questions…' : 'Loading the review queue…' }}</p>
        <div v-else-if="!showStarterTiles && !question && !error" class="empty"><h3>{{ answerMode ? 'No answers awaiting approval here' : isCoverage ? 'No extraction issues match these filters' : status === 'approved' ? 'No verified questions yet' : status === 'reprocessing' ? 'No extractions running' : 'No questions to review' }}</h3><p v-if="!answerMode">{{ status === 'pending' ? 'New and changed questions appear here after their lesson PDFs are processed.' : 'Choose another status or change the filters.' }}</p></div>
        <template v-else-if="!showStarterTiles && question">
            <div v-if="!answerMode" class="question-navigation"><button type="button" :disabled="saving || (index === 0 && page === 1)" @click="previous">Previous</button><span>{{ (page - 1) * 20 + index + 1 }} of {{ showStarterLesson ? activeItems.length : total }}</span><button type="button" :disabled="saving || (index >= activeItems.length - 1 && page >= lastPage)" @click="next">Next</button></div>
            <div class="review-workspace" :class="{ 'has-source': sourceUrl, 'answer-workspace': answerMode }">
                <article class="question-card" :class="{ 'coverage-card': isCoverage }" aria-labelledby="question-heading">
                    <div class="card-heading"><h3 id="question-heading" tabindex="-1">{{ isCoverage ? origin?.lesson_title : answerMode ? 'Question' : 'Extracted question' }}</h3><span v-if="!answerMode" class="status-label">{{ isCoverage ? `Page ${origin?.page} · ${origin?.label}` : statusLabel(question.status) }}</span></div>
                    <section v-if="!isCoverage" class="question-placement" aria-label="Question placement">
                        <dl class="course-details">
                            <div><dt>Grade</dt><dd>{{ questionGrade }}</dd></div>
                            <div><dt>Subject</dt><dd>{{ questionSubject }}</dd></div>
                        </dl>
                        <dl v-for="link in questionLinks" :key="link.lesson_id" class="lesson-details">
                            <div><dt>Topic</dt><dd>{{ link.topic || 'Topic unavailable' }}</dd></div>
                            <div><dt>Lesson</dt><dd>{{ link.lesson_title || 'Lesson unavailable' }}</dd></div>
                        </dl>
                        <p v-if="!questionLinks.length">Source topic and lesson unavailable.</p>
                    </section>
                    <p v-if="question.status === 'review_again'" class="notice" role="status">The extractor returned the same content. It has not been verified. Check the original again before choosing Yes.</p>
                    <p v-if="question.status === 'reprocessing'" class="notice" role="status">Reprocessing the source PDF. This question will need another review when extraction finishes.</p>
                    <p v-if="question.status === 'needs_attention'" class="notice" role="status">This question is missing from the latest extraction. It cannot be approved. Inspect the original; any newly extracted version appears separately.</p>
                    <section v-if="question.coverage" class="coverage-details" aria-label="Extraction issue">
                        <p class="coverage-reason">{{ reasonLabel(question.coverage.reason) }}</p>
                        <ReviewQuestionContent label="Unverified PDF text — not saved" end-label="End of source text">
                            <pre v-if="question.coverage.raw_text" class="coverage-text">{{ question.coverage.raw_text }}</pre>
                            <p v-else class="coverage-empty">No readable text was extracted. Check the original PDF.</p>
                        </ReviewQuestionContent>
                        <div class="coverage-actions"><button type="button" class="retry-extraction" :disabled="saving || ['pending', 'processing'].includes(recovery?.status)" @click="retryExtraction">{{ saving ? 'Queueing…' : recovery?.status === 'pending' ? 'Queued — awaiting worker' : recovery?.status === 'processing' ? 'Processing PDF…' : 'Retry extraction' }}</button><button type="button" :disabled="sourceLoading" @click="sourceUrl ? closeSource() : openSource()">{{ sourceLoading ? 'Loading PDF…' : sourceUrl ? 'Hide original PDF' : 'Compare original PDF' }}</button></div>
                        <form class="coverage-draft" @submit.prevent="draftExtractionIssue">
                            <label v-if="status === 'skipped'">Question number or label on this page<input v-model.trim="draftLabel" maxlength="80" required /></label>
                            <button type="submit" :disabled="saving">Create editable draft</button>
                        </form>
                        <details class="coverage-options"><summary>Extraction details</summary>
                            <p>{{ questionGrade }} · {{ questionSubject }} · {{ origin?.topic }}</p>
                            <p v-if="status === 'skipped'">{{ auditLabel(question.coverage.audit_hint) }}</p>
                            <p v-else-if="question.coverage.rect">The orange outline marks the rejected region in the original PDF.</p>
                            <p>Source text can lose layout, fractions and powers. Retry processes the whole PDF and may return the same result. Recovered questions require approval; counts represent regions/pages, not confirmed missing questions.</p>
                        </details>
                    </section>
                    <ReviewQuestionContent v-else :compact="answerMode">
                        <p v-if="showStarterLesson && !questionDisplayable" role="alert">Check this question against the original PDF and rewrite it.</p>
                        <StructuredQuestion v-else :content="question.content" :fit-maths="answerMode" />
                        <QuestionDiagrams v-if="question.content.diagrams?.length" :key="question.id" :question-id="question.id" :diagrams="question.content.diagrams" @ready="diagramsReady = $event" />
                    </ReviewQuestionContent>
                    <div v-if="!isCoverage && !answerMode" class="source-controls"><label v-if="questionOrigins.length > 1">Original sheet<select v-model="originIndex" :disabled="sourceLoading" @change="comparisonOpen && openSource()"><option v-for="(origin, n) in questionOrigins" :key="`${origin.source_id}-${origin.page}`" :value="n">{{ origin.lesson_title }} · page {{ origin.page }}</option></select></label><span v-else-if="origin" class="source-page">Original PDF · page {{ origin.page }}</span><button type="button" :disabled="sourceLoading" @click="sourceUrl ? closeSource() : openSource()">{{ sourceLoading ? 'Loading PDF…' : sourceUrl ? 'Close original PDF' : 'Compare original PDF' }}</button></div>
                    <button v-if="showStarterLesson && lessonSources.length && (canDecide || question.status === 'needs_correction')" type="button" :disabled="saving" @click="openLessonEditor(question)">Correct from PDF</button>
                    <p v-if="sourceError" class="error" role="alert">{{ sourceError }} <button type="button" @click="openSource">Retry PDF</button></p>
                    <template v-if="canDecide && (!showStarterLesson || questionDisplayable)">
                        <details class="note-options"><summary>Describe the correction needed <span>(optional){{ note ? ' · Note added' : '' }}</span></summary><label class="review-note">What looks wrong?<textarea v-model="note" rows="2" maxlength="1000" placeholder="For example: denominator missing, wrong sign, incomplete instructions" /></label></details>
                        <div class="decision-bar"><p class="decision-prompt">Does this match the original question?</p>
                        <div class="decisions"><button type="button" class="yes" :disabled="saving || (question.content.diagrams?.length && !diagramsReady)" @click="decide(true)">{{ saving ? 'Saving…' : 'Yes, correct' }}</button><button type="button" class="no" :disabled="saving" @click="flagForCorrection">Flag for correction</button></div>
                        </div>
                    </template>
                    <template v-else-if="question.status === 'approved' && !answerMode">
                        <p class="verified">Verified. This exact question will not be asked again.</p>
                        <QuestionAnswerKeyEditor :key="question.id" :question-id="question.id" />
                    </template>
                    <p v-else-if="question.status === 'saving_approval'" role="status">Saving approval…</p>
                </article>
                <aside v-if="answerMode" class="question-card answer-card" aria-label="Answer">
                    <QuestionAnswerKeyEditor :key="question.id" :question-id="question.id" inline-review :preloaded="activeAnswerPreload"
                        :approval-pending="!!activeApproval && activeApproval.status !== 'failed'"
                        :failed-draft="activeApproval?.status === 'failed' ? activeApproval.draft?.answer : null"
                        @queue-approval="queueAnswerApproval" @already-approved="removeApprovedAnswer" />
                </aside>
                <aside v-if="sourceUrl" class="source-card" aria-label="Original PDF"><h3>Original PDF · page {{ origin?.page }}</h3><a :href="sourceUrl" target="_blank" rel="noopener">Open full PDF to zoom</a><PdfDocumentViewer :url="sourceUrl" :page-number="origin?.page" :focus-rect="question.coverage?.rect" /></aside>
            </div>
        </template>
    </section>
</template>

<script setup>
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import api from '../../api';
import QuestionReviewSaveStatus from './QuestionReviewSaveStatus.vue';
import { useQuestionReviewSaves } from '../../composables/questionReviewSaves';
import { prefetchAnswer, useAnswerApprovalQueue } from '../../composables/answerReview';
const PracticeReview = defineAsyncComponent(() => import('./PracticeReview.vue'));
const props = defineProps({ answerMode: Boolean });
const emit = defineEmits(['review-counts']);
const reviewSaves = useQuestionReviewSaves();
const { jobs: answerJobs, enqueue: enqueueAnswer, retry: retryAnswer, acknowledgement: answerSaved } = useAnswerApprovalQueue();
const pendingAnswers = computed(() => answerJobs.value.filter(job => job.status !== 'failed').length);
const failedAnswers = computed(() => answerJobs.value.filter(job => job.status === 'failed'));
const activeAnswerPreload = ref(null);
const filtersLoading = ref(false), filtersError = ref(false);
let answerFiltersStale = false;
let preparedAnswer, preparedPage;
const reviewedAnswers = new Set();
let saveRefresh;
watch(() => reviewSaves.pending.value.length, (count, previous) => {
    if (count > previous && showStarterLesson.value) {
        items.value = showQueuedApprovals(items.value);
        index.value = Math.max(0, Math.min(index.value, activeItems.value.length - 1));
    }
    if (count || !previous) return;
    clearTimeout(saveRefresh);
    saveRefresh = setTimeout(() => { if (!reviewSaves.pending.value.length) load(true); }, showStarterLesson.value ? 0 : 300);
});
onBeforeUnmount(() => clearTimeout(saveRefresh));
async function reviewFailedSave(job) {
    grade.value = ''; subject.value = ''; topic.value = ''; status.value = 'pending'; page.value = 1;
    if (job.kind === 'approve-question') {
        const item = lessons.value.find(entry => entry.id === job.lessonId);
        if (!item) return load(true);
        reviewScope.value = 'starter';
        await openStarterLesson(item);
        const position = activeItems.value.findIndex(entry => entry.id === job.questionId);
        if (position >= 0) index.value = position;
        return;
    }
    reviewScope.value = 'all'; lesson.value = job.lessonId; pdfMode.value = true;
    load(); await nextTick(); await pdfReview.value?.reload(job.sourceId);
}
import StructuredQuestion from '../common/StructuredQuestion.vue';
import ReviewQuestionContent from './ReviewQuestionContent.vue';
import { mathMarkup } from '../../../../scripts/questions/structured-maths.mjs';
const LessonQuestionEditor = defineAsyncComponent(() => import('./LessonQuestionEditor.vue'));
const QuestionCorrectionPanel = defineAsyncComponent(() => import('./QuestionCorrectionPanel.vue'));
const QuestionAnswerKeyEditor = defineAsyncComponent(() => import('./QuestionAnswerKeyEditor.vue'));
const PdfQuestionReview = defineAsyncComponent(() => import('./PdfQuestionReview.vue'));
const pdfMode = ref(true), pdfReview = ref(null);
const PdfDocumentViewer = defineAsyncComponent(() => import('../common/PdfDocumentViewer.vue'));
const QuestionDiagrams = defineAsyncComponent(() => import('./QuestionDiagrams.vue'));
const diagramsReady = ref(false);
const items = ref([]), counts = ref({}), grades = ref([]), subjects = ref([]), lessons = ref([]);
const grade = ref(''), subject = ref(''), lesson = ref(''), status = ref(props.answerMode ? 'approved' : 'pending');
const tileFilter = ref('amber');
const generated = computed(() => tileFilter.value === 'generated');
const generatedCounts = ref(null), generatedTopic = ref(null);
const generatedError = ref(false), generatedLoading = ref(false);
async function loadGenerated() {
    if (generatedLoading.value) return;
    generatedLoading.value = true;
    generatedError.value = false;
    try {
        const { data } = await api.get('/admin/generation-report/lessons', { timeout: 60000, background: true });
        generatedCounts.value = data.lessons;
    } catch { generatedError.value = true; }
    finally { generatedLoading.value = false; }
}
watch(generated, async enabled => {
    if (!enabled) return;
    if (!generatedCounts.value && !generatedLoading.value) await loadGenerated();
    if (generatedCounts.value && topic.value && !generatedTopics.value.some(group => group.topic === topic.value)) topic.value = '';
});
function openGenerated(item) {
    generatedTopic.value = item;
}
async function closeGenerated() {
    const id = generatedTopic.value.id;
    generatedTopic.value = null;
    await nextTick();
    document.querySelector('.generated-tile[data-pool="' + id + '"]')?.focus();
}
const reviewScope = ref(props.answerMode ? 'all' : 'starter'), reviewSelection = ref(null), topic = ref('');
const starterLessonOpen = ref(false);
const lessonEditor = ref(null), lessonSources = ref([]), suggestedPage = ref(null), recoveryCandidates = ref([]);
const reviewApproved = ref(false);
const showStarterTiles = computed(() => status.value === 'pending' && reviewScope.value === 'starter' && !starterLessonOpen.value);
const showStarterLesson = computed(() => status.value === 'pending' && reviewScope.value === 'starter' && starterLessonOpen.value);
const starterTarget = computed(() => reviewSelection.value?.target_per_topic || 5);
const hasQuestionUpload = item => item.has_question_pdf || item.has_question_pdf_2;
function tileColour(item) {
    if (generated.value) return 'generated';
    if (!hasQuestionUpload(item)) return 'black';
    if (item.starter_available < starterTarget.value) return 'red';
    return item.starter_approved >= starterTarget.value ? 'green' : 'amber';
}
function tileCount(item) {
    if (generated.value) return item.pending;
    const colour = tileColour(item);
    if (colour === 'black') return '×';
    return colour === 'amber' ? starterTarget.value - item.starter_approved : item.starter_available;
}
function tileDescription(item) {
    if (generated.value) return tileCount(item) + ' generated questions pending';
    const colour = tileColour(item);
    if (colour === 'black') return 'no question PDF uploaded';
    if (colour === 'amber') return `${tileCount(item)} left to approve`;
    return `${item.starter_available} of ${starterTarget.value} Starter bank questions, ${item.starter_approved} approved`;
}
function selectTopic(item) {
    topic.value = item?.topic || '';
    if (item) { grade.value = item.grade_id; subject.value = item.subject_id; }
    lesson.value = ''; starterLessonOpen.value = false; page.value = 1; load();
}
function changeLesson() { starterLessonOpen.value = false; if (!props.answerMode) topic.value = ''; page.value = 1; load(); }
async function openStarterLesson(item) {
    if (!hasQuestionUpload(item)) return;
    closeSource();
    lessonEditor.value = null; lessonSources.value = []; items.value = [];
    reviewApproved.value = false;
    lesson.value = item.id; starterLessonOpen.value = true; page.value = 1;
    await load();
    if (showStarterLesson.value && !question.value && selectedLesson.value?.starter_available < starterTarget.value) openLessonEditor();
    await nextTick();
    document.getElementById('question-heading')?.focus();
}
async function backToStarterLessons() {
    const lessonId = lesson.value;
    closeSource();
    lessonEditor.value = null; reviewApproved.value = false;
    lesson.value = ''; starterLessonOpen.value = false; reviewScope.value = 'starter'; status.value = 'pending'; page.value = 1;
    await load();
    await nextTick();
    document.querySelector(`.lesson-tile[data-lesson-id="${lessonId}"]`)?.focus();
}
const page = ref(1), lastPage = ref(1), total = ref(0), index = ref(0), originIndex = ref(0);
const loading = ref(false), saving = ref(false), error = ref(''), message = ref(''), note = ref('');
const sourceUrl = ref(''), sourceLoading = ref(false), sourceError = ref('');
const comparisonOpen = ref(false);
let openedSourceKey = '', sourceRequest = null;
const recovery = ref(null), recoveryChecking = ref(false), recoveryError = ref('');
const recoveryNotice = ref(null), filterDialog = ref(null);
function resetFilters() { grade.value = ''; subject.value = ''; topic.value = ''; lesson.value = ''; starterLessonOpen.value = false; page.value = 1; load(); }
function closeFilterBackdrop(event) { if (event.target !== filterDialog.value) return; const box = filterDialog.value.getBoundingClientRect(); if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) filterDialog.value.close(); }
const queuedLong = computed(() => recovery.value?.status === 'pending' && Date.now() - Date.parse(recovery.value.requested_at || '') > 30000);
const countsUnchanged = computed(() => recovery.value && recovery.value.question_count === recovery.value.before_count
    && recovery.value.rejected_count === recovery.value.before_rejected && recovery.value.skipped_count === recovery.value.before_skipped);
const recoveryActive = computed(() => ['pending', 'processing'].includes(recovery.value?.status)
    || (recovery.value?.status === 'failed' && recovery.value.retry_scheduled));
const correctionId = ref(''), draftLabel = ref('');
function selectStatus(value) {
    correctionId.value = '';
    items.value = []; index.value = 0;
    status.value = value; page.value = 1; filterDialog.value?.close(); load();
}
function openVerified() {
    generatedTopic.value = null;
    reviewScope.value = 'all';
    starterLessonOpen.value = false;
    lessonEditor.value = null;
    reviewApproved.value = false;
    selectStatus('approved');
}
let loadSerial = 0, sourceSerial = 0, poll;
const extractionTabs = [{ key: 'reprocessing', label: 'Reprocessing' }, { key: 'rejected', label: 'Rejected regions' }, { key: 'skipped', label: 'Skipped pages' }];
const isCoverage = computed(() => ['rejected', 'skipped'].includes(status.value));
const reviewQuestions = computed(() => items.value.filter(item => ['approved', 'saving_approval'].includes(item.status)));
const activeItems = computed(() => {
    if (!showStarterLesson.value) return items.value;
    return reviewApproved.value ? reviewQuestions.value
        : items.value.filter(item => ['pending', 'review_again', 'needs_correction'].includes(item.status));
});
const question = computed(() => activeItems.value[index.value]);
const activeApproval = computed(() => answerJobs.value.find(job => job.questionId === question.value?.id));
const pendingLessonApprovals = computed(() => items.value.some(item => item.status === 'saving_approval'));
const questionDisplayable = computed(() => {
    const content = question.value?.content;
    if (content?.text?.trim()) return true;
    try { return !!content?.math && !!mathMarkup(content.math); } catch { return false; }
});
const questionGrade = computed(() => grades.value.find(g => Number(g.id) === Number(question.value?.grade_id))?.name || 'Grade unavailable');
const questionSubject = computed(() => subjects.value.find(s => Number(s.id) === Number(question.value?.subject_id))?.name || 'Subject unavailable');
const questionLinks = computed(() => [...new Map((question.value?.origins || []).map(link => [link.lesson_id, link])).values()]);
const questionOrigins = computed(() => question.value?.origins || []);
const origin = computed(() => questionOrigins.value[originIndex.value]);
const canDecide = computed(() => question.value?.current && ['pending', 'review_again'].includes(question.value?.status));
const visibleLessons = computed(() => lessons.value.filter(l => (!grade.value || Number(l.grade_id) === Number(grade.value))
    && (!subject.value || Number(l.subject_id) === Number(subject.value)) && (!props.answerMode || !topic.value || l.topic === topic.value)));
const starterSubjects = computed(() => {
    const subjectIds = new Set(lessons.value.filter(item => !grade.value || Number(item.grade_id) === Number(grade.value))
        .map(item => Number(item.subject_id)));
    return subjects.value.filter(item => subjectIds.has(Number(item.id)));
});
// Pool IDs encode the source grade, subject and topic. A topic can span multiple lessons.
const generatedTopics = computed(() => {
    const groups = new Map();
    for (const item of visibleLessons.value) {
        const counts = generatedCounts.value?.[item.id];
        if (!counts || !item.topic) continue;
        if (!groups.has(counts.pool)) {
            const course = [grades.value.find(g => Number(g.id) === Number(item.grade_id))?.name,
                subjects.value.find(s => Number(s.id) === Number(item.subject_id))?.name].filter(Boolean).join(' · ');
            const name = item.topic.replace(/^\d+\.\s*/, '');
            groups.set(counts.pool, {
                id: counts.pool, course, topic: item.topic, pending: 0, lessons: {},
                grade_id: Number(item.grade_id), subject_id: Number(item.subject_id),
                title: grade.value && subject.value ? name : [course, name].filter(Boolean).join(' · '),
            });
        }
        const group = groups.get(counts.pool);
        group.lessons[item.id] = item.title;
        group.pending += counts.pending;
    }
    return [...groups.values()].sort((a,b) => a.topic.localeCompare(b.topic, undefined, { numeric: true }));
});
const starterLessons = computed(() => generated.value
    ? generatedTopics.value.filter(item => !topic.value || item.topic === topic.value)
    : visibleLessons.value.filter(item => (!topic.value || item.topic === topic.value)
        && Number.isInteger(item.starter_available) && (!tileFilter.value || tileColour(item) === tileFilter.value))
    .sort((a, b) => a.title.localeCompare(b.title, undefined, { numeric: true })));
const selectedLesson = computed(() => lessons.value.find(item => Number(item.id) === Number(lesson.value)));
const lessonFull = computed(() => selectedLesson.value?.starter_available >= starterTarget.value);
const lessonComplete = computed(() => selectedLesson.value?.starter_approved >= starterTarget.value);
const useLessonReview = computed(() => Boolean(question.value) && (lessonFull.value || question.value.status === 'needs_correction'));
const visibleTopics = computed(() => (reviewSelection.value?.topics || []).filter(item =>
    (!generated.value || !showStarterTiles.value || generatedTopics.value.some(group =>
        group.grade_id === Number(item.grade_id) && group.subject_id === Number(item.subject_id) && group.topic === item.topic)) && (!grade.value || item.grade_id === Number(grade.value))
    && (!subject.value || item.subject_id === Number(subject.value)) && (!props.answerMode || item.topic.trim() !== '')));
const activeTopicKey = computed(() => topic.value ? visibleTopics.value.find(item => item.topic === topic.value)?.key || '' : '');
const selectionSummary = computed(() => [grades.value.find(g => Number(g.id) === Number(grade.value))?.name, subjects.value.find(s => Number(s.id) === Number(subject.value))?.name, topic.value?.replace(/^\d+\.\s*/, '') || 'All topics', lessons.value.find(l => Number(l.id) === Number(lesson.value))?.title].filter(Boolean).join(' / '));
const statusLabel = value => ({ pending: 'Needs review', approved: 'Verified', reprocessing: 'Reprocessing', review_again: 'Review again', needs_attention: 'Needs attention', rejected: 'Not extracted', skipped: 'Page inspection needed' })[value] || value;
const reasonLabel = value => ({ unsupported_multiline_maths: 'The maths spans multiple lines the extractor cannot interpret safely.', ambiguous_superscript: 'The position or meaning of a power is unclear.', unsupported_text_or_symbol: 'Some text or symbols are not supported by the extractor.', ambiguous_fraction: 'The numerator and denominator could not be identified reliably.', empty_question: 'No usable question content was recognised.', no_exercise_heading: 'No recognised exercise heading was found.', mixed_revision_exercise: 'The page contains a mixed revision exercise excluded by the current rules.', no_question_boundaries: 'The extractor could not find reliable question boundaries.', worked_examples_or_revision: 'The page matched the worked-example or revision exclusion rule.', worked_examples_or_solutions: 'The page matched the worked-example or solution exclusion rule.', ambiguous_columns: 'The page columns could not be separated reliably.', invalid_regions: 'The detected question regions were not usable.', unsupported_list_maths: 'This question contains a list of expressions that the extractor cannot represent safely yet.', continuation_not_confirmed: 'This page could not be safely matched to the preceding exercise.', new_instructions_without_heading: 'New instructions were detected without a recognised exercise heading.' })[value] || String(value).replaceAll('_', ' ');
const auditLabel = value => ({ question_markers_found: 'Question labels were detected. Check this page for missing questions.', exercise_heading_found: 'An exercise heading was detected. Check the full page for questions.', examples_or_revision: 'Example, solution or revision text was detected. The page still needs inspection.', no_readable_text: 'No readable PDF text was found. The page may need OCR.', possible_cover: 'This may be a cover or heading page. Confirm using the original.', inspection_required: 'The page has not been classified. Inspect the original.' })[value] || 'Inspect the original page.';

function reviewParams(pageNumber) {
    return {
        grade_id: grade.value || undefined, subject_id: subject.value || undefined, lesson_id: lesson.value || undefined,
        status: status.value === 'corrections' ? 'pending' : status.value, page: pageNumber, review_scope: reviewScope.value,
        topic: topic.value || undefined,
        answer_review: props.answerMode ? 1 : undefined,
        starter_view: showStarterTiles.value ? 'overview' : starterLessonOpen.value && reviewScope.value === 'starter' ? 'lesson' : undefined,
    };
}

function fetchReview(params, background = false) {
    return api.get('/admin/question-reviews', { timeout: 30000, params, background });
}

function applyFilterOptions(data) {
    reviewSelection.value = data.selection || null;
    grades.value = [...data.grades].sort((a, b) => a.name.localeCompare(b.name, undefined, { numeric: true }));
    subjects.value = data.subjects;
    lessons.value = data.lessons;
}

function openFilters() {
    filterDialog.value.showModal();
    if (props.answerMode && answerFiltersStale) refreshAnswerFilters();
}

async function refreshAnswerFilters() {
    if (filtersLoading.value) return;
    filtersLoading.value = true;
    filtersError.value = false;
    answerFiltersStale = false;
    try {
        const { data } = await fetchReview(reviewParams(1), true);
        applyFilterOptions(data);
    } catch {
        answerFiltersStale = true;
        filtersError.value = true;
    } finally {
        filtersLoading.value = false;
    }
}

async function load(silent = false, correctionChanged = false, direction = 1) {
    if (status.value === 'corrections' && !correctionChanged) return;
    const serial = ++loadSerial, previousId = question.value?.id;
    if (!silent) loading.value = true;
    error.value = '';
    try {
        const params = reviewParams(page.value);
        const preloaded = props.answerMode && preparedPage?.signature === JSON.stringify(params) ? preparedPage.promise : null;
        if (preloaded) preparedPage = null;
        const { data } = (await preloaded) || await fetchReview(params);
        if (serial !== loadSerial) return;
        if (data.notification_counts) emit('review-counts', data.notification_counts);
        if (showStarterLesson.value) {
            lessonSources.value = data.lesson_sources || [];
            suggestedPage.value = data.suggested_page;
            recoveryCandidates.value = data.recovery_candidates || [];
        }
        applyFilterOptions(data);
        items.value = props.answerMode ? data.data.filter(item => !reviewedAnswers.has(item.id)) : showQueuedApprovals(data.data);
        counts.value = data.counts;
        if (showStarterLesson.value && !lessonComplete.value) {
            if (reviewApproved.value) closeSource();
            reviewApproved.value = false;
        }
        total.value = data.total; lastPage.value = data.last_page;
        const acknowledgement = reviewSaves.result.value;
        const selectedId = acknowledgement && acknowledgement.job.questionId === previousId
            ? acknowledgement.data.id || previousId : previousId;
        const previousIndex = activeItems.value.findIndex(q => q.id === selectedId);
        index.value = silent && previousIndex >= 0 ? previousIndex : 0;
        if (page.value > lastPage.value) { page.value = lastPage.value; return load(); }
        const nextPage = page.value + direction;
        if (props.answerMode && !items.value.length && total.value && nextPage >= 1 && nextPage <= lastPage.value) {
            page.value = nextPage;
            return load(silent, correctionChanged, direction);
        }
    } catch (e) { if (serial === loadSerial) error.value = e.response?.data?.message || 'Could not load questions. Try again.'; }
    finally { if (serial === loadSerial) loading.value = false; }
}
function changeFilters() { topic.value = ''; lesson.value = ''; starterLessonOpen.value = false; page.value = 1; load(); }
function changeStarterGrade() {
    if (!starterSubjects.value.some(item => Number(item.id) === Number(subject.value))) subject.value = '';
    changeFilters();
}
function resetSource() {
    sourceSerial++; sourceRequest?.abort();
    if (sourceUrl.value) URL.revokeObjectURL(sourceUrl.value);
    sourceUrl.value = ''; sourceLoading.value = false; sourceError.value = ''; openedSourceKey = '';
}
function closeSource() { comparisonOpen.value = false; resetSource(); }
function showReviewedSource(position) {
    index.value = position;
    originIndex.value = Math.max(0, questionOrigins.value.findIndex(item => Number(item.lesson_id) === Number(lesson.value)));
    openSource();
}
function openLessonEditor(question = null, kind = '') {
    if (!lessonSources.value.length) return;
    closeSource();
    const origin = question
        ? question.origins.find(item => lessonSources.value.some(source => source.id === item.source_id))
        : kind ? recoveryCandidates.value.find(item => item.kind === kind) : suggestedPage.value;
    lessonEditor.value = { question, origin, kind };
}
function questionWithPendingApproval(item, content) {
    return { ...item, status: 'saving_approval', content: content ? { ...content, diagrams: item.content.diagrams } : item.content };
}
function showQueuedApprovals(questions) {
    const pending = new Map(reviewSaves.pending.value.filter(job => job.kind === 'approve-question').map(job => [job.questionId, job]));
    return questions.map(item => {
        const job = pending.get(item.id);
        return job && item.status !== 'approved' ? questionWithPendingApproval(item, job.content) : item;
    });
}
function queueLessonApproval(item, content) {
    const source = item.origins.find(entry => Number(entry.lesson_id) === Number(lesson.value));
    if (!source) throw new Error('The question source is unavailable. Reopen the lesson.');
    const queued = reviewSaves.enqueue({ kind: 'approve-question', sourceId: source.source_id, lessonId: source.lesson_id,
        label: source.lesson_title, questionId: item.id, revision: item.revision, content, correction: item.status === 'needs_correction' });
    if (!queued) throw new Error('This approval is already queued. Check its save status.');
    items.value = items.value.map(entry => entry.id === item.id ? questionWithPendingApproval(entry, content) : entry);
    if (showStarterLesson.value) index.value = Math.max(0, Math.min(index.value, activeItems.value.length - 1));
}
async function lessonQuestionSaved(id) {
    const wasCorrection = !!lessonEditor.value?.question;
    message.value = 'Question saved for review.';
    await load(true);
    if (wasCorrection || selectedLesson.value?.starter_available >= starterTarget.value) {
        saving.value = false;
        lessonEditor.value = null;
        const replacement = activeItems.value.findIndex(item => item.id === id);
        if (replacement >= 0) index.value = replacement;
    }
}
async function openSource() {
    if (!origin.value) return;
    comparisonOpen.value = true;
    const selected = origin.value;
    const key = `${selected.lesson_id}:${selected.slot}`;
    if (key === openedSourceKey && (sourceUrl.value || sourceLoading.value)) return;
    resetSource();
    const serial = ++sourceSerial;
    openedSourceKey = key;
    sourceRequest = new AbortController();
    sourceLoading.value = true; sourceError.value = '';
    try {
        const { data } = await api.get(`/lessons/${selected.lesson_id}/pdf/${selected.slot}`, { responseType: 'blob', timeout: 60000, signal: sourceRequest.signal });
        if (serial !== sourceSerial) return;
        sourceUrl.value = URL.createObjectURL(data);
    } catch { if (serial === sourceSerial) sourceError.value = 'The original PDF could not be loaded.'; }
    finally { if (serial === sourceSerial) sourceLoading.value = false; }
}
async function decide(approved) {
    if (saving.value || !canDecide.value) return;
    if (approved && question.value.content.diagrams?.length && !diagramsReady.value) return;
    if (approved && showStarterLesson.value) {
        try { queueLessonApproval(question.value); }
        catch (e) { error.value = e.message; }
        return;
    }
    saving.value = true; error.value = ''; message.value = '';
    try {
        await api.put(`/admin/question-reviews/${question.value.id}`, { approved, revision: question.value.revision, note: note.value || null });
        message.value = approved ? 'Verified. This exact question is approved once.' : 'Reprocessing requested. The result will need another review; it will not be approved automatically.';
        await load(); await nextTick(); document.getElementById('question-heading')?.focus();
    } catch (e) { error.value = e.response?.data?.message || 'Could not save your review. Try again.'; }
    finally { saving.value = false; }
}
async function flagForCorrection() {
    if (saving.value || !canDecide.value) return;
    saving.value = true; error.value = ''; message.value = '';
    try {
        await api.post(`/admin/question-reviews/${question.value.id}/flag`, { revision: question.value.revision, reason: note.value || null });
        message.value = 'Flag saved. Open Needs correction to edit it.';
        await load();
    } catch (e) { error.value = e.response?.data?.message || 'Could not save the flag. Try again.'; }
    finally { saving.value = false; }
}
async function draftExtractionIssue() {
    if (saving.value || !question.value?.coverage) return;
    saving.value = true; error.value = ''; message.value = '';
    try {
        const { data } = await api.post(`/admin/question-reviews/issues/${question.value.id}/draft`, {
            revision: question.value.coverage.source_revision, label: draftLabel.value || undefined,
        }, { timeout: 30000 });
        correctionId.value = data.id;
        status.value = 'corrections';
        message.value = 'Draft opened in Needs correction.';
        load(true, true);
    } catch (e) { error.value = e.response?.data?.message || 'Could not create the draft.'; }
    finally { saving.value = false; }
}
async function retryExtraction() {
    if (saving.value || !question.value?.coverage || ['pending', 'processing'].includes(recovery.value?.status)) return;
    saving.value = true; error.value = ''; message.value = ''; recoveryError.value = '';
    try {
        const { data } = await api.post(`/admin/question-reviews/issues/${question.value.id}/retry`, { revision: question.value.coverage.source_revision });
        recovery.value = data;
        saving.value = false;
        await nextTick();
        recoveryNotice.value?.focus({ preventScroll: true });
        recoveryNotice.value?.scrollIntoView({ block: 'start' });
        await load();
        await checkRecovery();
    } catch (e) { error.value = e.response?.data?.message || 'Could not queue extraction. Try again.'; }
    finally { saving.value = false; }
}
async function checkRecovery() {
    if (!recovery.value || recoveryChecking.value) return;
    const job = recovery.value;
    recoveryChecking.value = true; recoveryError.value = '';
    try {
        const { data } = await api.get(`/admin/lessons/${job.lesson_id}/question-bank`);
        if (recovery.value?.lesson_id !== job.lesson_id || recovery.value?.revision !== job.revision) return;
        const source = data.sources.find(s => s.slot === job.slot);
        if (!source || source.revision > job.revision) recovery.value = { ...job, status: 'superseded' };
        else if (source.revision === job.revision) {
            recovery.value = { ...job, ...source };
            if (['processed', 'processed_with_issues'].includes(source.status) && !['processed', 'processed_with_issues'].includes(job.status)) await load();
        }
    } catch { recoveryError.value = 'Progress could not be checked. Try again.'; }
    finally { recoveryChecking.value = false; }
}
function reviewRecovered() { topic.value = ''; reviewScope.value = 'all'; grade.value = ''; subject.value = ''; lesson.value = recovery.value.lesson_id; status.value = 'pending'; page.value = 1; load(); }
function previous() { if (index.value > 0) index.value--; else if (page.value > 1) { page.value--; load(false, false, -1); } }
function next() { if (index.value < activeItems.value.length - 1) index.value++; else if (page.value < lastPage.value) { page.value++; load(); } }
function queueAnswerApproval(approval) {
    const position = (page.value - 1) * 20 + index.value + 1;
    const label = `${origin.value?.lesson_title || 'Question'} · ${position}`;
    if (enqueueAnswer({ ...approval, label, filters: reviewParams(page.value) })) next();
}
function removeApprovedAnswer(id) {
    answerFiltersStale = true;
    reviewedAnswers.add(id);
    const currentId = question.value?.id;
    items.value = items.value.filter(item => item.id !== id);
    const currentIndex = activeItems.value.findIndex(item => item.id === currentId);
    index.value = currentIndex >= 0 ? currentIndex : Math.max(0, Math.min(index.value, activeItems.value.length - 1));
    if (!loading.value && !items.value.length && page.value < lastPage.value) next();
}
watch(answerSaved, saved => { if (props.answerMode && saved) removeApprovedAnswer(saved.questionId); });
async function reviewFailedAnswer(job) {
    const filters = job.filters;
    if (JSON.stringify(reviewParams(page.value)) !== JSON.stringify(filters)) {
        grade.value = filters.grade_id || '';
        subject.value = filters.subject_id || '';
        lesson.value = filters.lesson_id || '';
        topic.value = filters.topic || '';
        page.value = filters.page;
        await load();
    }
    const position = activeItems.value.findIndex(item => item.id === job.questionId);
    if (position >= 0) index.value = position;
    else error.value = 'This question is no longer in the approved list.';
}
function prepareAnswer(id) {
    if (preparedAnswer?.id === id || answerJobs.value.some(job => job.questionId === id)) return;
    preparedAnswer = { id, promise: prefetchAnswer(id) };
}
watch(() => question.value?.id, () => {
    note.value = ''; draftLabel.value = ''; diagramsReady.value = false;
    if (props.answerMode) {
        activeAnswerPreload.value = preparedAnswer?.id === question.value?.id ? preparedAnswer.promise : null;
        const nextItem = activeItems.value[index.value + 1];
        if (nextItem) prepareAnswer(nextItem.id);
        else if (question.value && page.value < lastPage.value) {
            const params = reviewParams(page.value + 1);
            const signature = JSON.stringify(params);
            if (preparedPage?.signature !== signature) {
                const preload = { signature };
                preload.promise = fetchReview(params, true).then(response => {
                    const first = response.data.data[0];
                    if (first && (preparedPage === preload || page.value === params.page)) prepareAnswer(first.id);
                    return response;
                }).catch(() => null);
                preparedPage = preload;
            }
        }
        return;
    }
    originIndex.value = Math.max(0, questionOrigins.value.findIndex(item => Number(item.lesson_id) === Number(lesson.value)));
    if (showStarterLesson.value && !useLessonReview.value && question.value && !questionDisplayable.value && !lessonEditor.value) {
        openLessonEditor(question.value);
        return;
    }
    if (question.value && (isCoverage.value || comparisonOpen.value)) openSource();
});
watch(status, () => { if (!isCoverage.value) closeSource(); });
watch(recovery, job => {
    try { if (job && recoveryActive.value) sessionStorage.setItem('question-extraction-recovery', JSON.stringify(job)); else sessionStorage.removeItem('question-extraction-recovery'); } catch { /* Status remains available in the current view. */ }
});
onMounted(() => {
    if (props.answerMode) {
        load();
        return;
    }
    try {
        const job = JSON.parse(sessionStorage.getItem('question-extraction-recovery') || 'null');
        if (job && Number.isInteger(job.lesson_id) && Number.isInteger(job.revision) && ['question', 'question2'].includes(job.slot)) recovery.value = job;
    } catch { /* Ignore an invalid browser draft. */ }
    load(); if (recoveryActive.value) checkRecovery();
    poll = setInterval(() => { if (recoveryActive.value) checkRecovery(); if (counts.value.reprocessing && !saving.value && !loading.value) load(true); }, 5000);
});
onBeforeUnmount(() => { loadSerial++; clearInterval(poll); closeSource(); });
</script>

<style scoped>
.filters.starter-filters { max-width:940px; margin:16px 0; grid-template-columns:repeat(4,minmax(0,1fr)); }
.filters.starter-filters > label:last-child { grid-column:auto; }
.lesson-tiles { display:grid; grid-template-columns:repeat(auto-fill,minmax(min(100%,170px),1fr)); gap:12px; }
.lesson-tile.card.glass-card {
    --lesson-tone:#f87171;
    display:flex; flex-direction:column; align-items:flex-start; justify-content:space-between; gap:10px;
    min-width:0; min-height:82px; padding:12px 14px; border-inline-start:3px solid var(--lesson-tone);
    text-align:start; background:var(--app-glass); border-radius:var(--app-radius);
}
.lesson-tile.card.glass-card.target-met { --lesson-tone:#4ade80; }
.lesson-tile.card.glass-card.needs-validation { --lesson-tone:#fbbf24; }
.lesson-tile.card.glass-card:not(:disabled):hover { transform:translateY(-2px); background:var(--app-glass-hover); border-inline-start-color:var(--lesson-tone); }
.lesson-tile.card.glass-card:disabled:hover { transform:none; box-shadow:var(--app-shadow); }
.lesson-tile.card.glass-card.no-upload {
    --lesson-tone:var(--app-muted);
    background:#050608; border-color:var(--app-border); opacity:1; cursor:default;
}
.lesson-tile.no-upload strong { color:var(--app-muted); }
.lesson-tile strong { color:var(--app-text); font-size:.86rem; line-height:1.25; overflow-wrap:anywhere; }
.lesson-tile .tag {
    align-self:flex-end; min-width:1.65rem; border-radius:999px; font-weight:650; font-variant-numeric:tabular-nums;
    color:var(--lesson-tone); background:color-mix(in srgb,var(--lesson-tone) 13%,transparent);
}
@media (max-width:580px) {
    .filters.starter-filters { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .lesson-tiles { grid-template-columns:repeat(2,minmax(0,1fr)); }
}
.selection-toolbar { display:flex; align-items:center; justify-content:space-between; gap:12px; margin:8px 0; }.selection-toolbar>span { min-width:0; font-size:.8rem; color:var(--app-muted); overflow-wrap:anywhere; }.selection-toolbar>button { flex-shrink:0; min-height:44px; }
.filter-dialog { box-sizing:border-box; width:min(520px,calc(100% - 24px)); max-height:calc(100dvh - 32px); margin:auto; padding:20px; border:1px solid var(--app-border); border-radius:14px; background:var(--app-panel); color:var(--app-text); overflow:auto; }.filter-dialog::backdrop { background:rgba(0,0,0,.65); }.filter-dialog>header,.filter-dialog>footer { display:flex; align-items:center; justify-content:space-between; gap:12px; }.filter-dialog h3 { margin:0; font-size:1.1rem; }.filter-dialog .filter-close { flex-shrink:0; min-height:44px; padding:8px 12px; font-size:.85rem; color:var(--app-muted); background:transparent; }.filter-dialog .filter-close:hover { color:var(--app-text); background:var(--app-inset); }.filter-dialog .filters { margin:16px 0; grid-template-columns:repeat(2,minmax(0,1fr)); }.filter-dialog .full-field { grid-column:1 / -1; }.dialog-section { margin-top:16px; }.dialog-section h4 { margin:0; font-size:.8rem; color:var(--app-muted); }.filter-dialog>footer { border-top:1px solid var(--app-border); padding-top:16px; margin-top:20px; }.filter-done { background:var(--app-accent); color:#101827; min-width:90px; }

.review-panel { min-width:0; color:var(--app-text); }
.review-header { align-items:center; }
.lesson-tile.card.glass-card.generated-tile { --lesson-tone:#fb923c; }
.filters select { box-sizing:border-box; max-width:100%; min-height:44px; }
.coverage-intro { margin:6px 0; font-size:.85rem; color:var(--app-muted); }
.question-card.coverage-card { padding:0; border:0; background:none; }
.coverage-reason { color:var(--app-muted); font-size:.9rem; margin:6px 0; }
.coverage-text { max-height:240px; overflow:auto; white-space:pre-wrap; overflow-wrap:anywhere; background:transparent; color:inherit; font:inherit; padding:0; margin:0; }
.coverage-empty { margin:0; }
.coverage-actions { display:flex; gap:8px; flex-wrap:wrap; align-items:center; }
.coverage-actions button { min-height:44px; padding:8px 12px; font-size:.85rem; }
.coverage-draft { display:flex; gap:8px; flex-wrap:wrap; align-items:end; margin-top:12px; }
.coverage-draft label { display:grid; gap:4px; min-width:0; }
.coverage-draft input,.coverage-draft button { min-height:44px; max-width:100%; }
.coverage-actions .retry-extraction:disabled { cursor:default; }
.coverage-options { font-size:.8rem; color:var(--app-muted); margin-top:8px; }
.coverage-options summary { font-size:.8rem; min-height:30px; }
.recovery-status { scroll-margin-top:110px; }
.recovery-status button { padding:8px 10px; margin:4px 6px 0 0; font-size:.85rem; min-height:44px; }
.recovery-status p { margin:6px 0 10px; }.retry-extraction { min-height:44px; border-color:var(--app-accent); }
.coverage-details { line-height:1.6; }.coverage-details p { margin:8px 0; }.coverage-limit { color:var(--app-muted); font-size:.9rem; }.raw-text pre { white-space:pre-wrap; overflow-wrap:anywhere; max-height:240px; overflow:auto; font-size:.9rem; background:var(--app-inset); color:var(--app-text); padding:10px; }
.question-placement { padding:10px 12px; margin-bottom:14px; border:1px solid var(--app-border); border-radius:10px; background:var(--app-inset); }
.course-details,.lesson-details { display:flex; flex-wrap:wrap; gap:4px 20px; margin:0; font-size:.9rem; }
.course-details > div,.lesson-details > div { display:flex; gap:6px; min-width:0; }
.question-placement dt { color:var(--app-muted); flex-shrink:0; }.question-placement dd { margin:0; overflow-wrap:anywhere; min-width:0; }
.lesson-details { margin-top:6px; }.lesson-details + .lesson-details { border-top:1px solid var(--app-border); margin-top:8px; padding-top:8px; }
.review-header { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:flex-start; gap:12px; margin-bottom:12px; }
.review-header h2 { font-size:1.4rem; margin:0 0 4px; }.review-header p { margin:0; line-height:1.45; }.review-header > div > p:last-child { font-size:.9rem; }.eyebrow { color:var(--app-accent); font-size:.7rem; text-transform:uppercase; letter-spacing:.08em; }
summary { cursor:pointer; min-height:36px; padding:6px 0; line-height:1.5; font-size:.9rem; overflow-wrap:anywhere; }summary span { color:var(--app-muted); font-size:.8rem; margin-left:6px; }summary:focus-visible { outline:3px solid var(--app-accent); outline-offset:2px; }
button,select,textarea { font:inherit; }button { cursor:pointer; border:1px solid var(--app-border); border-radius:10px; padding:10px 15px; background:var(--app-panel); color:var(--app-text); }button:disabled { cursor:wait; opacity:.55; }button:focus-visible,select:focus-visible,textarea:focus-visible { outline:3px solid var(--app-accent); outline-offset:2px; }
.filters { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:12px; }.filters label,.source-controls label,.review-note { display:flex; flex-direction:column; gap:7px; font-size:.85rem; min-width:0; }select,textarea { width:100%; min-width:0; color:var(--app-text); background:var(--app-panel); border:1px solid var(--app-border); border-radius:9px; padding:10px; }option { background:var(--app-bg,#111827); }
.review-tabs { display:flex; gap:6px; margin:8px 0; flex-wrap:wrap; }.review-tabs button { padding:8px 12px; }.review-tabs button[aria-pressed=true] { border-color:var(--app-accent); color:var(--app-accent); }.review-tabs span { margin-left:5px; font-variant-numeric:tabular-nums; }
.feedback,.notice,.error { padding:12px 15px; border-radius:10px; margin:12px 0; line-height:1.55; }.feedback { background:rgba(34,197,94,.12); }.notice { background:rgba(245,158,11,.12); }.error { background:rgba(239,68,68,.12); }
.question-navigation { display:flex; align-items:center; justify-content:space-between; gap:10px; margin:8px 0; }.question-navigation span { font-size:.85rem; }
.lesson-preview-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
.lesson-preview-grid h4 { margin:0; font-size:1rem; }
.has-source .lesson-preview-grid { grid-template-columns:minmax(0,1fr); }
.reviewed-source { position:sticky; top:110px; height:min(68dvh,650px); }
@media(max-width:1000px) { .reviewed-source { position:static; grid-row:1; } }
@media(max-width:720px) {
    .lesson-preview-grid { grid-template-columns:minmax(0,1fr); }
}
.review-workspace { display:grid; grid-template-columns:minmax(0,1fr); gap:18px; }.review-workspace.has-source { grid-template-columns:minmax(0,1fr) minmax(0,1fr); }
.answer-workspace { gap:12px; align-items:start; }
.answer-workspace .question-card { padding:.75rem; }
.answer-workspace .card-heading { margin-bottom:.4rem; }
.answer-workspace .question-placement { padding:.5rem .65rem; margin-bottom:.5rem; }
.answer-toolbar .question-navigation { margin:0; }
.answer-save-status { padding:.4rem .65rem; }
.answer-save-error { display:flex; align-items:center; flex-wrap:wrap; gap:.4rem; }
@media(min-width:1001px) { .answer-workspace { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
.question-card,.source-card,.empty { min-width:0; background:var(--app-glass); border:1px solid var(--app-border); border-radius:16px; padding:16px; }.card-heading { display:flex; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-bottom:12px; }.card-heading h3,.source-card h3 { margin:0; font-size:1.05rem; }.status-label { font-size:.8rem; color:var(--app-accent); }.source-controls { display:flex; align-items:center; justify-content:space-between; gap:10px; margin:12px 0; flex-wrap:wrap; }.source-controls label { flex:1 1 180px; }.source-page { font-size:.85rem; color:var(--app-muted); }.source-card { min-height:450px; max-height:720px; overflow:hidden; }.source-card h3 { margin-bottom:15px; }.source-card :deep(.pdf-document-viewer) { height:calc(100% - 40px); max-height:640px; }
.question-card :deep(.instructions),.question-card :deep(.question-text) { margin-bottom:10px; }.question-card :deep(.question-maths) { padding:10px 4px; }
.review-note { margin:8px 0 12px; }.decision-bar { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; margin-top:10px; }.decision-prompt { font-weight:600; font-size:.9rem; margin:0; }.decisions { display:flex; gap:8px; flex-wrap:wrap; }.decisions button { min-width:130px; min-height:44px; }.yes { background:#166534; color:white; border-color:#166534; }.no { border-color:#f59e0b; }.verified { color:#4ade80; }
@media(max-width:1000px) { .review-workspace.has-source { grid-template-columns:minmax(0,1fr); } }
@media(max-width:580px) { .review-header h2 { font-size:1.25rem; }.review-header > button { padding:8px 10px; }.filters { grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }.filters > label:last-child { grid-column:1 / -1; }.question-card,.source-card { padding:12px; }.decisions { width:100%; }.decisions button { flex:1; min-width:0; }.review-tabs { gap:5px; }.review-tabs button { padding:9px 7px; font-size:.8rem; }.source-card { min-height:330px; max-height:550px; }select,textarea { font-size:16px; } }
</style>
