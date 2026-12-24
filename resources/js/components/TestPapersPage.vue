<template>
    <Layout title="">
        <main class="papers-page" :class="{ 'paper-reader': viewingPaper }">
            <template v-if="!viewingPaper">
                <template v-if="managedAccount">
                    <router-link class="account-back" :to="{ name: 'tutorSpace', query: { tool: 'testPapers', student: studentId } }">
                        <ArrowLeftIcon aria-hidden="true" /> Back to account statistics
                    </router-link>
                    <header class="account-header">
                        <div class="account-identity">
                            <span class="account-avatar" aria-hidden="true">{{ studentInitials }}</span>
                            <div><p class="muted">Test paper history</p><h1>{{ studentName || 'Learning account' }}</h1></div>
                        </div>
                        <div class="account-actions">
                            <button class="toolbar-button" type="button" :disabled="loading || busy" @click="load"><ArrowPathIcon aria-hidden="true" /> Refresh</button>
                        </div>
                    </header>
                </template>
                <header v-else class="page-heading">
                    <div class="heading-title">
                        <span class="heading-icon"><ClipboardDocumentListIcon aria-hidden="true" /></span>
                        <h1>Test papers</h1>
                    </div>
                    <div class="actions">
                        <router-link v-if="!studentId" class="toolbar-button" :to="{ name: 'topicPractice' }">Practise a topic</router-link>
                        <router-link class="toolbar-button" :to="{ name: 'testPaperDemo' }">Maths keypad demo</router-link>
                        <button type="button" class="toolbar-button" :disabled="loading || busy || saving || dirty.size > 0" @click="load">
                            <ArrowPathIcon aria-hidden="true" /> Refresh
                        </button>
                    </div>
                </header>
                <div v-if="staff && !managedAccount" class="owner-bar">
                    <router-link class="toolbar-button" :to="{ name: 'tutorSpace', query: { tool: 'testPapers', ...(studentId ? { student: studentId } : {}) } }">
                        {{ studentId ? 'Back to account statistics' : 'Find account papers' }}
                    </router-link>
                </div>
                <p v-if="notice" class="notice" role="status">{{ notice }}</p>
            </template>
            <p v-if="error" class="error page-error" role="alert">{{ error }} <button type="button" @click="load">Try again</button></p>

            <div v-if="!viewingPaper" class="papers-workspace" :class="{ 'staff-workspace': staff && !managedAccount, 'managed-workspace': managedAccount }">
                <section class="saved-papers panel-surface" aria-labelledby="saved-heading" :aria-busy="loading">
                    <div v-if="managedAccount" class="history-heading"><h2 id="saved-heading">Paper history</h2><span class="muted">{{ paperTotal }} {{ paperTotal === 1 ? 'paper' : 'papers' }}</span></div>
                    <div v-if="managedAccount" class="history-filters" aria-label="Paper filters">
                        <select v-model="paperGrade" aria-label="Filter papers by grade"><option value="">All grades</option><option v-for="value in paperGrades" :key="value">{{ value }}</option></select>
                        <select v-model="paperSubject" aria-label="Filter papers by subject"><option value="">All subjects</option><option v-for="value in paperSubjects" :key="value">{{ value }}</option></select>
                        <select v-model="paperTopic" aria-label="Filter papers by topic"><option value="">All topics</option><option v-for="value in paperTopics" :key="value" :value="value">{{ topicName(value) }}</option></select>
                        <select v-model="paperStatus" aria-label="Filter papers by status"><option value="">All statuses</option><option v-for="state in paperStatuses" :key="state" :value="state">{{ statusLabel(state) }}</option></select>
                        <button v-if="hasPaperFilters" type="button" @click="clearPaperFilters">Clear filters</button>
                    </div>
                    <h2 v-if="!managedAccount" id="saved-heading">Your papers</h2>
                    <p v-if="loading" class="empty" role="status">Loading papers…</p>
                    <p v-else-if="!papers.length && !error" class="empty">
                        {{ staff && studentId
                            ? (hasPaperFilters ? 'No papers match these filters.' : 'No papers have been saved for this account yet.')
                            : 'No papers yet. A paper appears after three completed topics when enough questions are approved.' }}
                    </p>
                    <div v-else-if="papers.length && managedAccount" class="history-list">
                        <button v-for="item in papers" :key="item.id" class="history-row" type="button" :disabled="busy" @click="openPaper(item.id)">
                            <span class="paper-identity">
                                <span class="history-icon" :data-state="item.status"><CheckCircleIcon v-if="item.status === 'marked'" aria-hidden="true" /><ClipboardDocumentListIcon v-else aria-hidden="true" /></span>
                                <span class="history-copy"><strong>{{ item.subject }}</strong><small>{{ item.grade }} · {{ paperPurpose(item.purpose) }}<template v-if="item.version > 1"> · Version {{ item.version }}</template></small></span>
                            </span>
                            <span class="history-topics" v-if="item.topics?.length"><span v-for="topic in item.topics" :key="topic">{{ topicName(topic) }}</span></span>
                            <span class="history-result">
                                <span class="paper-state" :data-state="item.status">{{ statusLabel(item.status) }}</span>
                                <span v-if="item.status === 'marked' && item.attempt?.score != null && Number(item.attempt.total_marks) > 0" class="history-score"><strong>{{ Number(item.attempt.score) }} / {{ Number(item.attempt.total_marks) }}</strong><small>{{ Math.round(Number(item.attempt.score) / Number(item.attempt.total_marks) * 100) }}%</small></span>
                            </span>
                            <span class="history-date"><span v-if="paperDate(item)">{{ paperDate(item) }}</span><small v-if="item.attempt?.duration_seconds != null"><ClockIcon aria-hidden="true" /> {{ formatElapsedTime(item.attempt.duration_seconds) }}</small></span>
                            <span class="history-open">{{ item.status === 'marked' ? 'View results' : 'View paper' }} <ArrowRightIcon aria-hidden="true" /></span>
                        </button>
                    </div>
                    <div v-else-if="papers.length" class="paper-grid">
                        <button v-for="item in papers" :key="item.id" class="paper-card" type="button" :disabled="busy" @click="openPaper(item.id)">
                            <span class="paper-card-top">
                                <span class="paper-grade">{{ item.grade }}</span>
                                <span class="paper-state" :data-state="item.status">{{ statusLabel(item.status) }}</span>
                            </span>
                            <span class="paper-subject">{{ item.subject }}</span>
                            <span v-if="item.purpose === 'revision' || item.purpose === 'follow_up'" class="muted">
                                {{ item.purpose === 'revision' ? 'Revision paper' : 'Follow-up paper' }}
                            </span>
                            <span class="paper-card-footer">
                                <span v-if="item.version > 1" class="muted">Version {{ item.version }}</span>
                                <span class="paper-card-action">
                                    {{ paperAction(item) }} <ArrowRightIcon aria-hidden="true" />
                                </span>
                            </span>
                        </button>
                    </div>
                    <nav v-if="lastPage > 1" class="paper-pagination" aria-label="Saved paper pages">
                        <button type="button" :disabled="page <= 1 || loading || busy" @click="changePage(-1)">Previous</button>
                        <span>Page {{ page }} of {{ lastPage }}</span>
                        <button type="button" :disabled="page >= lastPage || loading || busy" @click="changePage(1)">Next</button>
                    </nav>
                </section>

                <aside v-if="staff" class="staff-tools" aria-label="Tutor tools">
                    <details v-if="studentId" class="panel-surface automation-panel">
                        <summary class="automation-heading"><span><Cog6ToothIcon aria-hidden="true" /> Automatic paper generation</span><small>{{ enrolments.filter(item => item.enrolment.enabled).length }} active courses</small><ChevronDownIcon aria-hidden="true" /></summary>
                        <p class="muted">Automatically prepare a paper after three completed topics when enough approved questions are available.</p>
                        <p v-if="automationError || courseOptionsError" class="error" role="alert">{{ automationError || courseOptionsError }} <button type="button" @click="load">Retry</button></p>
                        <div>
                            <details class="course-setup"><summary>Add or check a course</summary><div class="course-fields">
                                <label>Grade
                                    <select v-model="gradeId" aria-label="Grade" :disabled="loading || busy">
                                        <option value="">Choose a grade</option>
                                        <option v-for="grade in grades" :key="grade.id" :value="String(grade.id)">{{ grade.name }}</option>
                                    </select>
                                </label>
                                <label>Subject
                                    <select v-model="subjectId" aria-label="Subject" :disabled="loading || busy">
                                        <option value="">Choose a subject</option>
                                        <option v-for="subject in subjects" :key="subject.id" :value="String(subject.id)">{{ subject.name }}</option>
                                    </select>
                                </label>
                            </div>
                            <button class="dashboard-primary" type="button" :disabled="loading || busy || !gradeId || !subjectId" @click="activate">
                                Check this course
                            </button></details>
                            <div v-if="enrolments.length" class="enrolment-list">
                                <article v-for="item in enrolments" :key="item.enrolment.id" class="enrolment">
                                    <header class="enrolment-header">
                                        <h3>{{ gradeName(item.enrolment.grade_id) }} · {{ subjectName(item.enrolment.subject_id) }}</h3>
                                        <span class="paper-state" :data-state="item.enrolment.enabled ? 'issued' : 'paused'">
                                            {{ item.enrolment.enabled ? 'Enabled' : 'Paused' }}
                                        </span>
                                    </header>
                                    <p class="course-status">{{ statusLabel(item.enrolment.last_status || 'waiting_topics') }}</p>
                                    <div class="actions">
                                        <button type="button" :disabled="busy" @click="reconcile(item.enrolment.id)">Check now</button>
                                        <button type="button" :disabled="busy" @click="toggle(item.enrolment)">{{ item.enrolment.enabled ? 'Pause' : 'Resume' }}</button>
                                    </div>
                                    <p v-if="item.enrolment.issues?.renamed_topics_need_review?.length" class="error">
                                        A topic name or grouping changed. Review the affected lessons before issuing another test.
                                    </p>
                                    <ul v-if="item.enrolment.issues?.topic_shortages?.length" class="batch-detail">
                                        <li v-for="shortage in item.enrolment.issues.topic_shortages" :key="shortage.topic">
                                            {{ shortage.topic }} has {{ shortage.available }} of 5 eligible approved questions.
                                        </li>
                                    </ul>
                                    <p v-if="item.enrolment.issues?.errors || item.enrolment.issues?.message" class="batch-detail">
                                        {{ batchDetail({ details: item.enrolment.issues }) }}
                                    </p>
                                    <details v-if="item.batches.length" class="batch-history"><summary>Paper preparation history ({{ item.batches.length }})</summary><ul class="batch-list">
                                        <li v-for="batch in item.batches" :key="batch.id">
                                            <div class="batch-header">
                                                <strong>Batch {{ batch.sequence }}</strong>
                                                <span class="paper-state" :data-state="batch.status">{{ statusLabel(batch.status) }}</span>
                                            </div>
                                            <p>{{ batch.topics.map(t => t.replace(/^\d+\.\s*/, '')).join(' · ') }}</p>
                                            <p v-if="batch.details" class="batch-detail">{{ batchDetail(batch) }}</p>
                                        </li>
                                    </ul></details>
                                </article>
                            </div>
                        </div>
                    </details>
                    <details v-if="!managedAccount" class="panel-surface timing-panel" @toggle="loadTimingOnOpen">
                        <summary>Average completion time <ChevronDownIcon aria-hidden="true" /></summary>
                        <p class="muted">Time from Start answering to submission, including breaks.</p>
                        <p v-if="timingLoading" role="status">Loading completion times…</p>
                        <p v-else-if="timingError" class="error" role="alert">{{ timingError }} <button type="button" @click="loadTiming">Retry</button></p>
                        <ul v-else-if="timingRows.length" class="timing-list">
                            <li v-for="row in timingRows" :key="`${row.grade_id}:${row.subject_id}:${row.blueprint}`">
                                <strong>{{ row.grade }} · {{ row.subject }}</strong>
                                <span>{{ formatElapsedTime(row.average_seconds) }} average</span>
                                <small class="muted">
                                    {{ row.submissions }} {{ row.submissions === 1 ? 'submission' : 'submissions' }}
                                    <template v-if="row.blueprint !== 'three-topics-15-v1'"> · {{ row.blueprint }}</template>
                                </small>
                            </li>
                        </ul>
                        <p v-else class="empty">No timed student submissions yet.</p>
                    </details>
                </aside>
            </div>
            <section v-if="paper" class="paper" aria-labelledby="paper-heading">
                <header class="reader-header" :class="{ 'reader-results': paper.status === 'marked', 'reader-active': canEdit }">
                    <button class="back-link" type="button" :disabled="busy" aria-label="Back to papers" @click="closePaper">
                        <ArrowLeftIcon aria-hidden="true" /><span v-if="!canEdit">Back to papers</span>
                    </button>
                    <div class="reader-heading">
                        <div class="reader-title">
                            <div class="reader-meta">{{ paper.grade }}<template v-if="!canEdit"> · Test paper</template></div>
                            <h1 id="paper-heading">{{ paper.subject }}</h1>
                        </div>
                        <span v-if="!canEdit" class="paper-state" :data-state="paper.status">{{ statusLabel(paper.status) }}</span>
                    </div>
                    <button v-if="paper.status === 'available' && paper.answering_available" class="primary-action" type="button" :disabled="busy" @click="startPaper">Start answering</button>
                    <p v-if="paperStatusNote && !canEdit" class="reader-note">{{ paperStatusNote }}</p>
                    <div v-if="hasScore || paper.attempt?.duration_seconds != null" class="reader-stats">
                        <div v-if="hasScore" class="score-summary" role="status">
                            <span>Score</span>
                            <div><strong>{{ Number(paper.attempt.score) }}</strong><span> / {{ Number(paper.attempt.total_marks) }}</span></div>
                            <progress :value="Number(paper.attempt.score)" :max="Number(paper.attempt.total_marks)" aria-label="Paper score" />
                        </div>
                        <div v-if="paper.attempt?.duration_seconds != null" class="time-summary">
                            <ClockIcon aria-hidden="true" />
                            <div><span>Time taken</span><strong>{{ formatElapsedTime(paper.attempt.duration_seconds) }}</strong></div>
                        </div>
                    </div>
                </header>
                <section v-if="paper.topic_feedback?.length" class="topic-feedback" aria-labelledby="topic-feedback-heading">
                    <h2 id="topic-feedback-heading">Topic breakdown</h2>
                    <ul>
                        <li v-for="(topic, index) in paper.topic_feedback" :key="topic.topic" :class="{ 'focus-topic': index === 0 && topic.correct < topic.total }">
                            <div class="topic-heading">
                                <strong>{{ topicName(topic.topic) }}</strong>
                                <span v-if="index === 0 && topic.correct < topic.total" class="focus-label">Practise first</span>
                            </div>
                            <progress :value="topic.correct" :max="topic.total" :aria-label="`${topicName(topic.topic)} correct answers`" />
                            <span class="topic-count">{{ topic.correct }} of {{ topic.total }} correct</span>
                        </li>
                    </ul>
                </section>
                <section v-if="canEdit" ref="savePanel" class="save-panel" aria-label="Answer saving and submission" tabindex="-1">
                    <div class="submission-bar">
                        <div class="submission-progress">
                            <div class="progress-label">
                                <p><strong>{{ answeredCount }}/{{ paper.questions.length }}</strong> answered</p>
                                <p class="save-status" role="status"><CheckCircleIcon v-if="!saving && !dirty.size && !saveError" aria-hidden="true" />{{ saving ? 'Saving…' : saveError ? 'Save failed' : dirty.size ? 'Autosaving…' : 'Saved' }}</p>
                            </div>
                            <progress :value="answeredCount" :max="paper.questions.length || 1" aria-label="Final answers entered" />
                        </div>
                        <button v-if="!confirmSubmission" class="primary-action submit-compact" type="button" :disabled="busy || saving" @click="prepareSubmit">Submit test</button>
                    </div>
                    <StudentHelp v-if="auth.isStudent && canEdit"
                        type="paper" :attempt="paper.id" :number="questionPage" active :classroom="classroom" />
                    <p v-if="showMissingAnswers && missingAnswers.length" class="error" role="alert">Complete the final answers for questions {{ missingAnswers.join(', ') }}. Fill every empty box.</p>
                    <p v-if="saveError" class="error" role="alert">{{ saveError }} Your draft is still on this page. Keep this page open until it saves.</p>
                    <button v-if="saveError" class="draft-action" type="button" :disabled="busy || saving" @click="retrySave">{{ conflict ? 'Retry using this draft' : 'Retry save' }}</button>
                    <div v-if="confirmSubmission" class="submission-confirmation" role="region" aria-label="Confirm submission">
                        <p>After submission, your answers are locked. Your score appears immediately if the whole paper can be marked automatically.</p>
                        <div class="actions">
                            <button class="primary-action" type="button" :disabled="busy || saving" @click="submitPaper">Submit now</button>
                            <button type="button" :disabled="busy" @click="confirmSubmission = false">Keep working</button>
                        </div>
                    </div>
                </section>
                <StudentHelp v-if="auth.isStudent && !canEdit && !['available','cancelled'].includes(paper.status)" :key="paper.id"
                    type="paper" :attempt="paper.id" :number="questionPage" :active="canEdit" :classroom="classroom" />
                <nav v-if="canEdit && questionPageCount > 1" class="question-picker" aria-label="Jump to question">
                    <div class="picker-heading"><strong>Questions</strong><span><i class="answered-dot"></i> Answered</span></div>
                    <div ref="questionStrip" class="question-numbers">
                        <button v-for="number in questionPageCount" :key="number" type="button" :disabled="navigationLocked"
                            :class="{ answered: !missingAnswers.includes(number) }" :aria-current="number === questionPage ? 'step' : undefined"
                            :aria-label="`Question ${number}, ${missingAnswers.includes(number) ? 'unanswered' : 'answered'}`"
                            @click="goToPage(number, false)">{{ number }}</button>
                    </div>
                </nav>
                <div v-if="visibleQuestions.length" class="page-summary" :class="{ 'question-anchor': canEdit }" ref="pageSummary" tabindex="-1">
                    <template v-if="!canEdit"><h2>Questions {{ questionOffset + 1 }}–{{ questionOffset + visibleQuestions.length }}</h2><span>{{ questionPage }} / {{ questionPageCount }}</span></template>
                </div>
                <article v-for="(question, index) in visibleQuestions" :key="question.number" class="question" :class="{ 'answer-workspace': canEdit }"
                    :data-result="question.result && (question.result.correct ? 'correct' : 'incorrect')">
                    <div class="question-prompt">
                        <div class="question-heading">
                            <h3>Question {{ questionOffset + index + 1 }}</h3>
                            <span v-if="canEdit" class="question-answer-state" :class="{ complete: !missingAnswers.includes(questionOffset + index + 1) }">{{ missingAnswers.includes(questionOffset + index + 1) ? 'Unanswered' : 'Answered' }}</span>
                            <span v-if="question.result" class="result-label">
                                <CheckCircleIcon v-if="question.result.correct" aria-hidden="true" />
                                <XCircleIcon v-else aria-hidden="true" />
                                {{ question.result.correct ? 'Correct' : 'Incorrect' }}
                            </span>
                        </div>
                        <StructuredQuestion :content="question.content" />
                        <div v-for="diagram in question.content.diagrams || []" :key="diagram.url" class="diagram">
                            <a v-if="images[diagram.url]" :href="images[diagram.url]" target="_blank" rel="noopener"><img :src="images[diagram.url]" :alt="`Diagram for question ${questionOffset + index + 1}`" @error="badImage(diagram.url)" /></a>
                            <p v-else-if="imageErrors[diagram.url]" class="error">Diagram could not load. <button type="button" @click="loadImage(diagram.url)">Retry</button></p><p v-else role="status">Loading diagram…</p>
                        </div>
                        <button v-if="canEdit" class="answer-shortcut" type="button" :disabled="busy" @click="answerEditors[index]?.focusAnswer()">{{ missingAnswers.includes(questionOffset + index + 1) ? 'Enter final answer' : 'Edit final answer' }} <ArrowRightIcon aria-hidden="true" /></button>
                    </div>
                    <section v-if="paper.status === 'marked'" class="answer-review" aria-label="Answer review">
                        <h4>{{ reviewing ? 'Student’s answer' : 'Your answer' }}</h4>
                        <MathsEntryField v-if="drafts[question.number]?.answer" :model-value="drafts[question.number].answer"
                            :label="`Question ${questionOffset + index + 1} submitted final answer`" :maximum="1000" read-only />
                        <div v-if="question.result?.correct === false" class="answer-correction">
                            <p v-if="correctionAnswer(question.result)"><strong>Correct answer</strong> <span><AnswerMathText :text="correctionAnswer(question.result)" /></span></p>
                            <p v-else class="muted">The correct answer was not retained with this result.</p>
                            <details v-if="Array.isArray(question.result.working) && question.result.working.length">
                                <summary>Show working</summary>
                                <ul>
                                    <li v-for="(step, stepIndex) in question.result.working" :key="stepIndex"><AnswerMathText :text="step" /></li>
                                </ul>
                            </details>
                        </div>
                    </section>
                    <MathsAnswerEditor v-else-if="drafts[question.number] && (paper.status !== 'available' || reviewing)" :ref="el => { answerEditors[index] = el }" :key="`${paper.id}-${question.number}`" :model-value="drafts[question.number]" :number="questionOffset + index + 1" :read-only="!canEdit || busy" :handwriting-available="Boolean(paper.handwriting_available)" @update:model-value="editAnswer(question.number, $event)" />
                </article>
                <nav v-if="questionPageCount > 1 || canEdit" class="reader-nav" aria-label="Question pages" :class="{ 'reader-actions': canEdit }">
                    <button type="button" :disabled="busy || questionPage === 1" @click="goToPage(questionPage - 1)">← Previous</button>
                    <span>{{ canEdit ? 'Question' : 'Page' }} {{ questionPage }} / {{ questionPageCount }}</span>
                    <button type="button" :disabled="navigationLocked || questionPage === questionPageCount" @click="goToPage(questionPage + 1)">Next →</button>
                </nav>
            </section>
            <div v-else-if="viewingPaper" class="panel-surface reader-loading">
                <p v-if="busy || loading" role="status">Loading paper…</p>
                <router-link v-else class="toolbar-button" :to="{ name: 'testPapers', query: route.query }">Back to papers</router-link>
            </div>
        </main>
    </Layout>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router';
import { ArrowLeftIcon, ArrowPathIcon, ArrowRightIcon, CheckCircleIcon, ChevronDownIcon, ClipboardDocumentListIcon, ClockIcon, Cog6ToothIcon, XCircleIcon } from '@heroicons/vue/24/outline';
import Layout from './common/Layout.vue';
import StructuredQuestion from './common/StructuredQuestion.vue';
import { completeFinalAnswer } from '../utils/mathsKeypad.mjs';
import MathsAnswerEditor from './common/MathsAnswerEditor.vue';
import MathsEntryField from './common/MathsEntryField.vue';
import AnswerMathText from './common/AnswerMathText.vue';
import { useAuthStore } from '../stores/auth';
import { useTestPaperAttentionStore } from '../stores/testPaperAttention';
import api from '../api';
import { useTestPresence } from '../composables/useTestPresence';
import StudentHelp from './common/StudentHelp.vue';
const auth = useAuthStore(), route = useRoute(), router = useRouter();
const attention = useTestPaperAttentionStore();
const staff = computed(() => auth.canUseTool('testPapers'));
const studentName = ref(''), grades = ref([]), subjects = ref([]), papers = ref([]), enrolments = ref([]), paper = ref(null);
const studentId = computed(() => staff.value && typeof route.query.student === 'string' && /^[1-9]\d*$/.test(route.query.student) ? route.query.student : '');
const managedAccount = computed(() => staff.value && Boolean(studentId.value));
const paperGrade = ref(''), paperSubject = ref(''), paperTopic = ref(''), paperStatus = ref('');
const paperFilterOptions = ref([]), paperTotal = ref(0);
const sortedOptions = values => [...new Set(values.filter(Boolean))].sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
const paperGrades = computed(() => sortedOptions(paperFilterOptions.value.map(row => row.grade)));
const paperSubjects = computed(() => sortedOptions(paperFilterOptions.value.filter(row => !paperGrade.value || row.grade === paperGrade.value).map(row => row.subject)));
const paperTopics = computed(() => sortedOptions(paperFilterOptions.value.filter(row => (!paperGrade.value || row.grade === paperGrade.value) && (!paperSubject.value || row.subject === paperSubject.value)).map(row => row.topic)));
const paperStatuses = ['generated', 'available', 'started', 'submitted', 'awaiting_review', 'marked', 'cancelled'];
const hasPaperFilters = computed(() => Boolean(paperGrade.value || paperSubject.value || paperTopic.value || paperStatus.value));
const studentInitials = computed(() => studentName.value.trim().split(/\s+/).filter(Boolean).slice(0, 2).map(name => name[0]).join('').toUpperCase() || '—');
const gradeId = ref(''), subjectId = ref(''), page = ref(1), lastPage = ref(1);
const loading = ref(false), busy = ref(false), error = ref(''), notice = ref(''), images = ref({}), imageErrors = ref({});
const timingRows = ref([]), timingLoading = ref(false), timingError = ref('');
const automationError = ref(''), courseOptionsError = ref('');
const drafts = ref({}), revision = ref(0), questionPage = ref(1), dirty = ref(new Set()), saving = ref(false), saveError = ref(''), conflict = ref(false), confirmSubmission = ref(false);
const viewingPaper = computed(() => Boolean(paper.value || route.params.paper));
const reviewing = computed(() => staff.value && Number(paper.value?.student_id) !== auth.user?.id);
const canEdit = computed(() => paper.value?.status === 'started' && paper.value?.answering_available);
const hasScore = computed(() => paper.value?.status === 'marked' && paper.value.attempt?.score != null);
const paperStatusNote = computed(() => {
    const status = paper.value?.status;
    if (status === 'cancelled') return 'This paper was cancelled. Saved responses are read-only.';
    if (['submitted', 'awaiting_review'].includes(status)) return 'Your answers are saved and awaiting review. No score has been calculated.';
    if (reviewing.value) return 'Tutor view — student responses are read-only.';
    return '';
});
const questionsPerPage = computed(() => canEdit.value ? 1 : 5);
const pageSummary = ref(null);
const questionStrip = ref(null);
watch(questionPage, () => {
    const strip = questionStrip.value;
    const active = strip?.querySelector('[aria-current]');
    if (!active || strip.scrollWidth <= strip.clientWidth) return;
    const frame = strip.getBoundingClientRect(), selected = active.getBoundingClientRect();
    if (selected.left < frame.left) strip.scrollLeft += selected.left - frame.left - 3;
    else if (selected.right > frame.right) strip.scrollLeft += selected.right - frame.right + 3;
}, { flush:'post' });
const savePanel = ref(null);
const showMissingAnswers = ref(false);
const questionPageCount = computed(() => Math.ceil((paper.value?.questions.length || 0) / questionsPerPage.value));
const questionOffset = computed(() => (questionPage.value - 1) * questionsPerPage.value);
const visibleQuestions = computed(() =>
    paper.value?.questions.slice(questionOffset.value, questionOffset.value + questionsPerPage.value) || []
);
const answerEditors = [];
const missingAnswers = computed(() => (paper.value?.questions || []).flatMap((question, index) =>
    completeFinalAnswer(drafts.value[question.number]?.answer) ? [] : [index + 1]
));
const answeredCount = computed(() => (paper.value?.questions.length || 0) - missingAnswers.value.length);
const classroom = useTestPresence('paper', () => canEdit.value ? paper.value.id : null, () => questionPage.value,
    () => paper.value?.questions.map((_, i) => missingAnswers.value.includes(i + 1) ? '0' : '1').join(''));
const navigationLocked = computed(() => busy.value || (saving.value && !classroom.value?.grouped));
const topicName = topic => topic.replace(/^\d+\.\s*/, '');
function correctionAnswer(result) {
    if (typeof result.final_answer !== 'string' || !result.final_answer.trim()) return '';
    return result.unit && !result.final_answer.trim().endsWith(result.unit)
        ? `${result.final_answer} ${result.unit}`
        : result.final_answer;
}
let saveTimer, saveFlight;
let imageGeneration = 0, listGeneration = 0, paperGeneration = 0;
const statusLabel = status => ({ pending: 'Waiting to prepare', available: 'Ready to open', started: 'Started', submitted: 'Submitted', awaiting_review: 'Awaiting review', marked: 'Marked', cancelled: 'Cancelled', issued: 'Paper ready', waiting_topics: 'Waiting for three new topics', waiting_questions: 'More approved questions are needed', waiting_curriculum: 'Lesson changes need tutor review', waiting_access: 'Course access needs attention', waiting_staff: 'A tutor must reactivate this course', waiting_retry: 'Waiting to retry', disabled: 'Paused', error: 'Check failed — retry needed' }[status] || status);
function paperAction(item) {
    if (staff.value && studentId.value) return 'View paper';
    if (item.status === 'started') return 'Resume paper';
    return item.status === 'available' ? 'Open paper' : 'View paper';
}
const gradeName = id => grades.value.find(g => g.id === id)?.name || 'Grade';
const subjectName = id => subjects.value.find(s => s.id === id)?.name || 'Subject';
const message = e => Object.values(e.response?.data?.errors || {}).flat()[0] || e.response?.data?.message || 'Could not load this information. Please try again.';
function formatElapsedTime(seconds) {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds % 3600 / 60);
    return [hours && `${hours} hr`, minutes && `${minutes} min`, `${seconds % 60} sec`].filter(Boolean).join(' ');
}
const paperPurpose = purpose => ({ revision: 'Revision', follow_up: 'Follow-up' }[purpose] || 'Test paper');
const dateFormatter = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Indian/Mauritius' });
function paperDate(item) {
    const timestamp = item.attempt?.submitted_at || item.attempt?.started_at || item.available_at;
    if (!timestamp) return '';
    const date = new Date(timestamp);
    const label = item.attempt?.submitted_at ? 'Submitted' : item.attempt?.started_at ? 'Started' : 'Available';
    return Number.isNaN(date.getTime()) ? '' : `${label} ${dateFormatter.format(date)}`;
}
function loadTimingOnOpen(event) {
    if (event.target.open) void loadTiming();
}
async function loadTiming() {
    if (timingLoading.value) return;
    timingLoading.value = true;
    timingError.value = '';
    try {
        const { data } = await api.get('/admin/test-papers/timing');
        timingRows.value = data.data;
    } catch (e) {
        timingError.value = message(e);
    } finally {
        timingLoading.value = false;
    }
}
function batchDetail(batch) {
    if (batch.details.message || batch.details.reason) return batch.details.message || batch.details.reason;
    try { const detail = JSON.parse(batch.details.errors.topics[0].replace(/^No paper saved: /, '')); return `${detail.available_unique} distinct approved questions available; 15 needed. ` + detail.topics.map(t => `${t.topic.replace(/^\d+\.\s*/, '')}: ${t.available} available`).join('; '); }
    catch { return 'The approved question pool is not ready for this batch. Review the question bank, then check again.'; }
}
watch(studentId, () => {
    page.value = 1;
    paperGrade.value = paperSubject.value = paperTopic.value = paperStatus.value = '';
    paperFilterOptions.value = []; paperTotal.value = 0;
    studentName.value = gradeId.value = subjectId.value = notice.value = '';
    papers.value = [];
    enrolments.value = [];
    load();
});
async function loadLists() {
    const generation = ++listGeneration;
    const params = { page: page.value, ...(studentId.value ? { student_id: Number(studentId.value), grade: paperGrade.value || undefined, subject: paperSubject.value || undefined, topic: paperTopic.value || undefined, status: paperStatus.value || undefined } : {}) };
    const [list, automatic] = await Promise.allSettled([
        api.get(managedAccount.value ? '/admin/test-papers' : '/test-papers', { params }),
        managedAccount.value ? api.get('/admin/automatic-test-papers', { params: { student_id: Number(studentId.value) } }) : Promise.resolve(null),
    ]);
    if (generation !== listGeneration) return;
    if (list.status === 'fulfilled') {
        studentName.value = list.value.data.student_name || '';
        papers.value = list.value.data.data;
        lastPage.value = list.value.data.last_page;
        paperFilterOptions.value = list.value.data.filter_options || [];
        paperTotal.value = list.value.data.total ?? papers.value.length;
    } else error.value = message(list.reason);
    automationError.value = automatic.status === 'rejected' ? message(automatic.reason) : '';
    if (automatic.status === 'fulfilled') enrolments.value = automatic.value?.data.data || [];
}
async function load() {
    loading.value = true; error.value = '';
    try {
        if (studentId.value && !grades.value.length) {
            courseOptionsError.value = '';
            try {
                const [gradeList, subjectList] = await Promise.all([api.get('/grades'), api.get('/subjects')]);
                grades.value = gradeList.data; subjects.value = subjectList.data;
            } catch (e) { courseOptionsError.value = message(e); }
        }
        await loadLists();
        if (route.params.paper) await openPaper(String(route.params.paper), false);
    } catch (e) { error.value = message(e); }
    finally { loading.value = false; }
}
async function action(fn) { busy.value = true; error.value = ''; notice.value = ''; try { await fn(); await loadLists(); } catch (e) { error.value = message(e); } finally { busy.value = false; } }
function activate() { return action(async () => { const { data } = await api.post(`/admin/students/${studentId.value}/automatic-test-papers`, { grade_id: Number(gradeId.value), subject_id: Number(subjectId.value) }); notice.value = data.enabled ? 'Course checked. Completed topics are included automatically.' : 'This course is configured and paused. Use Resume to enable it.'; }); }
function reconcile(id) { return action(async () => { const { data } = await api.post(`/admin/automatic-test-papers/${id}/reconcile`); notice.value = statusLabel(data.status); }); }
function toggle(item) { return action(async () => { await api.put(`/admin/automatic-test-papers/${item.id}`, { enabled: !item.enabled }); notice.value = item.enabled ? 'Automatic generation paused.' : 'Automatic generation resumed.'; }); }
function clearImages() { imageGeneration++; Object.values(images.value).forEach(url => URL.revokeObjectURL(url)); images.value = {}; imageErrors.value = {}; }
function badImage(url) { if (images.value[url]) URL.revokeObjectURL(images.value[url]); delete images.value[url]; imageErrors.value[url] = true; }
async function loadImage(url) {
    const generation = imageGeneration; imageErrors.value[url] = false;
    try { const { data } = await api.get(url.replace(/^\/api/, ''), { responseType: 'blob' }); if (generation !== imageGeneration) return; if (images.value[url]) URL.revokeObjectURL(images.value[url]); images.value[url] = URL.createObjectURL(data); }
    catch { if (generation === imageGeneration) imageErrors.value[url] = true; }
}
async function openPaper(id, navigate = true) {
    const generation = ++paperGeneration; busy.value = true; error.value = '';
    try { const { data } = await api.get(`/test-papers/${id}`); if (generation !== paperGeneration) return; clearImages(); setPaper(data); if (navigate) await router.push({ name: 'testPaper', params: { paper: id }, query: route.query }); data.questions.forEach(q => (q.content.diagrams || []).forEach(d => loadImage(d.url))); }
    catch (e) { if (generation === paperGeneration) error.value = message(e); }
    finally { if (generation === paperGeneration) busy.value = false; }
}
async function closePaper() { if (!(await leaveSafely())) return; paperGeneration++; clearImages(); paper.value = null; busy.value = false; router.push({ name: 'testPapers', query: route.query }); }
function setPaper(data) { paper.value = data; revision.value = data.responses?.revision || 0; const saved = Object.fromEntries((data.responses?.answers || []).map(a => [a.number, a])); drafts.value = Object.fromEntries(data.questions.map(q => [q.number, { answer: saved[q.number]?.answer || '', working: saved[q.number]?.working || '', answer_ink: saved[q.number]?.answer_ink ?? null, working_ink: saved[q.number]?.working_ink ?? null }])); dirty.value.clear(); saveError.value = ''; conflict.value = false; confirmSubmission.value = false; showMissingAnswers.value = false; questionPage.value = 1; }
function editAnswer(number, value) { if (!canEdit.value) return; drafts.value[number] = value; dirty.value.add(number); confirmSubmission.value = false; clearTimeout(saveTimer); saveTimer = setTimeout(() => flushAnswers().catch(() => {}), 1500); }
function sameDraft(first, second) {
    return first.answer === second.answer && first.working === second.working
        && JSON.stringify(first.working_ink ?? null) === JSON.stringify(second.working_ink ?? null);
}
function flushAnswers() {
    clearTimeout(saveTimer);
    if (saveFlight) return saveFlight;
    if (!dirty.value.size || !canEdit.value) return Promise.resolve();
    const generation = paperGeneration, id = paper.value.id; saving.value = true;
    saveFlight = (async () => {
        while (dirty.value.size && generation === paperGeneration) {
            const patch = [...dirty.value].map(number => { const draft = drafts.value[number]; return { number, answer: draft.answer, working: draft.working, ...(paper.value.handwriting_available ? { working_ink: draft.working_ink } : {}) }; });
            try {
                const { data } = await api.put(`/test-papers/${id}/answers`,
                    { revision: revision.value, answers: patch }, { background: !!classroom.value?.grouped });
                if (generation !== paperGeneration) return;
                revision.value = data.revision;
                patch.forEach(a => { if (sameDraft(drafts.value[a.number], a)) dirty.value.delete(a.number); });
                saveError.value = '';
                conflict.value = false;
            }
            catch (e) { if (generation === paperGeneration) { saveError.value = message(e); conflict.value = e.response?.status === 409; } throw e; }
        }
    })().finally(() => { saveFlight = null; saving.value = false; });
    return saveFlight;
}
async function retrySave() { try { if (conflict.value) { const { data } = await api.get(`/test-papers/${paper.value.id}`); if (data.status !== 'started') { saveError.value = 'This paper was submitted or cancelled in another tab. Copy any unsaved work before leaving.'; return; } revision.value = data.responses?.revision || 0; (data.responses?.answers || []).forEach(a => { if (!dirty.value.has(a.number)) drafts.value[a.number] = { answer: a.answer, working: a.working, answer_ink: a.answer_ink ?? null, working_ink: a.working_ink ?? null }; }); } await flushAnswers(); } catch { /* Draft stays visible with the saving error. */ } }
async function goToPage(target, scrollToQuestion = true) {
    const generation = paperGeneration;
    const failed = () => {
        if (generation !== paperGeneration) return;
        savePanel.value?.focus({ preventScroll: true });
        savePanel.value?.scrollIntoView({ block: 'start' });
    };
    // Drafts are keyed by question. Keep saving serially while the student moves on.
    // Submission and leaving this paper still wait for every outstanding write.
    if (classroom.value?.grouped && !saveError.value) {
        if (!saveFlight) flushAnswers().catch(failed);
    } else {
        try { await flushAnswers(); } catch { failed(); return; }
    }
    if (generation !== paperGeneration || target < 1 || target > questionPageCount.value) return;
    questionPage.value = target;
    if (!scrollToQuestion) return;
    await nextTick();
    pageSummary.value?.focus({ preventScroll: true });
    pageSummary.value?.scrollIntoView({ block: 'start' });
}
async function startPaper() { busy.value = true; try { const { data } = await api.post(`/test-papers/${paper.value.id}/start`); setPaper(data); await attention.refresh(true); } catch (e) { error.value = message(e); } finally { busy.value = false; } }
async function prepareSubmit() {
    showMissingAnswers.value = true;
    if (missingAnswers.value.length) {
        const first = missingAnswers.value[0] - 1;
        const target = Math.floor(first / questionsPerPage.value) + 1;
        if (target !== questionPage.value) await goToPage(target);
        await nextTick();
        if (questionPage.value === target) answerEditors[first % questionsPerPage.value]?.focusAnswer();
        return;
    }
    try {
        await flushAnswers();
        confirmSubmission.value = missingAnswers.value.length === 0;
        if (confirmSubmission.value) {
            await nextTick();
            savePanel.value?.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    } catch { /* Save before offering final submission. */ }
}
async function submitPaper() {
    if (!confirmSubmission.value || missingAnswers.value.length) return;
    busy.value = true;
    error.value = '';
    try {
        await flushAnswers();
        const { data } = await api.post(`/test-papers/${paper.value.id}/submit`, { revision: revision.value });
        setPaper(data);
        await loadLists();
        await attention.refresh(true);
    } catch (e) {
        error.value = message(e);
    } finally {
        busy.value = false;
    }
}
async function leaveSafely() { if (!dirty.value.size) return true; try { await flushAnswers(); return true; } catch { return window.confirm('Your latest work is not saved. Leave without saving these changes?'); } }
function warnUnsaved(event) { if (dirty.value.size) { event.preventDefault(); event.returnValue = ''; } }
function clearPaperFilters() { paperGrade.value = paperSubject.value = paperTopic.value = paperStatus.value = ''; }
watch(paperGrade, () => { if (!paperSubjects.value.includes(paperSubject.value)) paperSubject.value = ''; });
watch([paperGrade, paperSubject], () => { if (!paperTopics.value.includes(paperTopic.value)) paperTopic.value = ''; });
watch([paperGrade, paperSubject, paperTopic, paperStatus], async () => {
    if (!managedAccount.value) return;
    page.value = 1;
    error.value = '';
    loading.value = true;
    const generation = listGeneration + 1;
    await loadLists();
    if (generation === listGeneration) loading.value = false;
});
async function changePage(delta) { page.value += delta; loading.value = true; await loadLists(); loading.value = false; }
watch(() => route.params.paper, id => { if (id && paper.value?.id !== id) openPaper(String(id), false); else if (!id) { paperGeneration++; clearImages(); paper.value = null; dirty.value.clear(); drafts.value = {}; busy.value = false; } });
onBeforeRouteLeave(leaveSafely); onBeforeRouteUpdate((to, from) => to.params.paper !== from.params.paper ? leaveSafely() : true);
onMounted(() => { window.addEventListener('beforeunload', warnUnsaved); load(); }); onBeforeUnmount(() => { clearTimeout(saveTimer); window.removeEventListener('beforeunload', warnUnsaved); paperGeneration++; listGeneration++; clearImages(); });
</script>

<style scoped>
.papers-page {
    --paper-accent: #c7d2fe;
    --paper-line: #34425e;
    width: 100%;
    min-width: 0;
    padding-bottom: 16px;
    color: var(--app-text);
}

.papers-page h1, .papers-page h2, .papers-page h3 { overflow-wrap: anywhere; }
.papers-page h2 { font-size: 1.17rem; font-weight: 750; line-height: 1.25; }
.papers-page p { line-height: 1.55; overflow-wrap: anywhere; }

.page-heading, .heading-title, .actions, .enrolment-header, .batch-header {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

.page-heading {
    justify-content: space-between;
    gap: 14px;
    padding: clamp(12px, 2.4vw, 24px);
    border: 1px solid #44517a;
    border-radius: var(--app-radius);
    background: linear-gradient(115deg, #263453, #18263e 58%, #172137);
}

.heading-title { flex-wrap: nowrap; min-width: 0; }
.page-heading h1 {
    font-size: clamp(1.55rem, 3vw, 2.3rem);
    font-weight: 800;
    letter-spacing: -.03em;
    line-height: 1.16;
}

.heading-icon {
    display: grid;
    flex: 0 0 clamp(38px, 5vw, 52px);
    place-items: center;
    aspect-ratio: 1;
    border: 1px solid #6778b9;
    border-radius: 12px;
    background: #39497c;
    color: #e0e7ff;
}
.heading-icon svg { width: 24px; height: 24px; }

.account-back { display: inline-flex; align-items: center; gap: 7px; min-height: 40px; color: var(--app-accent); font-size: .85rem; font-weight: 650; }
.account-back svg, .account-actions svg { width: 18px; height: 18px; flex-shrink: 0; }
.account-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; padding: clamp(16px, 2.5vw, 28px); border: 1px solid var(--app-border); border-radius: var(--app-radius); background: var(--app-header); }
.account-identity { display: flex; align-items: center; gap: 14px; flex: 1 1 220px; min-width: 0; }
.account-identity h1 { font-size: clamp(1.45rem, 3vw, 2.1rem); font-weight: 760; letter-spacing: -.025em; line-height: 1.2; margin: 3px 0 0; }
.account-identity p { margin: 0; font-size: .83rem; }
.account-avatar { display: grid; place-items: center; flex: 0 0 54px; height: 54px; border-radius: 16px; background: #818cf82b; border: 1px solid #818cf84a; color: #c7d2fe; font-size: 1.2rem; font-weight: 720; }
.account-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.history-icon { display: grid; place-items: center; flex: 0 0 42px; height: 42px; border-radius: 12px; background: #818cf824; color: #a5b4fc; }
.history-icon svg { width: 23px; height: 23px; }
.history-icon[data-state="marked"] { background: #34d39922; color: #86efac; }
.history-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
.history-heading .muted { font-size: .8rem; }
.history-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 145px), 1fr)); gap: 8px; margin-bottom: 14px; }
.history-filters select { width: 100%; min-width: 0; }
.history-filters button { white-space: nowrap; }
.history-list { display: grid; gap: 8px; }
.papers-page .history-row { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1.2fr) minmax(0, .8fr) minmax(0, .7fr) auto; align-items: center; gap: 12px; text-align: left; width: 100%; padding: 12px; border: 1px solid var(--app-border); border-radius: 12px; background: var(--app-glass); transition: border-color 140ms ease, background 140ms ease; }
.papers-page .history-row:hover:enabled { background: var(--app-glass-hover); border-color: #818cf866; }
.paper-identity { display: flex; align-items: center; gap: 10px; min-width: 0; }
.history-copy { min-width: 0; overflow-wrap: anywhere; }
.history-copy strong, .history-copy small { display: block; }
.history-copy strong { font-size: 1rem; line-height: 1.3; }
.history-copy small, .history-date, .history-score small { color: var(--app-muted); font-size: .77rem; font-weight: 500; }
.history-topics { display: flex; flex-wrap: wrap; gap: 5px; min-width: 0; }
.history-topics > span { border-radius: 6px; padding: 3px 7px; font-size: .73rem; line-height: 1.3; font-weight: 500; background: var(--app-inset); color: var(--app-muted); overflow-wrap: anywhere; max-width: 100%; }
.history-result, .history-date { display: grid; justify-items: start; gap: 4px; min-width: 0; }
.history-score { display: flex; align-items: baseline; gap: 7px; flex-wrap: wrap; }
.history-score strong { color: #bbf7d0; font-size: 1rem; font-variant-numeric: tabular-nums; }
.history-date small { display: inline-flex; align-items: center; gap: 4px; font-size: .74rem; }
.history-date svg, .history-open svg { width: 16px; height: 16px; flex-shrink: 0; }
.history-open { display: flex; align-items: center; justify-content: flex-end; gap: 5px; color: var(--app-accent); font-size: .78rem; }
.batch-history { margin-top: 12px; padding: 8px 0 0; border-top: 1px solid var(--app-border); }
.batch-history summary { cursor: pointer; color: var(--app-accent); font-size: .8rem; font-weight: 650; padding: 6px 0; }
.managed-workspace .staff-tools { max-width: 100%; }
.automation-heading { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; cursor: pointer; list-style: none; min-height: 32px; font-weight: 700; }
.automation-heading::-webkit-details-marker { display: none; }
.automation-heading > span { display: inline-flex; align-items: center; gap: 8px; flex: 1; color: var(--app-text); }
.automation-heading svg { width: 19px; height: 19px; flex-shrink: 0; color: var(--app-accent); }
.automation-heading small { font-size: .8rem; color: var(--app-muted); }
.automation-panel[open] .automation-heading > svg { transform: rotate(180deg); }
.automation-panel[open] > p { margin: 8px 0 12px; font-size: .85rem; }
.course-setup { padding: 12px; border: 1px solid var(--app-border); border-radius: 12px; background: var(--app-inset); }
.course-setup > summary { cursor: pointer; font-size: .85rem; font-weight: 650; color: var(--app-accent); }
@media (max-width: 980px) {
    .papers-page .history-row { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 8px 12px; }
    .history-topics { grid-column: 1 / -1; grid-row: 2; }
    .history-result { justify-items: end; text-align: right; }
    .history-date { grid-column: 1; }
    .history-open { grid-column: 2; }
}
@media (max-width: 540px) {
    .account-header { gap: 12px; }
    .account-actions { width: 100%; }
    .account-actions > * { flex: 1 1 auto; }
    .history-icon { flex-basis: 34px; height: 34px; }
    .history-icon svg { width: 19px; height: 19px; }
    .papers-page .history-row { gap: 8px; padding: 10px; }
    .history-copy strong { font-size: .92rem; }
}

.papers-page button, .papers-page select, .toolbar-button {
    box-sizing: border-box;
    min-height: 44px;
    max-width: 100%;
    border: 1px solid var(--paper-line);
    border-radius: 10px;
    padding: 8px 12px;
    background: var(--app-raised);
    color: var(--app-text);
    font: inherit;
    font-size: .875rem;
}
.papers-page button, .toolbar-button { font-weight: 650; cursor: pointer; }
.papers-page button:disabled, .papers-page select:disabled { opacity: .62; cursor: default; }
.papers-page button:focus-visible, .papers-page select:focus-visible,
.toolbar-button:focus-visible, .timing-panel summary:focus-visible {
    outline: 2px solid var(--paper-accent);
    outline-offset: 3px;
}
.papers-page button:hover:enabled, .toolbar-button:hover { border-color: #8594cd; color: var(--app-text); }
.toolbar-button {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    gap: 6px;
    text-decoration: none;
}
.toolbar-button svg, .paper-card-action svg, .timing-panel summary svg {
    width: 17px;
    height: 17px;
    flex-shrink: 0;
}

.owner-bar {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px 14px;
    margin-top: 12px;
    padding: 10px clamp(12px, 2vw, 18px);
    border: 1px solid var(--paper-line);
    border-radius: 14px;
    background: var(--app-panel);
}
.owner-bar strong, .course-fields label { color: var(--paper-accent); font-size: .875rem; font-weight: 650; }
.owner-bar .toolbar-button { margin-inline-start: auto; }
.papers-page select { background: var(--app-base); color-scheme: dark; }
.papers-page select option { background: var(--app-panel); }

.papers-workspace, .staff-tools { display: grid; align-items: start; gap: clamp(12px, 1.7vw, 22px); }
.papers-workspace { grid-template-columns: minmax(0, 1fr); margin-top: 14px; }
.staff-tools { grid-template-columns: minmax(0, 1fr); }
@media (min-width: 900px) {
    .staff-workspace { grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr); }
}

.panel-surface {
    min-width: 0;
    padding: clamp(12px, 2vw, 22px);
    border: 1px solid var(--app-border);
    border-radius: var(--app-radius);
    background: var(--app-panel);
    box-shadow: var(--app-shadow);
}
.paper-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr));
    gap: 12px;
    margin-top: 14px;
}
.papers-page .paper-card {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 8px;
    min-width: 0;
    min-height: 118px;
    padding: 12px 14px;
    border-color: var(--paper-line);
    border-radius: 14px;
    background: linear-gradient(145deg, #23314c, #1b2840);
    text-align: start;
}
.papers-page .paper-card:hover:enabled { background: linear-gradient(145deg, #2b3d60, #21314d); }
.paper-card-top, .paper-card-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px 10px;
}
.paper-card-footer { margin-top: auto; }
.paper-subject { font-size: 1.14rem; font-weight: 760; line-height: 1.2; overflow-wrap: anywhere; }
.paper-grade, .paper-card-action { color: var(--paper-accent); }
.paper-card-action { display: inline-flex; align-items: center; gap: 6px; margin-inline-start: auto; }
.paper-state {
    display: inline-block;
    max-width: 100%;
    padding: 3px 8px;
    border: 1px solid #536499;
    border-radius: 999px;
    background: #2b385b;
    color: #e0e7ff;
    font-size: .77rem;
    font-weight: 650;
    line-height: 1.3;
    overflow-wrap: anywhere;
}
.paper-state[data-state="available"], .paper-state[data-state="issued"] {
    border-color: #3e816d;
    background: #1e473d;
    color: #bbf7d0;
}
.paper-state[data-state="marked"] {
    border-color: #8d75c0;
    background: #3b2c58;
    color: #ede3ff;
}
.paper-state[data-state="started"], .paper-state[data-state="waiting_questions"], .paper-state[data-state="waiting_curriculum"] {
    border-color: #88693f;
    background: #443522;
    color: #fde0ad;
}
.paper-state[data-state="cancelled"], .paper-state[data-state="paused"] {
    border-color: #546179;
    background: #283246;
    color: #dbe5f5;
}
.paper-pagination {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 14px;
    color: var(--app-muted);
    font-size: .875rem;
}

#automatic-heading { scroll-margin-top: 108px; }
.course-fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 9rem), 1fr));
    gap: 10px;
    margin: 14px 0 10px;
}
.course-fields label { display: grid; min-width: 0; gap: 5px; }
.course-fields select { width: 100%; }
.papers-page .dashboard-primary {
    border-color: #6b7ac5;
    background: #354989;
    color: #fff;
}
.enrolment-list { display: grid; gap: 10px; margin-top: 14px; }
.enrolment {
    min-width: 0;
    padding: 12px;
    border: 1px solid var(--paper-line);
    border-radius: 14px;
    background: var(--app-inset);
}
.enrolment-header, .batch-header { justify-content: space-between; }
.enrolment-header h3 { color: var(--app-text); font-size: 1rem; font-weight: 720; }
.course-status { margin: 6px 0 10px; }
.batch-list { display: grid; gap: 8px; margin: 12px 0 0; padding: 0; list-style: none; }
.batch-list li { padding-top: 9px; border-top: 1px solid var(--paper-line); }
.batch-list p { margin-top: 4px; color: var(--app-muted); font-size: .875rem; }
.batch-list .batch-detail { color: #fde0ad; }

.timing-panel summary {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    min-height: 44px;
    color: var(--app-text);
    font-weight: 750;
    list-style: none;
    cursor: pointer;
}
.timing-panel summary::-webkit-details-marker { display: none; }
.timing-panel[open] summary svg { transform: rotate(180deg); }
.timing-list { padding: 0; margin: 10px 0 0; list-style: none; }
.timing-list li {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 4px 10px;
    padding: 9px 0;
    border-top: 1px solid var(--app-border);
    overflow-wrap: anywhere;
}
.timing-list small { flex-basis: 100%; }

.muted { color: var(--app-muted); }
.empty, .notice, .page-error {
    padding: 10px 12px;
    margin-top: 10px;
    border-radius: 10px;
    background: var(--app-inset);
}
.empty { color: var(--app-muted); }
.notice { border: 1px solid #6373aa; color: #e0e7ff; }
.error { color: #fda4af; }
.page-error { border: 1px solid #9e5268; }
.reader-loading { margin-top: 10px; }
.diagram, .question-prompt { min-width: 0; }
.diagram img { max-width: 100%; height: auto; }
.question :deep(math) { max-width: 100%; }

@media (max-width: 540px) {
    .page-heading > .actions { flex: 1 0 100%; }
    .page-heading > .actions > * { flex: 1 0 auto; }
    .owner-bar { display: grid; }
    .owner-bar .toolbar-button { justify-self: start; margin-inline-start: 0; }
    .course-fields { grid-template-columns: minmax(0, 1fr); }
    .papers-page select { font-size: 1rem; }
}
</style>
<style scoped>
.papers-page.paper-reader { width: 100%; max-width: 1280px; margin-inline: auto; padding: 4px 0 16px; }
.paper { color: var(--app-text); }
.reader-header, .paper .question, .paper .save-panel {
    max-width: none; padding: clamp(12px, 2vw, 24px); border: 1px solid var(--app-border);
    border-radius: var(--app-radius); background: var(--app-panel); box-shadow: var(--app-shadow);
}
.reader-header {
    display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 14px;
    padding: 12px clamp(14px, 2.5vw, 28px);
    background: linear-gradient(120deg, #3b192d, #231c30 75%); border-color: #f472b64d;
}
.reader-results { background: radial-gradient(ellipse at top right, #46314c 0%, transparent 68%), #261c2b; }
.reader-heading { grid-column: 1 / -1; display: flex; align-items: center; flex-wrap: wrap; gap: 10px 16px; }
.reader-title { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.reader-header h1 { margin: 2px 0 0; color: #fff2fa; font-size: clamp(1.35rem, 3vw, 2rem); font-weight: 740; line-height: 1.15; letter-spacing: -.03em; }
.reader-header.reader-active { grid-template-columns:auto minmax(0,1fr); gap:10px; align-items:center;
    background:var(--app-panel); border-color:var(--app-border); padding:6px 10px; }
.reader-active .reader-heading { grid-column:2; }
.reader-active .reader-title { display:flex; flex-wrap:wrap; align-items:baseline; gap:2px 10px; }
.reader-active h1 { order:-1; font-size:1.05rem; line-height:1.25; color:var(--app-text); margin:0; }
.reader-active .reader-meta { color:var(--app-muted); font-size:.76rem; }
.paper .reader-header .back-link { display:inline-flex; align-items:center; gap:6px; }
.reader-header .back-link svg { width:17px; height:17px; }
.paper .reader-active .back-link { min-width:44px; min-height:44px; padding:4px; justify-content:center; }
.reader-meta, .paper .question h3 { color: #f9a8d4; font-weight: 700; }
.reader-meta { font-size: .8125rem; }
.reader-heading .paper-state { flex: none; }
.reader-header > .primary-action { grid-row: 1; grid-column: 2; }
.reader-note { grid-column: 1 / -1; margin: 0; color: #e6cad9; font-size: .875rem; }
.reader-stats { grid-column: 1 / -1; display: flex; align-items: stretch; flex-wrap: wrap; gap: 8px; }
.score-summary, .time-summary { padding: 10px 14px; border: 1px solid #f9a8d438; border-radius: 12px; background: #170d2070; }
.score-summary { flex: 1 1 9rem; display: grid; gap: 4px; }
.time-summary { flex: 0 1 auto; display: flex; align-items: center; gap: 10px; }
.score-summary > span, .time-summary span { color: #e4c7dc; font-size: .8rem; font-weight: 600; }
.score-summary > div, .time-summary strong { color: #fff2fa; font-variant-numeric: tabular-nums; }
.score-summary > div { font-size: 1.15rem; line-height: 1; }
.score-summary > div strong { color: #fff2fa; font-size: clamp(1.8rem, 5vw, 2.4rem); }
.score-summary > div span { color: #e4c7dc; }
.score-summary progress, .topic-feedback progress { display: block; width: 100%; height: 6px; margin: 3px 0 0; border: 0; border-radius: 20px; overflow: hidden; }
.score-summary progress { background: #57415a; color: #f9a8d4; }
.score-summary progress::-webkit-progress-bar { background: #57415a; }
.score-summary progress::-webkit-progress-value { background: #f9a8d4; }
.score-summary progress::-moz-progress-bar { background: #f9a8d4; }
.time-summary svg { width: 1.2rem; height: 1.2rem; flex: none; color: #eebcdd; }
.time-summary div { display: grid; gap: 3px; }
.time-summary strong { font-size: .95rem; }
.paper button { background: var(--app-raised); color: var(--app-text); border-color: var(--app-border); font-weight: 650; }
.paper .back-link { justify-self: start; padding: 0 3px; background: transparent; border: 0; color: #fbcfe8; }
.paper .primary-action { background: #f9a8d4; color: #40152c; }
.paper button:hover:enabled { filter: brightness(1.12); }
.page-summary,.reader-nav { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.page-summary { margin: 18px 0 10px; scroll-margin-top: 85px; }
.page-summary h2 { font-weight: 700; }
.page-summary span,.reader-nav span { color: var(--app-muted); font-size: .875rem; }
.paper .question { margin: 0 0 12px; }
.question-prompt { min-width: 0; }
.topic-feedback { margin: 16px 0; }
.topic-feedback h2 { margin: 0 0 8px; font-size: 1rem; font-weight: 750; }
.topic-feedback ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 14rem), 1fr)); gap: 8px; list-style: none; margin: 0; padding: 0; }
.topic-feedback li {
    display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 10px;
    padding: 11px 13px; border: 1px solid var(--app-border); border-radius: 12px; background: var(--app-panel); overflow-wrap: anywhere;
}
.topic-feedback li.focus-topic { border-color: #bf91ae; box-shadow: inset 3px 0 #f9a8d4; }
.topic-heading { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 5px 9px; }
.topic-heading > strong { min-width: 0; color: var(--app-text); font-size: .9rem; font-weight: 720; }
.focus-label { padding: 2px 7px; border-radius: 999px; background: #542943; color: #ffe2f2; font-size: .75rem; font-weight: 650; }
.topic-feedback progress { margin: 0; color: #ac9cdb; background: var(--app-inset); }
.topic-feedback progress::-webkit-progress-bar { background: var(--app-inset); }
.topic-feedback progress::-webkit-progress-value { background: currentColor; }
.topic-feedback progress::-moz-progress-bar { background: currentColor; }
.focus-topic progress { color: #e79ac7; }
.topic-count { color: var(--app-muted); font-size: .8rem; font-variant-numeric: tabular-nums; }
.question-heading { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; margin-bottom: 12px; }
.paper .question .question-heading h3 { margin: 0; }
.paper .question[data-result] { border-inline-start: 3px solid var(--result-border); }
.question[data-result="correct"] { --result-border: #4eb990; --result-fill: #174539; --result-text: #c3f8dd; }
.question[data-result="incorrect"] { --result-border: #db778e; --result-fill: #552a38; --result-text: #ffdce4; }
.result-label { display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 999px; background: var(--result-fill); color: var(--result-text); font-size: .76rem; font-weight: 700; }
.result-label svg { width: .95rem; height: .95rem; }
.answer-review { display: grid; gap: .4rem; min-width: 0; margin-top: 10px; padding: 12px; border: 1px solid var(--app-border); border-radius: 12px; background: var(--app-inset); overflow-wrap: anywhere; }
.answer-review h4 { margin: 0; color: var(--app-muted); font-size: .8rem; font-weight: 700; }
.answer-review p { margin: 0; }
.paper .answer-review :deep(.maths-entry) { border: 0; border-radius: 0; background: transparent; box-shadow: none; }
.paper .answer-review :deep(.maths-entry:focus-within) { outline: 2px solid #f9a8d4; outline-offset: 2px; }
.paper .answer-review :deep(.maths-entry math-field) { min-height: 0; padding: 2px 0; background: transparent; color: var(--app-text); font-size: 1.18rem; }
.answer-correction { margin-top: .4rem; padding-top: .6rem; border-top: 1px solid var(--app-border); }
.answer-correction p { display: flex; flex-wrap: wrap; align-items: baseline; gap: .3rem .6rem; }
.answer-review details { margin-top: .25rem; }
.answer-review summary { width: fit-content; padding: .3rem 0; cursor: pointer; color: var(--app-text); font-weight: 650; }
.answer-review ul { list-style: disc; margin: .4rem 0 0 1.25rem; }
@media (min-width: 900px) {
    .paper .question:not(.answer-workspace):has(.answer-editor, .answer-review) {
        display: grid;
        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
        align-items: start;
        gap: clamp(16px, 2vw, 28px);
    }
    .paper .question :deep(.answer-editor) { margin-top: 0; }
    .answer-review { margin-top: 0; }
}
.paper .question h3 { font-size: .875rem; margin-bottom: .875rem; }
.paper .question :deep(.instructions) { color: var(--app-muted); margin-bottom: .5rem; }
.paper .question :deep(.question-text) { color: var(--app-text); margin: 0; font-weight: 550; }
.paper .question :deep(.question-maths) { color: var(--app-text); }
.diagram img { background: white; border-radius: 8px; margin-top: 10px; }
.reader-nav { margin: 20px 0; }
.reader-nav.reader-actions { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr) minmax(0, 1fr); gap: 8px; align-items: stretch; }
.reader-actions button { min-height: 44px; padding: 8px 4px; font-size: .875rem; white-space: nowrap; }
.paper .save-panel { margin-top: 10px; padding: 10px 12px; scroll-margin-top: 85px; }
.submission-bar { display:grid; grid-template-columns:minmax(0,1fr) auto; align-items:center; gap:10px; }
.progress-label { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:2px 10px; }
.paper button.submit-compact { min-height:44px; padding:7px 12px; white-space:nowrap; font-size:.82rem; }
.save-panel > .student-help { border-top:1px solid var(--app-border); padding-top:5px; }
.submission-bar p { margin: 0; font-size: .875rem; }
.submission-bar .save-status { font-size: .75rem; color: var(--app-muted); }
.submission-bar progress {
    display: block;
    width: 100%;
    height: 5px;
    margin-top: 6px;
    accent-color: #f9a8d4;
}
.save-panel > .error { margin: 8px 0 0; }
.submission-confirmation { margin-top: 8px; padding: 12px; border-radius: 12px; background: var(--app-inset); }
.submission-confirmation p { margin-bottom: 8px; }
.paper button:focus-visible { outline-color: #f9a8d4; }
.paper .question :deep(math-field) { --placeholder-color: #526479; }
.paper .error { color: #fda4af; }
.paper .question :deep(.response-sheet) { color-scheme: light; }
.submission-progress { flex: 1 1 160px; min-width: 0; }
.submission-progress strong { font-size: 1.05rem; }
.submission-bar .save-status { display: flex; align-items: center; gap: 4px; }
.save-status svg { width: 16px; height: 16px; color: #65c9a4; }
.paper .draft-action { border-color: #a78ba4; }
.question-picker { margin-top: 10px; padding: 12px; border: 1px solid var(--app-border); background: var(--app-panel); border-radius: var(--app-radius); }
.picker-heading { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 10px; font-size: .875rem; }
.picker-heading span { display: flex; align-items: center; gap: 5px; color: var(--app-muted); font-size: .75rem; }
.answered-dot { width: 9px; height: 9px; border-radius: 50%; background: #65c9a4; }
.question-numbers { display: grid; grid-template-columns: repeat(auto-fit, minmax(40px, 1fr)); gap: 6px; }
.question-numbers button { min-height: 42px; padding: 4px; font-variant-numeric: tabular-nums; }
.question-numbers button.answered { background: #d9f3e8; color: #12543c; border-color: #77bda1; }
.question-numbers button[aria-current] { background: #f9a8d4; color: #40152c; outline: 2px solid #f9a8d4; outline-offset: 2px; }
.page-summary { margin: 12px 0 8px; }
.page-summary.question-anchor { height:0; min-height:0; padding:0; margin:8px 0 0; border:0; }
.page-summary button { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 44px; }
.page-summary button svg { width: 16px; height: 16px; }
@media(max-width:660px) {
    .paper .save-panel { padding:8px 10px; margin-top:7px; }
    .paper .question-picker { padding:7px 8px; margin-top:7px; }
    .question-picker .picker-heading { margin:0 2px 3px; }
    .paper .question-numbers { display:flex; gap:5px; overflow-x:auto; padding:3px 3px 5px; }
    .question-numbers button { flex:0 0 44px; min-height:44px; }
}
.paper .question.answer-workspace { scroll-margin-top: 16px; padding: 0; display: grid; gap: 12px; background: transparent; border: 0; box-shadow: none; --app-text: #172a44; --app-muted: #526479; }
.answer-workspace .question-prompt { padding: clamp(16px, 2.5vw, 24px); border: 1px solid #c7d4df; border-radius: 12px; background: #fffefa; color: #172a44; box-shadow: 0 2px 6px #183b5910; }
.paper .question.answer-workspace h3 { color: #244f73; font-size: 1rem; }
.question-answer-state { margin-left: auto; padding: 3px 9px; border-radius: 6px; background: #edf1f5; color: #526479; font-size: .75rem; font-weight: 650; }
.question-answer-state.complete { color: #12543c; background: #d9f3e8; }
.answer-workspace .question-heading { padding-bottom: 12px; border-bottom: 1px solid #dce4eb; }
.paper .answer-shortcut { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; margin-top: 16px; background: #edf3f9; color: #244f73; border-color: #c7d4df; }
.answer-shortcut svg { width: 16px; height: 16px; }
.paper .question.answer-workspace :deep(.question-text) { line-height: 1.65; }
.paper .question.answer-workspace :deep(.question-maths) { padding-block: 9px; }
.paper .question.answer-workspace :deep(.answer-editor) { margin-top: 0; }
.paper .question.answer-workspace :deep(.response-sheet) { border-radius: 12px; }
@media (min-width: 1100px) {
    .reader-header { grid-template-columns: auto minmax(0, 1fr) auto; gap: 12px 24px; }
    .reader-heading { grid-column: 2; }
    .reader-header > .primary-action { grid-column: 3; }
    .paper .question.answer-workspace { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); align-items: start; }
    .answer-workspace .question-prompt { position: sticky; top: 12px; max-height: calc(100dvh - 24px); overflow: auto; }
}
@media(max-width:640px) {
    .question-numbers { grid-template-columns: repeat(auto-fit, minmax(36px, 1fr)); }
    .paper .question.answer-workspace { margin-inline: 0; gap: 8px; }
    .reader-nav { margin: 12px 0; }
    .page-summary button { padding-inline: 8px; }
}

</style>
