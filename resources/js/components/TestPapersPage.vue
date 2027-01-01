<template>
    <Layout title="">
        <main id="test-reader" class="papers-page" :class="{ 'paper-reader': viewingPaper }">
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
                <header v-else class="page-heading student-paper-heading">
                    <div class="heading-title">
                        <span class="heading-icon"><ClipboardDocumentListIcon aria-hidden="true" /></span>
                        <div><h1>My test papers</h1><p>Find your next test and review your results.</p></div>
                    </div>
                    <div class="actions">
                        <button type="button" class="toolbar-button refresh-papers" aria-label="Refresh papers" title="Refresh papers" :disabled="loading || busy || saving || dirty.size > 0" @click="load">
                            <ArrowPathIcon aria-hidden="true" />
                        </button>
                    </div>
                </header>
                <p v-if="notice" class="notice" role="status">{{ notice }}</p>
            </template>
            <p v-if="error" class="error page-error" role="alert">{{ error }} <button type="button" @click="load">Try again</button></p>

            <div v-if="!viewingPaper" class="papers-workspace" :class="{ 'managed-workspace': managedAccount }">
                <section v-if="!managedAccount && studentSummary" class="paper-overview" aria-label="Your test progress">
                    <div class="overview-metric"><span class="overview-icon submitted-icon"><ClipboardDocumentCheckIcon aria-hidden="true" /></span><div><small>Submitted tests</small><strong>{{ studentSummary.submitted ?? '—' }}</strong><small v-if="studentSummary.practice_submitted">{{ studentSummary.practice_submitted }} topic {{ studentSummary.practice_submitted === 1 ? 'test' : 'tests' }}</small></div></div>
                    <div class="overview-metric" title="Average mark for assigned test papers"><span class="overview-icon mark-icon"><ChartBarIcon aria-hidden="true" /></span><div><small>Average paper mark</small><strong>{{ studentSummary.average_score == null ? '—' : `${studentSummary.average_score}%` }}</strong></div></div>
                    <div class="overview-metric" title="Average time from starting to submitting, including breaks"><span class="overview-icon time-icon"><ClockIcon aria-hidden="true" /></span><div><small>Avg. completion time</small><strong>{{ studentSummary.average_seconds == null ? '—' : formatAverageTime(studentSummary.average_seconds) }}</strong></div></div>
                    <p v-if="studentSummary.timed" class="overview-note">Time includes breaks · {{ studentSummary.timed }} timed {{ studentSummary.timed === 1 ? 'paper' : 'papers' }}</p>
                </section>
                <section class="saved-papers panel-surface" :class="{ 'student-paper-list': !managedAccount }" aria-labelledby="saved-heading" :aria-busy="loading">
                    <div v-if="managedAccount" class="history-heading"><h2 id="saved-heading">Paper history</h2><span class="muted">{{ paperTotal }} {{ paperTotal === 1 ? 'paper' : 'papers' }}</span></div>
                    <div v-if="managedAccount" class="history-filters" aria-label="Paper filters">
                        <select v-model="paperGrade" aria-label="Filter papers by grade"><option value="">All grades</option><option v-for="value in paperGrades" :key="value">{{ value }}</option></select>
                        <select v-model="paperSubject" aria-label="Filter papers by subject"><option value="">All subjects</option><option v-for="value in paperSubjects" :key="value">{{ value }}</option></select>
                        <select v-model="paperTopic" aria-label="Filter papers by topic"><option value="">All topics</option><option v-for="value in paperTopics" :key="value" :value="value">{{ topicName(value) }}</option></select>
                        <select v-model="paperStatus" aria-label="Filter papers by status"><option value="">All statuses</option><option v-for="state in paperStatuses" :key="state" :value="state">{{ statusLabel(state) }}</option></select>
                        <button v-if="hasPaperFilters" type="button" @click="clearPaperFilters">Clear filters</button>
                    </div>
                    <template v-if="!managedAccount">
                        <div class="student-list-heading">
                            <h2 id="saved-heading">Your papers</h2>
                            <select v-if="studentSubjects.length > 1" v-model="studentSubject" aria-label="Filter papers by subject">
                                <option value="">All subjects</option>
                                <option v-for="subject in studentSubjects" :key="subject" :value="subject">{{ subject }}</option>
                            </select>
                        </div>
                        <nav class="paper-views" aria-label="Filter papers by status">
                            <button v-for="view in studentViews" :key="view.id" type="button" :aria-pressed="studentView === view.id" @click="studentView = view.id">
                                {{ view.label }}<span v-if="studentSummary">{{ studentSummary[view.id] }}</span>
                            </button>
                        </nav>
                    </template>
                    <p v-if="loading" class="empty" role="status">Loading papers…</p>
                    <p v-else-if="!papers.length && !error" class="empty">
                        {{ staff && studentId
                            ? (hasPaperFilters ? 'No papers match these filters.' : 'No papers have been saved for this account yet.')
                            : studentEmptyMessage }}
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
                    <div v-else-if="papers.length" class="student-paper-sections">
                        <section v-for="section in studentPaperSections" :key="section.id" class="student-paper-section" :aria-labelledby="`student-papers-${section.id}`">
                            <h3 :id="`student-papers-${section.id}`">{{ section.label }}</h3>
                            <div class="student-paper-rows">
                                <button v-for="item in section.papers" :key="item.id" type="button" class="student-paper-row" :data-state="item.status" :disabled="busy" @click="openHistoryItem(item)">
                                    <span class="student-paper-icon">
                                        <CheckCircleIcon v-if="item.status === 'marked'" aria-hidden="true" />
                                        <ClockIcon v-else-if="item.status === 'started' || item.status === 'awaiting_review' || item.status === 'submitted'" aria-hidden="true" />
                                        <ClipboardDocumentListIcon v-else aria-hidden="true" />
                                    </span>
                                    <span class="student-paper-identity">
                                        <strong>{{ item.subject }}</strong>
                                        <small>{{ item.grade ? `${item.grade} · ` : '' }}{{ paperPurpose(item.purpose) }}<template v-if="item.version > 1"> · Version {{ item.version }}</template></small>
                                        <small v-if="item.kind === 'practice' && item.topics?.length">{{ topicName(item.topics[0]) }}</small>
                                        <small v-if="paperDate(item)" class="student-paper-date">{{ paperDate(item) }}<template v-if="item.attempt?.submitted_at && item.attempt?.duration_seconds != null"> · {{ formatAverageTime(item.attempt.duration_seconds) }}</template></small>
                                    </span>
                                    <span class="student-paper-result">
                                        <span class="paper-state" :data-state="item.status">{{ studentStatus(item.status) }}</span>
                                        <strong v-if="item.status === 'marked' && item.attempt?.score != null && Number(item.attempt.total_marks) > 0" class="student-paper-score">{{ Number(item.attempt.score) }}/{{ Number(item.attempt.total_marks) }} <small>{{ Math.round(Number(item.attempt.score) / Number(item.attempt.total_marks) * 100) }}%</small></strong>
                                        <span class="student-paper-action">{{ paperAction(item) }} <ArrowRightIcon aria-hidden="true" /></span>
                                    </span>
                                </button>
                            </div>
                        </section>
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
                        <summary>Class average completion time <ChevronDownIcon aria-hidden="true" /></summary>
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
            <section v-if="paper && !starting" class="paper" aria-labelledby="paper-heading">
                <header ref="savePanel" class="reader-header" :class="{ 'reader-results': hasScore, 'reader-active': canEdit }" tabindex="-1">
                    <button class="back-link" type="button" :disabled="busy" aria-label="Back to papers" @click="closePaper">
                        <ArrowLeftIcon aria-hidden="true" /><span v-if="!canEdit && !hasScore">Back to papers</span>
                    </button>
                    <div class="reader-heading">
                        <div class="reader-title">
                            <div class="reader-meta">{{ paper.grade }}<template v-if="!canEdit"> · Test paper</template></div>
                            <h1 id="paper-heading">{{ paper.subject }}</h1>
                        </div>
                        <span v-if="!canEdit" class="paper-state" :data-state="paper.status">{{ statusLabel(paper.status) }}</span>
                    </div>
                    <button v-if="canEdit" class="primary-action submit-compact" type="button" :disabled="busy || saving" @click="prepareSubmit">
                        <CheckCircleIcon aria-hidden="true" /> Submit test
                    </button>
                    <template v-if="canEdit">
                        <div class="submission-progress" aria-label="Answer saving and progress">
                            <div class="progress-label">
                                <p><i class="answered-dot" aria-hidden="true"></i> <strong>{{ answeredCount }}/{{ paper.questions.length }}</strong> answered</p>
                                <p class="save-status" role="status"><CheckCircleIcon v-if="!saving && !dirty.size && !saveError" aria-hidden="true" />{{ saving ? 'Saving…' : saveError ? 'Save failed' : dirty.size ? 'Autosaving…' : 'Saved' }}</p>
                            </div>
                            <progress :value="answeredCount" :max="paper.questions.length || 1" aria-label="Final answers entered" />
                        </div>
                        <nav v-if="questionPageCount > 1" class="question-picker" aria-label="Jump to question">
                            <div ref="questionStrip" class="question-numbers">
                                <button v-for="number in questionPageCount" :key="number" type="button" :disabled="navigationLocked"
                                    :class="{ answered: !missingAnswers.includes(number) }" :aria-current="number === questionPage ? 'step' : undefined"
                                    :aria-label="`Question ${number}, ${missingAnswers.includes(number) ? 'unanswered' : 'answered'}`"
                                    @click="goToPage(number, false)">{{ number }}</button>
                            </div>
                        </nav>
                        <StudentHelp v-if="auth.isStudent" type="paper" :attempt="paper.id" :number="questionPage" active :classroom="classroom" />
                        <div v-if="saveError" class="reader-save-error">
                            <p class="error" role="alert">{{ saveError }} Your draft is still on this page. Keep this page open until it saves.</p>
                            <button class="draft-action" type="button" :disabled="busy || saving" @click="retrySave">{{ conflict ? 'Retry using this draft' : 'Retry save' }}</button>
                        </div>
                    </template>
                    <button v-if="paper.status === 'available' && paper.answering_available" class="primary-action" type="button" :disabled="busy" @click="startPaper">Start answering</button>
                    <p v-if="paperStatusNote && !canEdit" class="reader-note">{{ paperStatusNote }}</p>
                    <div v-if="hasScore || paper.attempt?.duration_seconds != null" class="reader-stats">
                        <div v-if="hasScore" class="score-summary" role="status">
                            <div class="score-stamp">
                                <span class="score-caption">{{ reviewing ? 'Student mark' : 'Your mark' }}</span>
                                <strong>{{ Number(paper.attempt.score) }}<span>/{{ Number(paper.attempt.total_marks) }}</span></strong>
                            </div>
                            <div class="score-comment">
                                <strong>{{ resultHeadline }}</strong>
                                <p><span class="score-percent">{{ scorePercent }}%</span> <span class="score-correct">{{ correctCount }} correct</span> <span v-if="incorrectCount" class="score-mistakes">{{ incorrectCount }} to review</span></p>
                                <p v-if="paper.attempt?.duration_seconds != null" class="score-time"><ClockIcon aria-hidden="true" /> {{ formatElapsedTime(paper.attempt.duration_seconds) }}</p>
                            </div>
                        </div>
                        <div v-if="!hasScore && paper.attempt?.duration_seconds != null" class="time-summary">
                            <ClockIcon aria-hidden="true" />
                            <div><span>Time taken</span><strong>{{ formatElapsedTime(paper.attempt.duration_seconds) }}</strong></div>
                        </div>
                    </div>
                </header>
                <section v-if="paper.topic_feedback?.length" class="topic-feedback" aria-labelledby="topic-feedback-heading">
                    <h2 id="topic-feedback-heading">What to practise</h2>
                    <ul>
                        <li v-for="(topic, index) in paper.topic_feedback" :key="topic.topic" :class="{ 'focus-topic': index === 0 && topic.correct < topic.total }">
                            <div class="topic-heading">
                                <strong>{{ topicName(topic.topic) }}</strong>
                                <span v-if="index === 0 && topic.correct < topic.total" class="focus-label">Practise first</span>
                            </div>
                            <progress :value="topic.correct" :max="topic.total" :aria-label="`${topicName(topic.topic)} correct answers`" />
                            <span class="topic-count">{{ topic.correct }}/{{ topic.total }} correct</span>
                        </li>
                    </ul>
                </section>
                <div class="review-tools" :class="{ 'with-results': hasScore }">
                    <h2 v-if="hasScore">Review your answers</h2>
                    <StudentHelp v-if="auth.isStudent && !canEdit && !['available','cancelled'].includes(paper.status)" :key="paper.id"
                        type="paper" :attempt="paper.id" :number="questionPage" :active="canEdit" :classroom="classroom" />
                    <nav v-if="hasScore" class="result-picker" aria-label="Review questions">
                    <div class="result-numbers">
                        <button v-for="(question, index) in paper.questions" :key="question.number" type="button"
                            :data-result="question.result?.correct === true ? 'correct' : question.result?.correct === false ? 'incorrect' : 'pending'"
                            :aria-label="`Question ${index + 1}, ${question.result?.correct === true ? 'correct' : question.result?.correct === false ? 'incorrect' : 'pending'}`"
                            @click="reviewQuestion(index)">
                            <span>{{ index + 1 }}</span>
                            <CheckIcon v-if="question.result?.correct === true" class="question-result-icon" aria-hidden="true" />
                            <XMarkIcon v-else-if="question.result?.correct === false" class="question-result-icon" aria-hidden="true" />
                            <span v-else class="question-result-icon" aria-hidden="true">·</span>
                        </button>
                    </div>
                    </nav>
                </div>
                <div v-if="visibleQuestions.length" class="page-summary" :class="{ 'question-anchor': canEdit }" ref="pageSummary" tabindex="-1">
                    <template v-if="!canEdit"><h2>Questions {{ questionOffset + 1 }}–{{ questionOffset + visibleQuestions.length }}</h2><span>{{ questionPage }} / {{ questionPageCount }}</span></template>
                </div>
                <article v-for="(question, index) in visibleQuestions" :key="question.number" :id="`review-question-${question.number}`" class="question" :class="{ 'answer-workspace': canEdit, 'corrected-question': submittedPaper }" :tabindex="submittedPaper ? -1 : undefined"
                    :data-result="question.result && (question.result.correct ? 'correct' : 'incorrect')">
                    <WorkingQuestion :key="`${question.number}-${canEdit}`" :ref="el => { questionPrompts[index] = el }" :number="questionOffset + index + 1" :content="question.content"
                        @pin-change="pinnedQuestions[question.number] = $event"
                        :answered="canEdit ? !missingAnswers.includes(questionOffset + index + 1) : undefined"
                        :disabled="busy" @answer="answerEditors[index]?.focusAnswer()">
                        <template #result>
                            <span v-if="question.result" class="result-label">
                                <component :is="question.result.correct ? CheckIcon : XMarkIcon" class="pen-mark" aria-hidden="true" />
                                <span>{{ question.result.correct ? 'Correct' : 'Incorrect' }}</span>
                            </span>
                        </template>
                        <div v-for="diagram in question.content.diagrams || []" :key="diagram.url" class="diagram">
                            <a v-if="images[diagram.url]" :href="images[diagram.url]" target="_blank" rel="noopener"><img :src="images[diagram.url]" :alt="`Diagram for question ${questionOffset + index + 1}`" @error="badImage(diagram.url)" /></a>
                            <p v-else-if="imageErrors[diagram.url]" class="error">Diagram could not load. <button type="button" @click="loadImage(diagram.url)">Retry</button></p><p v-else role="status">Loading diagram…</p>
                        </div>
                    </WorkingQuestion>
                    <section v-if="submittedPaper" class="answer-review" aria-label="Answer review">
                        <h4>{{ reviewing ? 'Student’s answer' : 'Your answer' }}</h4>
                        <GraphSketchInput v-if="question.graph_input && drafts[question.number]?.answer?.startsWith('G1|')" :model-value="drafts[question.number].answer" :config="question.graph_input" read-only />
                        <p v-else-if="question.answer_input && drafts[question.number]?.answer" class="structured-response">{{ drafts[question.number].answer }}</p>
                        <MathsEntryField v-else-if="drafts[question.number]?.answer" :model-value="drafts[question.number].answer"
                            :label="`Question ${questionOffset + index + 1} submitted final answer`" :maximum="1000" read-only />
                        <p v-else class="unanswered-response">No final answer submitted</p>
                        <div v-if="question.result?.correct === false" class="answer-correction">
                            <p v-if="correctionAnswer(question.result)"><strong>Correct answer</strong> <span><AnswerMathText :text="correctionAnswer(question.result)" /></span></p>
                            <p v-else class="muted">The correct answer was not retained with this result.</p>
                            <details v-if="Array.isArray(question.result.working) && question.result.working.length">
                                <summary><ChevronRightIcon class="disclosure-icon" aria-hidden="true" /><span>Show worked solution</span></summary>
                                <ul>
                                    <li v-for="(step, stepIndex) in question.result.working" :key="stepIndex"><AnswerMathText :text="step" /></li>
                                </ul>
                            </details>
                        </div>
                        <details v-if="drafts[question.number]?.working || drafts[question.number]?.working_ink || drafts[question.number]?.answer_ink" class="submitted-working" @toggle="openWorking[question.number] = $event.target.open">
                            <summary><ChevronRightIcon class="disclosure-icon" aria-hidden="true" /><span>{{ reviewing ? 'View student’s working' : 'View your working' }}</span></summary>
                            <MathsAnswerEditor v-if="openWorking[question.number]" :model-value="drafts[question.number]" :number="questionOffset + index + 1" read-only :handwriting-available="Boolean(drafts[question.number]?.working_ink)" :graph-config="question.graph_input" :answer-input="question.answer_input" />
                        </details>
                    </section>
                    <MathsAnswerEditor v-else-if="drafts[question.number] && (paper.status !== 'available' || reviewing)" :ref="el => { answerEditors[index] = el }" :key="`${paper.id}-${question.number}`" :model-value="drafts[question.number]" :number="questionOffset + index + 1" :read-only="!canEdit || busy" :handwriting-available="Boolean(paper.handwriting_available)" :graph-config="question.graph_input" :answer-input="question.answer_input" @update:model-value="editAnswer(question.number, $event)">
                        <template v-if="canEdit" #paper-actions>
                            <div class="paper-writing-actions">
                                <button type="button" :aria-pressed="Boolean(pinnedQuestions[question.number])"
                                    :aria-label="pinnedQuestions[question.number] ? 'Unlock question' : 'View & lock question'"
                                    :title="pinnedQuestions[question.number] ? 'Unlock question' : 'View & lock question'"
                                    @click="answerEditors[index]?.closeKeyboard(); questionPrompts[index]?.viewAndTogglePin()">
                                    <component :is="pinnedQuestions[question.number] ? LockClosedIcon : LockOpenIcon" aria-hidden="true" />
                                    <span>{{ pinnedQuestions[question.number] ? 'Unlock' : 'Lock Q' }}</span>
                                </button>
                                <button class="writing-submit" type="button" aria-label="Submit test" :disabled="busy || saving" @click="prepareSubmit">
                                    <CheckCircleIcon aria-hidden="true" /> <span>Submit</span>
                                </button>
                            </div>
                        </template>
                    </MathsAnswerEditor>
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
import { ArrowLeftIcon, ArrowPathIcon, ArrowRightIcon, ChartBarIcon, CheckCircleIcon, CheckIcon, ChevronDownIcon, ChevronRightIcon, ClipboardDocumentCheckIcon, ClipboardDocumentListIcon, ClockIcon, Cog6ToothIcon, LockClosedIcon, LockOpenIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import { showConfirm, showAlert } from '../composables/dialog';
import Layout from './common/Layout.vue';
import WorkingQuestion from './common/WorkingQuestion.vue';
import { completeFinalAnswer } from '../utils/mathsKeypad.mjs';
import MathsAnswerEditor from './common/MathsAnswerEditor.vue';
import GraphSketchInput from './common/GraphSketchInput.vue';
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
const studentView = ref('all'), studentSubject = ref(''), studentSummary = ref(null), studentSubjects = ref([]);
const studentViews = [{ id: 'all', label: 'All' }, { id: 'current', label: 'To do' }, { id: 'past', label: 'History' }];
const isCurrentPaper = item => ['available', 'started'].includes(item.status);
const studentPaperSections = computed(() => [
    { id: 'current', label: 'To do', papers: papers.value.filter(isCurrentPaper) },
    { id: 'past', label: 'Previous papers', papers: papers.value.filter(item => !isCurrentPaper(item)) },
].filter(section => section.papers.length));
const studentEmptyMessage = computed(() => {
    if (studentSubject.value) return 'No papers match this subject and view.';
    if (studentView.value === 'current') return 'You’re all caught up. New papers will appear here.';
    if (studentView.value === 'past') return 'Your completed and submitted papers will appear here.';
    return 'Your first test appears after three completed topics. You can practise a topic in the meantime.';
});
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
const starting = ref(false);
const viewingPaper = computed(() => Boolean(paper.value || route.params.paper));
const reviewing = computed(() => staff.value && Number(paper.value?.student_id) !== auth.user?.id);
const canEdit = computed(() => paper.value?.status === 'started' && paper.value?.answering_available);
const hasScore = computed(() => paper.value?.status === 'marked' && paper.value.attempt?.score != null);
const submittedPaper = computed(() => ['submitted', 'awaiting_review', 'marked'].includes(paper.value?.status));
const scorePercent = computed(() => Number(paper.value?.attempt?.total_marks) > 0 ? Math.round(Number(paper.value.attempt.score) / Number(paper.value.attempt.total_marks) * 100) : 0);
const correctCount = computed(() => paper.value?.questions.filter(q => q.result?.correct === true).length || 0);
const incorrectCount = computed(() => paper.value?.questions.filter(q => q.result?.correct === false).length || 0);
const resultHeadline = computed(() => scorePercent.value === 100 ? 'Excellent work!' : scorePercent.value >= 80 ? 'Well done!' : scorePercent.value >= 50 ? 'Good effort!' : 'Keep practising!');
const paperStatusNote = computed(() => {
    const status = paper.value?.status;
    if (status === 'cancelled') return 'This paper was cancelled. Saved responses are read-only.';
    if (['submitted', 'awaiting_review'].includes(status)) return 'Test submitted. Your final answers are saved. Your score and corrections will appear here when marking is complete.';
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
const questionPageCount = computed(() => Math.ceil((paper.value?.questions.length || 0) / questionsPerPage.value));
const questionOffset = computed(() => (questionPage.value - 1) * questionsPerPage.value);
const visibleQuestions = computed(() =>
    paper.value?.questions.slice(questionOffset.value, questionOffset.value + questionsPerPage.value) || []
);
const answerEditors = [];
const questionPrompts = [];
const pinnedQuestions = ref({});
const openWorking = ref({});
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
    if (item.status === 'started') return 'Resume';
    if (item.status === 'available') return 'Start';
    return item.status === 'marked' ? 'View results' : 'View paper';
}
const studentStatus = status => ({ available: 'Ready', started: 'In progress', submitted: 'Awaiting marks', awaiting_review: 'Awaiting marks', marked: 'Marked', generated: 'Preparing' }[status] || statusLabel(status));
const gradeName = id => grades.value.find(g => g.id === id)?.name || 'Grade';
const subjectName = id => subjects.value.find(s => s.id === id)?.name || 'Subject';
const message = e => Object.values(e.response?.data?.errors || {}).flat()[0] || e.response?.data?.message || 'Could not load this information. Please try again.';
function formatElapsedTime(seconds) {
    const hours = Math.floor(seconds / 3600);
    const minutes = Math.floor(seconds % 3600 / 60);
    return [hours && `${hours} hr`, minutes && `${minutes} min`, `${seconds % 60} sec`].filter(Boolean).join(' ');
}
function formatAverageTime(seconds) {
    if (seconds < 60) return `${seconds}s`;
    const minutes = Math.round(seconds / 60);
    const hours = Math.floor(minutes / 60);
    return hours ? `${hours}h ${minutes % 60}m` : `${minutes}m`;
}
const paperPurpose = purpose => ({ revision: 'Revision', follow_up: 'Follow-up', topic_practice: 'Topic test' }[purpose] || 'Test paper');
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
    const params = { page: page.value, ...(studentId.value ? { student_id: Number(studentId.value), grade: paperGrade.value || undefined, subject: paperSubject.value || undefined, topic: paperTopic.value || undefined, status: paperStatus.value || undefined } : { view: studentView.value, subject: studentSubject.value || undefined, include_practice: 1 }) };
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
        if (!managedAccount.value) {
            studentSummary.value = list.value.data.summary || null;
            studentSubjects.value = list.value.data.subjects || [];
        }
    } else error.value = message(list.reason);
    automationError.value = automatic.status === 'rejected' ? message(automatic.reason) : '';
    if (automatic.status === 'fulfilled') enrolments.value = automatic.value?.data.data || [];
}
async function load() {
    if (route.params.paper) return openPaper(String(route.params.paper), false);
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
    if (navigate) return router.push({ name: 'testPaper', params: { paper: id }, query: route.query });
    const generation = ++paperGeneration;
    listGeneration++;
    busy.value = true;
    error.value = '';
    if (paper.value?.id !== id) {
        clearImages();
        paper.value = null;
        window.scrollTo(0, 0);
    }
    try {
        const { data } = await api.get(`/test-papers/${id}`);
        if (generation !== paperGeneration) return;
        clearImages();
        setPaper(data);
        data.questions.forEach(q => (q.content.diagrams || []).forEach(d => loadImage(d.url)));
    }
    catch (e) { if (generation === paperGeneration) error.value = message(e); }
    finally { if (generation === paperGeneration) busy.value = false; }
}
function openHistoryItem(item) {
    if (item.kind === 'practice') return router.push({ name: 'topicPractice', query: { attempt: item.id } });
    return openPaper(item.id);
}
async function closePaper() { if (!(await leaveSafely())) return; paperGeneration++; clearImages(); paper.value = null; busy.value = false; router.push({ name: 'testPapers', query: route.query }); }
function setPaper(data) { paper.value = data; revision.value = data.responses?.revision || 0; const saved = Object.fromEntries((data.responses?.answers || []).map(a => [a.number, a])); drafts.value = Object.fromEntries(data.questions.map(q => [q.number, { answer: saved[q.number]?.answer || '', working: saved[q.number]?.working || '', answer_ink: saved[q.number]?.answer_ink ?? null, working_ink: saved[q.number]?.working_ink ?? null }])); dirty.value.clear(); openWorking.value = {}; saveError.value = ''; conflict.value = false; confirmSubmission.value = false; questionPage.value = 1; }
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
async function reviewQuestion(index) {
    const question = paper.value?.questions[index];
    if (!question) return;
    await goToPage(Math.floor(index / questionsPerPage.value) + 1, false);
    await nextTick();
    const target = document.getElementById(`review-question-${question.number}`);
    target?.focus({ preventScroll: true });
    target?.scrollIntoView({ block: 'start', behavior: 'smooth' });
}
async function startPaper() {
    const generation = paperGeneration;
    starting.value = true;
    busy.value = true;
    try {
        const { data } = await api.post(`/test-papers/${paper.value.id}/start`);
        if (generation !== paperGeneration) return;
        setPaper(data);
        attention.refresh(true);
    } catch (e) {
        if (generation === paperGeneration) error.value = message(e);
    } finally {
        if (generation === paperGeneration) busy.value = false;
        starting.value = false;
    }
}
async function prepareSubmit() {
    if (busy.value || confirmSubmission.value) return;
    confirmSubmission.value = true;
    const generation = paperGeneration;
    answerEditors.forEach(editor => editor?.closeKeyboard());
    try {
        await flushAnswers();
        if (generation !== paperGeneration || !canEdit.value) return;
        confirmSubmission.value = true;
        const missing = missingAnswers.value;
        const confirmed = await showConfirm({
            title: 'Submit your test?',
            message: (missing.length ? `You have ${missing.length} unanswered questions (${missing.join(', ')}). They will receive zero marks. ` : '') + 'After submission, you cannot change your answers.',
            confirmText: 'Submit test',
            cancelText: 'Keep working',
        });
        if (confirmed && confirmSubmission.value) await submitPaper();
    } catch {
        await showAlert({ title: 'Unable to save', message: saveError.value || 'Please retry saving your answers before submitting.' });
    } finally {
        if (generation === paperGeneration) confirmSubmission.value = false;
    }
}
async function submitPaper() {
    if (!confirmSubmission.value || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        await flushAnswers();
        const { data } = await api.post(`/test-papers/${paper.value.id}/submit`, { revision: revision.value, confirm_incomplete: true });
        setPaper(data);
        await nextTick();
        savePanel.value?.focus({ preventScroll: true });
        savePanel.value?.scrollIntoView({ block: 'start' });
        await loadLists();
        await attention.refresh(true);
    } catch (e) {
        error.value = message(e);
        await showAlert({ title: 'Submission failed', message: error.value });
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
watch([studentView, studentSubject], async () => {
    if (managedAccount.value || viewingPaper.value) return;
    page.value = 1;
    error.value = '';
    loading.value = true;
    const generation = listGeneration + 1;
    await loadLists();
    if (generation === listGeneration) loading.value = false;
});
async function changePage(delta) { page.value += delta; loading.value = true; await loadLists(); loading.value = false; }
watch(() => route.params.paper, id => {
    starting.value = false;
    if (id) {
        if (paper.value?.id !== id) openPaper(String(id), false);
        return;
    }
    paperGeneration++;
    clearImages();
    paper.value = null;
    dirty.value.clear();
    drafts.value = {};
    busy.value = false;
    if (route.name === 'testPapers') load();
});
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
.toolbar-button svg, .timing-panel summary svg {
    width: 17px;
    height: 17px;
    flex-shrink: 0;
}

.course-fields label { color: var(--paper-accent); font-size: .875rem; font-weight: 650; }
.papers-page select { background: var(--app-base); color-scheme: dark; }
.papers-page select option { background: var(--app-panel); }

.papers-workspace, .staff-tools { display: grid; align-items: start; gap: clamp(12px, 1.7vw, 22px); }
.papers-workspace { grid-template-columns: minmax(0, 1fr); margin-top: 14px; }
.staff-tools { grid-template-columns: minmax(0, 1fr); }
.paper-overview { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.overview-metric { display: flex; align-items: center; gap: 10px; padding: 11px 12px; min-width: 0; border: 1px solid var(--app-border); border-radius: 12px; background: var(--app-panel); }
.overview-metric > div { min-width: 0; }
.overview-metric small { display: block; color: var(--app-muted); font-size: .76rem; line-height: 1.25; overflow-wrap: anywhere; }
.overview-metric strong { display: block; margin-top: 4px; color: var(--app-text); font-size: 1.25rem; font-weight: 750; font-variant-numeric: tabular-nums; line-height: 1.2; }
.overview-icon { flex: 0 0 34px; width: 34px; height: 34px; display: grid; place-items: center; border-radius: 9px; }
.overview-icon svg { width: 20px; height: 20px; }
.submitted-icon { background: #818cf825; color: #c7d2fe; }
.mark-icon { background: #34d39925; color: #86efac; }
.time-icon { background: #38bdf822; color: #7dd3fc; }
.overview-note { grid-column: 1 / -1; color: var(--app-muted); font-size: .72rem; margin: 0; }
@media (max-width: 540px) {
    .paper-overview { gap: 5px; }
    .overview-metric { padding: 8px 6px; align-items: flex-start; }
    .overview-icon { display: none; }
    .overview-metric small { font-size: .67rem; }
    .overview-metric strong { font-size: 1rem; }
}

.panel-surface {
    min-width: 0;
    padding: clamp(12px, 2vw, 22px);
    border: 1px solid var(--app-border);
    border-radius: var(--app-radius);
    background: var(--app-panel);
    box-shadow: var(--app-shadow);
}
.student-paper-heading { background: var(--app-panel); border-color: var(--app-border); padding: clamp(12px, 2vw, 20px); }
.student-paper-heading .heading-title p { color: var(--app-muted); font-size: .82rem; margin: 4px 0 0; }
.student-paper-heading .heading-icon { background: #818cf828; color: #c7d2fe; border-color: #818cf84d; }
.student-paper-heading .refresh-papers { width: 44px; padding: 0; flex: 0 0 44px; }
.student-list-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
.student-list-heading select { min-width: 0; max-width: 100%; }
.paper-views { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 4px; padding: 4px; border-radius: 12px; background: var(--app-inset); margin-bottom: 16px; }
.papers-page .paper-views button { display: flex; justify-content: center; align-items: center; gap: 6px; padding: 6px 4px; border-color: transparent; background: transparent; color: var(--app-muted); min-width: 0; font-size: .85rem; }
.paper-views button span { min-width: 21px; padding: 2px 4px; border-radius: 6px; color: inherit; background: #818cf820; font-size: .72rem; font-variant-numeric: tabular-nums; }
.papers-page .paper-views button[aria-pressed="true"] { border-color: #818cf85c; background: #818cf829; color: #e0e7ff; }
.student-paper-sections { display: grid; gap: 20px; }
.student-paper-section h3 { margin: 0 0 8px; font-size: .92rem; font-weight: 750; color: var(--app-muted); }
.student-paper-rows { display: grid; gap: 6px; }
.papers-page .student-paper-row { display: grid; grid-template-columns: 38px minmax(0, 1fr) minmax(0, auto); align-items: center; gap: 10px; width: 100%; padding: 10px 12px; text-align: left; min-height: 72px; border-color: var(--app-border); background: var(--app-glass); }
.papers-page .student-paper-row:hover:enabled { background: var(--app-glass-hover); border-color: #818cf866; }
.student-paper-icon { display: grid; place-items: center; width: 38px; height: 38px; border-radius: 10px; background: #818cf825; color: #c7d2fe; }
.student-paper-icon svg { width: 21px; height: 21px; }
.student-paper-row[data-state="marked"] .student-paper-icon { background: #34d39922; color: #86efac; }
.student-paper-row[data-state="started"] .student-paper-icon { background: #fbbf2422; color: #fcd34d; }
.student-paper-row[data-state="available"] .student-paper-icon { background: #38bdf822; color: #7dd3fc; }
.student-paper-identity { display: grid; min-width: 0; gap: 3px; overflow-wrap: anywhere; }
.student-paper-identity strong { font-size: 1rem; font-weight: 750; line-height: 1.3; }
.student-paper-identity small { color: var(--app-muted); font-size: .75rem; font-weight: 500; line-height: 1.35; }
.student-paper-result { display: grid; justify-items: end; gap: 4px; min-width: 0; text-align: right; }
.student-paper-result .paper-state { font-size: .72rem; text-align: center; }
.student-paper-score { color: #86efac; font-size: .95rem; font-variant-numeric: tabular-nums; }
.student-paper-score small { color: var(--app-muted); font-size: .7rem; margin-left: 3px; }
.student-paper-action { display: inline-flex; align-items: center; justify-content: flex-end; gap: 4px; color: var(--paper-accent); font-size: .77rem; }
.student-paper-action svg { width: 14px; height: 14px; flex-shrink: 0; }
.student-paper-row[data-state="available"] .student-paper-action, .student-paper-row[data-state="started"] .student-paper-action { color: #bae6fd; font-weight: 750; }
@media (max-width: 540px) {
    .student-paper-heading .heading-title p { display: none; }
    .student-paper-heading .actions { gap: 6px; }
    .student-paper-heading .actions > .toolbar-button { font-size: .75rem; padding: 6px 8px; }
    .student-paper-heading .actions > .refresh-papers { flex: 0 0 44px; }
    .papers-page .student-paper-row { grid-template-columns: 30px minmax(0, 1fr) minmax(0, 91px); padding: 9px 8px; gap: 7px; }
    .student-paper-icon { width: 30px; height: 30px; border-radius: 8px; }
    .student-paper-icon svg { width: 17px; height: 17px; }
    .student-paper-identity strong { font-size: .88rem; }
    .student-paper-identity small { font-size: .7rem; }
    .student-paper-result .paper-state { font-size: .66rem; padding: 3px 5px; }
    .student-paper-score { font-size: .85rem; }
    .student-paper-action { font-size: .7rem; }
}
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
.diagram { min-width: 0; }
.diagram img { max-width: 100%; height: auto; }
.question :deep(math) { max-width: 100%; }

@media (max-width: 540px) {
    .page-heading > .actions { flex: 1 0 100%; }
    .page-heading > .actions > * { flex: 1 0 auto; }
    .course-fields { grid-template-columns: minmax(0, 1fr); }
    .papers-page select { font-size: 1rem; }
}
</style>
<style scoped>
</style>
<style scoped src="./common/test-reader.css"></style>
