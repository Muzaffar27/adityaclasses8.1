<template>
    <Layout title="" :loading="loading" :show-back="false">
        <main class="dashboard-surface">
            <header class="dashboard-heading">
                <div>
                    <h1>{{ firstName ? `Hi, ${firstName}` : 'My learning' }}</h1>
                    <p v-if="dashboard.student.grade">{{ dashboard.student.grade }}</p>
                </div>
                <router-link class="profile-link" :to="{ name: 'profile' }">
                    <span class="profile-avatar" aria-hidden="true"><template v-if="initials">{{ initials }}</template><UserIcon v-else /></span>
                    <span>Profile</span>
                </router-link>
            </header>

            <AnnouncementBanner />

            <div v-if="error" class="dashboard-alert" role="alert">
                <ExclamationTriangleIcon aria-hidden="true" />
                <div><strong>We could not load your dashboard</strong><p>{{ error }}</p></div>
                <button type="button" @click="fetchDashboard">Try again</button>
            </div>

            <template v-else-if="!loading">
                <section class="quick-access" aria-labelledby="quick-access-heading">
                    <h2 id="quick-access-heading">Quick access</h2>
                    <div class="quick-grid" :class="{ 'without-lesson': !dashboard.continue_learning && !primaryCourse }">
                        <article class="course-library quick-card card-click-surface" aria-labelledby="quick-courses-heading">
                            <span class="study-ribbon">Study</span>
                            <header class="quick-card-heading">
                                <span class="quick-card-icon"><BookOpenIcon aria-hidden="true" /></span>
                                <h3 id="quick-courses-heading">My Courses</h3>
                            </header>
                            <footer class="quick-card-actions">
                                <p class="quick-card-summary">Lessons and study materials</p>
                                <router-link class="quick-card-button card-primary-action" :to="{ name: 'myCourses' }" aria-label="Browse all courses">Browse</router-link>
                            </footer>
                        </article>

                        <article v-if="dashboard.continue_learning || primaryCourse" class="lesson-shortcut quick-card card-click-surface" aria-labelledby="quick-lesson-heading">
                            <header class="quick-card-heading">
                                <span class="quick-card-icon"><PlayIcon aria-hidden="true" /></span>
                                <h3 id="quick-lesson-heading">{{ dashboard.continue_learning ? 'Continue learning' : 'Start learning' }}</h3>
                            </header>
                            <footer class="quick-card-actions">
                                <div v-if="dashboard.continue_learning" class="lesson-copy">
                                    <strong>{{ dashboard.continue_learning.title }}</strong>
                                    <small><template v-if="dashboard.continue_learning.video_type === 'answer'">Answer video · </template>{{ dashboard.continue_learning.progress_percent }}% watched · {{ formatTime(dashboard.continue_learning.position_seconds) }}</small>
                                    <div class="progress-track" role="progressbar" aria-label="Lesson watched" :aria-valuenow="dashboard.continue_learning.progress_percent" aria-valuemin="0" aria-valuemax="100">
                                        <span :style="{ width: `${dashboard.continue_learning.progress_percent}%` }"></span>
                                    </div>
                                </div>
                                <div v-else class="lesson-copy">
                                    <strong>{{ primaryCourse.subject }}</strong>
                                    <small>{{ primaryCourse.lesson_count }} {{ primaryCourse.lesson_count === 1 ? 'lesson' : 'lessons' }}</small>
                                </div>
                                <button v-if="dashboard.continue_learning" class="quick-card-button card-primary-action" type="button" @click="resumeLesson">Resume</button>
                                <router-link v-else class="quick-card-button card-primary-action" :to="{ name: 'lesson', params: { subjectId: primaryCourse.subject_id, gradeId: primaryCourse.grade_id } }" :aria-label="`Browse ${primaryCourse.subject} lessons`">Browse</router-link>
                            </footer>
                        </article>

                        <DashboardTestPapers class="quick-papers" />
                    </div>
                </section>

                <div class="dashboard-workspace" :class="{ 'without-activity': !dashboard.recent_activity.length }">
                    <DashboardPerformance :courses="dashboard.topic_performance">
                        <template #empty>
                            <div class="results-message card-click-surface">
                                <span class="action-icon"><ClipboardDocumentCheckIcon aria-hidden="true" /></span>
                                <div>
                                    <template v-if="dashboard.submittedTests">
                                        <strong>No grades to show yet</strong>
                                        <p>Your subject results will appear here when marked grades are available.</p>
                                    </template>
                                    <template v-else-if="attention.next">
                                        <strong>{{ attention.next.status === 'started' ? 'Finish your first test paper' : 'Take your first test paper' }}</strong>
                                        <p>Once your paper is marked, you’ll see your subject grade and topic results here.</p>
                                    </template>
                                    <template v-else-if="attention.loading || attention.error">
                                        <strong>Subject grades start with a marked paper</strong>
                                        <p>Check Test papers to see what’s available.</p>
                                    </template>
                                    <template v-else>
                                        <strong>Waiting for your first test paper</strong>
                                        <p>Keep working through your lessons. When a test paper is available, you’ll find it under Test papers.</p>
                                    </template>
                                </div>
                                <router-link v-if="attention.next && !dashboard.submittedTests" class="result-action card-primary-action" :to="{ name: 'testPaper', params: { paper: attention.next.id } }">
                                    {{ attention.next.status === 'started' ? 'Resume paper' : 'Start paper' }} <ArrowRightIcon aria-hidden="true" />
                                </router-link>
                                <router-link v-else class="result-action card-primary-action" :to="{ name: 'testPapers' }">View papers <ArrowRightIcon aria-hidden="true" /></router-link>
                            </div>
                        </template>
                    </DashboardPerformance>
                    <section v-if="dashboard.recent_activity.length" class="activity-panel" aria-labelledby="recent-activity-heading">
                        <h2 id="recent-activity-heading">Recent activity</h2>
                        <div class="activity-list">
                            <button v-for="item in dashboard.recent_activity" :key="item.id" class="activity-row" type="button" @click="openActivity(item)">
                                <span class="activity-icon">
                                    <DocumentTextIcon v-if="item.resource_type.startsWith('pdf_')" aria-hidden="true" />
                                    <PlayIcon v-else aria-hidden="true" />
                                </span>
                                <span class="activity-copy"><strong>{{ item.title }}</strong><small>{{ item.subject }} · {{ item.topic }} · {{ resourceLabels[item.resource_type] }}</small></span>
                                <time :datetime="item.last_viewed_at">{{ activityDate(item.last_viewed_at) }}</time>
                            </button>
                        </div>
                    </section>
                </div>
            </template>
        </main>
    </Layout>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowRightIcon, BookOpenIcon, ClipboardDocumentCheckIcon, DocumentTextIcon, ExclamationTriangleIcon, PlayIcon, UserIcon } from '@heroicons/vue/24/outline'
import api from '../api'
import AnnouncementBanner from './common/AnnouncementBanner.vue'
import Layout from './common/Layout.vue'
import { useTestPaperAttentionStore } from '../stores/testPaperAttention'
import DashboardTestPapers from './DashboardTestPapers.vue'
import DashboardPerformance from './DashboardPerformance.vue'

const router = useRouter()
const attention = useTestPaperAttentionStore()
const loading = ref(true)
const error = ref('')
const dashboard = reactive({
    student: { name: '', grade_id: null, grade: null },
    courses: [], continue_learning: null, recent_activity: [], topic_performance: [], submittedTests: 0,
})

const nameParts = computed(() => (dashboard.student.name?.trim() || '').split(/\s+/).filter(Boolean))
const firstName = computed(() => nameParts.value[0])
const initials = computed(() => nameParts.value.slice(0, 2).map(part => Array.from(part)[0]).join('').toUpperCase())
const primaryCourse = computed(() => {
    const gradeId = dashboard.student.grade_id
    return (gradeId && dashboard.courses.find(course => Number(course.grade_id) === Number(gradeId))) || dashboard.courses[0]
})

async function fetchDashboard() {
    loading.value = true
    error.value = ''
    try {
        const { data } = await api.get('/student/dashboard')
        Object.assign(dashboard.student, data.student)
        dashboard.courses = data.courses || []
        dashboard.continue_learning = data.continue_learning || null
        dashboard.recent_activity = data.recent_activity || []
        dashboard.topic_performance = data.topic_performance || []
        dashboard.submittedTests = data.stats?.tests_attempted ?? 0

    } catch (requestError) {
        console.error('Could not fetch student dashboard', requestError)
        error.value = 'Please check your connection and try again.'
    } finally { loading.value = false }
}

function resumeLesson() {
    const item = dashboard.continue_learning
    if (!item) return
    router.push({ name: 'lesson', params: { subjectId: item.subject_id, gradeId: item.grade_id }, query: { resume: item.lesson_id, video: item.video_type } })
}
const resourceLabels = { lesson: 'Lesson video', answer: 'Answer video', pdf_lesson: 'Lesson PDF', pdf_question: 'Question PDF 1', pdf_question2: 'Question PDF 2', pdf_answer: 'Answer PDF' }
function openActivity(item) {
    const query = { resume: item.lesson_id }
    if (item.resource_type.startsWith('pdf_')) query.pdf = item.resource_type.slice(4)
    else query.video = item.resource_type
    router.push({ name: 'lesson', params: { subjectId: item.subject_id, gradeId: item.grade_id }, query })
}
function activityDate(value) {
    const date = new Date(value)
    if (Number.isNaN(date.getTime())) return ''
    const dayFormatter = new Intl.DateTimeFormat('en-CA', { timeZone: 'Indian/Mauritius', year: 'numeric', month: '2-digit', day: '2-digit' })
    const day = dayFormatter.format(date)
    const now = new Date()
    if (day === dayFormatter.format(now)) return 'Today'
    if (day === dayFormatter.format(new Date(now.getTime() - 86400000))) return 'Yesterday'
    return new Intl.DateTimeFormat('en-GB', { timeZone: 'Indian/Mauritius', day: 'numeric', month: 'short', year: 'numeric' }).format(date)
}
function formatTime(seconds) {
    const total = Math.max(0, Number(seconds) || 0)
    const hours = Math.floor(total / 3600)
    const minutes = Math.floor((total % 3600) / 60)
    const remaining = Math.floor(total % 60)
    return hours ? `${hours}:${String(minutes).padStart(2, '0')}:${String(remaining).padStart(2, '0')}` : `${minutes}:${String(remaining).padStart(2, '0')}`
}

onMounted(fetchDashboard)
</script>

<style scoped lang="scss">
@use '../../sass/page';

.dashboard-surface {
    @include page.learning-page;
    max-width: 88rem;
    min-width: 0;
}

.dashboard-heading { display: flex; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; padding: .2rem 0; }
.dashboard-heading > div { min-width: 0; overflow-wrap: anywhere; }
.dashboard-heading h1 { font-size: clamp(1.35rem, 2.5vw, 1.8rem); font-weight: 750; letter-spacing: -.025em; margin: 0; }
.dashboard-heading p { color: var(--app-muted); font-size: .86rem; margin: 0; }
.profile-link { display: inline-flex; align-items: center; gap: .45rem; min-height: 44px; padding: .35rem .65rem .35rem .35rem; border: 1px solid var(--app-border); border-radius: 100px; background: var(--app-glass); color: var(--app-text); font-size: .8rem; font-weight: 700; }
.profile-avatar { display: grid; place-items: center; flex-shrink: 0; width: 30px; height: 30px; border-radius: 50%; background: #818cf829; color: #e0e7ff; }
.profile-avatar svg { width: 18px; height: 18px; }

.quick-access { --quick-radius: 16px; margin-bottom: 1.2rem; }
.quick-access > h2 { display: flex; align-items: center; gap: .65rem; margin: 0 0 .65rem; color: var(--app-text); font-size: 1rem; font-weight: 750; }
.quick-access > h2::after { content: ''; flex: 1; height: 1px; background: linear-gradient(90deg, var(--app-border), transparent); }
.quick-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: .75rem; }
.quick-grid:not(:has(.paper-disclosure[aria-expanded='true'])) { grid-auto-rows: 1fr; }
.quick-card {
    display: flex;
    flex-direction: column;
    position: relative;
    min-width: 0;
    min-height: 98px;
    padding: .65rem .85rem;
    border: 1px solid var(--app-border);
    border-radius: var(--quick-radius);
    color: var(--app-text);
    overflow-wrap: anywhere;
}
.quick-grid :deep(.quick-card-heading) { display: flex; align-items: center; flex-wrap: wrap; gap: .45rem; min-height: 44px; }
.quick-grid :deep(.quick-card-heading h3) { flex: 1; min-width: 0; margin: 0; color: var(--app-text); font-size: .95rem; font-weight: 750; }
.quick-grid :deep(.quick-card-icon) {
    display: grid;
    place-items: center;
    flex-shrink: 0;
    width: 31px;
    height: 31px;
    border-radius: 8px;
    background: var(--quick-icon-bg);
    color: var(--quick-accent);
}
.quick-grid :deep(.quick-card-icon svg) { width: 17px; height: 17px; }
.quick-grid :deep(.quick-card-link) { display: inline-flex; align-items: center; gap: .25rem; min-height: 44px; color: var(--quick-accent); font-size: .76rem; font-weight: 700; }
.quick-grid :deep(.quick-card-link:hover) { text-decoration: underline; }
.quick-grid :deep(.quick-card-link svg) { width: 14px; height: 14px; }
.quick-grid :deep(.quick-card-actions) { display: flex; align-items: flex-end; gap: .5rem; justify-content: flex-end; margin-top: auto; padding-top: .25rem; }
.quick-grid :deep(.quick-card-button) {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    width: 6rem;
    height: 44px;
    padding: 0 .65rem;
    border: 1px solid transparent;
    border-radius: 9px;
    background: var(--quick-accent);
    color: var(--quick-button-text);
    font: inherit;
    font-size: .78rem;
    font-weight: 750;
    cursor: pointer;
}
.quick-grid :deep(.quick-card-button:hover) { opacity: .9; }
.lesson-copy, .quick-card-summary { flex: 1; min-width: 0; }
.quick-card-summary { align-self: center; }
.lesson-copy strong { display: block; font-size: .85rem; font-weight: 650; }
.lesson-copy small, .quick-card-summary { display: block; color: var(--app-muted); font-size: .8rem; margin: .25rem 0; }
.action-icon { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 10px; background: #818cf829; color: var(--app-accent); }
.action-icon svg { width: 19px; height: 19px; }

.course-library {
    --quick-accent: #c7d2fe;
    --quick-icon-bg: #818cf835;
    --quick-button-text: #272159;
    border-color: #818cf863;
    background: radial-gradient(ellipse at top left, #6366f133, transparent 80%), var(--app-panel);
}
.study-ribbon {
    position: absolute;
    top: -.5rem;
    right: .85rem;
    padding: .1rem .55rem;
    border-radius: 999px;
    background: linear-gradient(90deg, #4f46e5, #7c3aed);
    color: #fff;
    font-size: .61rem;
    text-transform: uppercase;
    letter-spacing: .08em;
    font-weight: 750;
}
.lesson-shortcut {
    --quick-accent: #fdba74;
    --quick-icon-bg: #fb923c22;
    --quick-button-text: #431407;
    border-color: #fb923c55;
    background: radial-gradient(ellipse at top left, #fb923c20, transparent 80%), var(--app-panel);
}

@media (prefers-reduced-motion: no-preference) {
    .course-library { animation: study-heartbeat 2.8s ease-out infinite; }
}

@keyframes study-heartbeat {
    0%, 24%, 100% { box-shadow: 0 0 0 0 #818cf800; }
    8% { box-shadow: 0 0 0 3px #818cf84d; }
    16% { box-shadow: 0 0 0 1px #818cf820; }
    25% { box-shadow: 0 0 0 4px #818cf83d; }
    48% { box-shadow: 0 0 0 7px #818cf800; }
}

.result-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    min-height: 44px;
    padding: .35rem .7rem;
    border: 1px solid transparent;
    border-radius: 9px;
    font-size: .78rem;
    font-weight: 750;
    cursor: pointer;
}
.progress-track { height: 3px; margin-top: .3rem; border-radius: 4px; background: var(--app-glass-hover); overflow: hidden; }
.progress-track span { display: block; height: 100%; border-radius: inherit; background: #fb923c; }

.dashboard-workspace { display: grid; align-items: start; gap: .9rem; min-width: 0; }

.results-message { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: .65rem; margin-top: .75rem; padding: .8rem; border: 1px solid var(--app-border); border-radius: 12px; background: var(--app-inset); }
.results-message strong { color: var(--app-text); font-size: .9rem; }
.results-message p { margin: .2rem 0 0; color: var(--app-muted); font-size: .82rem; }
.results-message .result-action { grid-column: 2; justify-self: start; background: #818cf829; border-color: #a5b4fc55; color: #e0e7ff; }
.result-action svg { width: 15px; height: 15px; }
.activity-panel { min-width: 0; padding: .65rem 0; }
.activity-panel h2 { margin: 0 0 .5rem; font-size: 1rem; font-weight: 750; }
.activity-list { position: relative; }
.activity-list::before { content: ''; position: absolute; z-index: 0; left: 15px; top: 1.25rem; bottom: 1.75rem; width: 1px; background: #818cf848; }
.activity-row { position: relative; display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: .15rem .65rem; width: 100%; padding: .35rem 0 .7rem; border: 0; border-radius: 10px; background: transparent; color: var(--app-text); text-align: left; cursor: pointer; }
.activity-icon { display: grid; place-items: center; grid-row: span 2; width: 31px; height: 31px; border: 1px solid #818cf84a; border-radius: 50%; background: var(--app-panel); color: var(--app-accent); }
.activity-icon svg { width: 16px; height: 16px; }
.activity-copy { display: grid; overflow-wrap: anywhere; }
.activity-copy strong { font-size: .82rem; }
.activity-copy small, .activity-row time { color: var(--app-muted); font-size: .75rem; }
.activity-row time { grid-column: 2; }

.dashboard-alert { display: flex; align-items: center; gap: .65rem; padding: .8rem; border: 1px solid #fb71854a; border-radius: 14px; color: #fecdd3; background: #be123c24; }
.dashboard-alert svg { flex-shrink: 0; width: 22px; }
.dashboard-alert div { flex: 1; }
.dashboard-alert p { margin: 0; font-size: .8rem; }
.dashboard-alert button { min-height: 44px; padding: .4rem .65rem; border: 0; border-radius: 8px; background: #be123c; color: white; cursor: pointer; }
.profile-link:hover, .activity-row:hover, .result-action:hover { background: var(--app-glass-hover); }
.dashboard-surface a:focus-visible, .dashboard-surface button:focus-visible { outline: 2px solid var(--app-accent); outline-offset: 2px; }

@media (min-width: 700px) {
    .quick-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .quick-grid.without-lesson { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .quick-card, .quick-papers { min-height: 118px; }
    .quick-grid:has(.paper-disclosure[aria-expanded='true']) > .quick-card { align-self: start; }
}

@media (min-width: 960px) {
    .dashboard-workspace:not(.without-activity) { grid-template-columns: minmax(0, 2.3fr) minmax(0, 1fr); }
}
</style>
