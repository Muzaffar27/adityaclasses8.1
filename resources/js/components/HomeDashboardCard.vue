<template>
    <router-link :to="{ name: 'dashboard' }" class="dashboard-action" :data-card="card.kind"
        :style="{ '--accent': accent }">
        <div class="card-heading">
            <span class="symbol"><component :is="icons[card.kind] || Squares2X2Icon" aria-hidden="true" /></span>
            Dashboard
            <ArrowRightIcon class="arrow" aria-hidden="true" />
        </div>
        <div v-if="card.kind === 'lesson'" class="details">
            <div class="row">
                <strong>{{ card.topic || card.title }}</strong>
                <b v-if="card.duration_seconds">{{ card.progress_percent }}%</b>
            </div>
            <div v-if="card.duration_seconds" class="track">
                <div :style="{ width: card.progress_percent + '%' }"></div>
            </div>
            <div class="row">
                <span>Last {{ card.video_type === 'answer' ? 'answer' : 'lesson' }} · {{ card.subject }}</span>
                <small v-if="card.duration_seconds">{{ time(card.position_seconds) }} / {{ time(card.duration_seconds) }}</small>
            </div>
        </div>
        <div v-else-if="card.kind === 'grades'" class="details">
            <div class="row"><strong>{{ card.name }}</strong><span>{{ card.subject }}</span></div>
            <div class="plot" role="img" :aria-label="'Grades, oldest to newest: ' + card.points.map(p => p.grade).join(', ')">
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                    <polygon :points="'0,100 ' + line + ' 100,100'" fill="currentColor" opacity=".1" />
                    <polyline :points="line" stroke="currentColor" fill="none" stroke-width="2"
                        stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                </svg>
                <span v-for="point in card.points" :key="point.x" class="grade-point"
                    :style="{ left: point.x + '%', top: point.y + '%' }">
                    <b>{{ point.grade }}</b>
                </span>
            </div>
        </div>
        <div v-else-if="card.kind === 'subjects'" class="details">
            <strong>Subject grades</strong>
            <div v-for="row in card.rows" :key="row.name" class="row subject-grade">
                <span>{{ row.name }}</span>
                <div class="track"><div :style="{ width: row.percent + '%' }"></div></div>
                <b>{{ row.grade }}</b>
            </div>
        </div>
        <div v-else-if="card.kind === 'podium'" class="details">
            <strong>Top three topics</strong>
            <div class="podium">
                <div v-for="(topic, rank) in card.topics" :key="rank" :title="topic.subject + ' · ' + topic.name">
                    <b>{{ topic.latest.grade }}</b>
                    <span>{{ topic.name }}</span>
                </div>
            </div>
        </div>
        <div v-else-if="card.kind === 'average' || card.kind === 'remaining'" class="row">
            <div class="details">
                <strong>{{ card.kind === 'average' ? 'Test average' : card.topic || card.title }}</strong>
                <span>{{ card.kind === 'average' ? 'Marked papers' : time(card.remaining) + ' left · ' + card.subject }}</span>
            </div>
            <div class="ring" :style="{ '--progress': gauge + '%' }"><b>{{ gauge }}%</b></div>
        </div>
        <div v-else-if="card.kind === 'lessons' || card.kind === 'submitted'" class="row counter">
            <b>{{ card.count }}</b>
            <div class="details">
                <strong v-if="card.kind === 'lessons'">{{ card.count === 1 ? 'Lesson' : 'Lessons' }} available</strong>
                <strong v-else>{{ card.count === 1 ? 'Test' : 'Tests' }} submitted</strong>
                <span>{{ card.kind === 'lessons' ? 'Across your courses' : 'All subjects' }}</span>
            </div>
        </div>
        <div v-else-if="card.kind === 'pdf'" class="row">
            <b class="pdf">PDF</b>
            <div class="details">
                <span>Recently opened · {{ card.subject }}</span>
                <strong>{{ card.title || card.topic }}</strong>
                <span>{{ pdfLabels[card.resource_type] }}</span>
            </div>
        </div>
        <div v-else-if="topicLabels[card.kind]" class="details">
            <span class="caption">{{ topicLabels[card.kind] }}</span>
            <div class="row">
                <div class="details">
                    <strong>{{ card.name }}</strong>
                    <span>{{ card.subject }}</span>
                </div>
                <div class="badges">
                    <template v-if="card.kind === 'improved' || card.kind === 'drop'">
                        <b>{{ card.previous.grade }}</b>
                        <component :is="card.kind === 'improved' ? ArrowTrendingUpIcon : ArrowTrendingDownIcon" aria-hidden="true" />
                    </template>
                    <b v-for="n in card.kind === 'consistent' ? 3 : 1" :key="n">{{ card.latest.grade }}</b>
                </div>
            </div>
        </div>
        <div v-else-if="card.kind === 'test'" class="row">
            <div class="details">
                <strong>Next test · {{ card.subject }}</strong>
                <span>{{ card.grade }} · {{ card.counted === 3 ? '3 topics counted' : card.counted === 2 ? '1 topic to go' : (3 - card.counted) + ' topics to go' }}</span>
            </div>
            <div class="ring" :style="{ '--progress': (card.counted / 3 * 100) + '%' }">
                <b>{{ card.counted }}/3</b>
            </div>
        </div>
        <div v-else-if="card.kind === 'overview'" class="row">
            <span>{{ card.courses }} {{ card.courses === 1 ? 'course' : 'courses' }}</span>
            <span>{{ card.tests }} {{ card.tests === 1 ? 'test' : 'tests' }} submitted</span>
        </div>
    </router-link>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, shallowRef } from 'vue'
import { ArrowRightIcon, Squares2X2Icon, TrophyIcon, ArrowTrendingUpIcon, ArrowTrendingDownIcon,
    BookOpenIcon, ClipboardDocumentCheckIcon, ClockIcon, DocumentTextIcon, ChartBarIcon,
    StarIcon, AcademicCapIcon, LightBulbIcon, ChartPieIcon } from '@heroicons/vue/24/outline'
import api from '../api'
import { draw, homeCards } from '../utils/homeCard.mjs'

const props = defineProps({ accountId: { type: [Number, String], required: true } })
const card = shallowRef({})
const icons = {
    best: TrophyIcon, improved: ArrowTrendingUpIcon, drop: ArrowTrendingDownIcon, consistent: StarIcon,
    lessons: BookOpenIcon, submitted: ClipboardDocumentCheckIcon, remaining: ClockIcon, pdf: DocumentTextIcon,
    subjects: ChartBarIcon, podium: AcademicCapIcon, review: LightBulbIcon, average: ChartPieIcon,
}
const topicLabels = {
    best: 'Best topic · Latest grades', improved: 'Most improved', drop: 'Recent grade drop',
    consistent: 'Same grade · Last 3 tests', review: 'Topic to revise',
}
const pdfLabels = { pdf_lesson: 'Lesson notes', pdf_question: 'Questions 1', pdf_question2: 'Questions 2', pdf_answer: 'Answers' }
const line = computed(() => card.value.points.map(point => point.x + ',' + point.y).join(' '))
const gauge = computed(() => card.value.kind === 'average' ? card.value.score :
    Math.round(100 * card.value.remaining / card.value.duration_seconds))
const controller = new AbortController()
const options = { signal: controller.signal, timeout: 10000 }
const key = 'home.dashboard.' + props.accountId
// Fixed OKLCH lightness and chroma keep all twelve hues equally soft.
const hues = [180, 205, 230, 255, 280, 305, 330, 355, 25, 55, 90, 145]
const accent = `oklch(82% 0.095 ${draw(hues, key + '.color')})`

function time(seconds) {
    return Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0')
}

function pick(items, group) {
    return items[draw(items.map((_, index) => index), key + '.' + group)]
}

onMounted(async () => {
    try {
        const { data } = await api.get('/student/dashboard', options)
        const courses = data.courses ?? []
        const cards = homeCards(data)
        const choices = Object.fromEntries(Object.entries(cards).map(([kind, detail]) =>
            [kind, () => kind === 'grades' ? pick(detail, 'topics') : detail]))
        if (courses.length) choices.test = async () => {
            const course = pick(courses, 'courses')
            const { data: status } = await api.get('/test-papers/topic-status', {
                ...options, params: { grade_id: course.grade_id, subject_id: course.subject_id },
            })
            return status.enabled ? { ...course, counted: status.counted } : null
        }

        // Only request course readiness when the next-test design is drawn.
        while (Object.keys(choices).length && !controller.signal.aborted) {
            const kind = draw(Object.keys(choices), key)
            try {
                const detail = await choices[kind]()
                if (detail) {
                    card.value = { ...detail, kind }
                    return
                }
            } catch { /* Try the other available designs. */ }
            delete choices[kind]
        }
        card.value = { kind: 'overview', courses: courses.length, tests: data.stats?.tests_attempted ?? 0 }
    } catch {
        // Keep the Dashboard link usable even if the summary is unavailable.
    }
})
onBeforeUnmount(() => controller.abort())
</script>

<style scoped>
.dashboard-action {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    flex: 1;
    gap: .75rem;
    min-height: 10.5rem;
    padding: .95rem 1.05rem;
    background: linear-gradient(115deg, color-mix(in srgb, var(--accent) 13%, #111b30), #151f35);
    border: 1px solid color-mix(in srgb, var(--accent) 36%, #151f35);
    border-radius: 18px;
    color: #f1f5ff;
    text-decoration: none;
    font-size: .82rem;
    line-height: 1.35;
}
.dashboard-action:hover { border-color: var(--accent); }
.dashboard-action:focus-visible { outline: 2px solid var(--accent); outline-offset: 3px; }
.card-heading, .row { display: flex; align-items: center; gap: .6rem; }
.card-heading { font-size: 1.05rem; font-weight: 700; }
.card-heading svg { width: 1.25rem; height: 1.25rem; color: var(--accent); }
.symbol { display: grid; place-items: center; width: 2.1rem; height: 2.1rem; border-radius: 10px; background: #ffffff12; }
.arrow { margin-left: auto; }
.row { justify-content: space-between; color: #becde3; }
.details { display: grid; grid-template-columns: minmax(0, 1fr); min-width: 0; gap: .4rem; }
.details strong, .details span, .row span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.details strong { color: #eef2ff; font-size: .91rem; }
.row small, .row b { white-space: nowrap; color: var(--accent); font-size: .82rem; }
.track, .track div { height: 7px; background: #ffffff1c; border-radius: 8px; }
.track div { background: var(--accent); }
.plot { position: relative; margin: 3px 26px 21px 4px; height: 41px; color: var(--accent); }
.plot svg { display: block; width: 100%; height: 100%; }
.plot .grade-point {
    position: absolute;
    transform: translate(-50%, -50%);
    width: 9px;
    height: 9px;
    border-radius: 50%;
    background: var(--accent);
    border: 1.5px solid #152138;
    overflow: visible;
}
.grade-point b {
    position: absolute;
    top: 7px;
    left: 7px;
    font-size: .75rem;
    line-height: 1.2;
    color: #f4f7ff;
    background: #19263d;
    border-radius: 4px;
    padding: 0 2px;
}
.row.subject-grade { display: grid; grid-template-columns: minmax(0, 1fr) 40% 1.4rem; }
.subject-grade b { text-align: right; }
.podium { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: .3rem; align-items: end; }
.podium > div { display: grid; text-align: center; gap: .2rem; font-size: .75rem; }
.podium b { display: grid; place-items: center; background: color-mix(in srgb, var(--accent) 14%, transparent);
    height: 1.6rem; border-radius: 7px 7px 3px 3px; color: var(--accent); font-size: .85rem; }
.podium > div:first-child { grid-column: 2; grid-row: 1; }
.podium > div:first-child b { height: 2.8rem; background: var(--accent); color: #111b30; }
.podium > div:nth-child(2) b { height: 2.2rem; }
.counter, .row:has(.pdf) { justify-content: flex-start; gap: 1rem; }
.counter b { font-size: 2.35rem; line-height: 1; letter-spacing: -.04em; }
.pdf { padding: 1.1rem .55rem; border: 1px solid currentColor; border-radius: 8px; background: #ffffff08; }
.caption { color: var(--accent); font-weight: 650; }
.badges { display: flex; align-items: center; gap: .25rem; color: var(--accent); }
.badges svg { width: 1.25rem; height: 1.25rem; }
.badges b { padding: .4rem; min-width: 2rem; text-align: center; font-size: 1rem; background: #ffffff10; border-radius: 9px; }
.badges b:last-child { background: var(--accent); color: #111b30; }
.ring { display: grid; place-items: center; flex: none; width: 4rem; height: 4rem; border-radius: 50%;
    background: conic-gradient(var(--accent) var(--progress), #ffffff18 0); }
.ring b { display: grid; place-items: center; background: #192238; border-radius: 50%; width: 3.3rem; height: 3.3rem; font-size: 1rem; }
@media (max-width: 720px) {
    .dashboard-action { min-height: 10rem; padding: .8rem; gap: .5rem; }
    .row, .row small { font-size: .76rem; }
}
</style>
