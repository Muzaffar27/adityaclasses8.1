<template>
    <section class="performance" aria-labelledby="performance-title">
        <header class="performance-header">
            <h2 id="performance-title">{{ topicOnly ? 'Topic performance' : 'Subject performance' }}</h2>
            <p v-if="subjects.length && !topicOnly">Subject grades use the latest marked result for each topic.</p>
        </header>

        <div v-if="subjects.length" class="subjects">
            <article v-for="(subject, index) in subjects" :key="subject.name" class="subject">
                <h3>
                    <button type="button" class="subject-toggle" :aria-expanded="activeSubject === subject.name"
                        :aria-controls="`subject-topics-${index}`" @click="toggleSubject(subject.name)">
                        <span class="subject-icon"><ChartBarIcon aria-hidden="true" /></span>
                        <span class="subject-name">{{ subject.name }}
                            <small>{{ subject.topics.length }} marked {{ subject.topics.length === 1 ? 'topic' : 'topics' }}</small>
                        </span>
                        <span class="subject-grade">{{ topicOnly ? 'Topic grade' : 'Subject grade' }}
                            <strong class="grade-badge" :style="gradeStyle(subject.grade)">{{ subject.grade }}</strong>
                        </span>
                        <ChevronDownIcon class="chevron" aria-hidden="true" />
                    </button>
                </h3>

                <div v-show="activeSubject === subject.name" :id="`subject-topics-${index}`" class="subject-topics">
                    <template v-if="activeSubject === subject.name">
                        <div class="chart-heading">
                            <div class="chart-heading-row">
                                <h4>Latest topic grades</h4>
                                <nav v-if="subject.topics.length > topicsPerPage" class="topic-pages" aria-label="Topic pages">
                                    <button type="button" aria-label="Previous" :disabled="topicPage === 1" @click="changePage(-1)">
                                        <ChevronLeftIcon aria-hidden="true" /><span>Previous</span>
                                    </button>
                                    <button type="button" aria-label="Next" :disabled="topicOffset + visibleTopics.length >= subject.topics.length" @click="changePage(1)">
                                        <span>Next</span><ChevronRightIcon aria-hidden="true" />
                                    </button>
                                </nav>
                            </div>
                            <p v-if="subject.topics.length > topicsPerPage" aria-live="polite">Topics {{ topicOffset + 1 }}–{{ topicOffset + visibleTopics.length }} of {{ subject.topics.length }}</p>
                            <p v-else>Choose a topic to see its test history.</p>
                        </div>
                        <div class="topic-chart">
                            <PerformanceChart v-if="desktop" class="topic-columns" :option="topicChart"
                                @point-click="index => selectTopic(visibleTopics[index])" />
                            <div class="topic-labels" :style="{ '--topic-count': visibleTopics.length }">
                                <button v-for="topic in visibleTopics" :key="topic.id" type="button" class="topic-bar"
                                    :style="gradeStyle(topic.latest.grade)" :aria-expanded="activeTopic === topic.id"
                                    :aria-label="`${topic.name}${subject.showCourseGrade ? ', ' + topic.courseGrade : ''}, latest grade ${topic.latest.grade}`"
                                    :title="topic.name" @click="selectTopic(topic)">
                                    <span class="topic-label">{{ topic.name }}<small v-if="subject.showCourseGrade">{{ topic.courseGrade }}</small></span>
                                    <span v-if="!desktop" class="grade-track" aria-hidden="true">
                                        <span :style="{ width: `${100 * topic.latest.level / gradeBands.length}%` }"></span>
                                    </span>
                                    <span class="grade-badge">{{ topic.latest.grade }}</span>
                                </button>
                            </div>
                        </div>

                        <section v-if="selectedTopic" class="timeline" aria-label="Topic grade history">
                            <header class="timeline-header">
                                <div><h4>{{ selectedTopic.name }}</h4><p>Grade history · {{ selectedTopic.history.length }} {{ selectedTopic.history.length === 1 ? 'test' : 'tests' }}</p></div>
                                <span class="trend" :data-trend="selectedTopic.trend">{{ selectedTopic.trend }}</span>
                            </header>
                            <PerformanceChart class="timeline-chart" :option="historyChart" />
                            <ol class="is-sr-only">
                                <li v-for="(result, attempt) in selectedTopic.history" :key="attempt">
                                    <time :datetime="result.submittedAt">{{ result.date }} {{ result.year }}</time> · Grade {{ result.grade }}
                                </li>
                            </ol>
                        </section>

                    </template>
                </div>
            </article>
        </div>
        <slot v-else name="empty">
            <p>Your subject grades will appear here after a paper is marked.</p>
        </slot>
    </section>
</template>

<script setup>
import { computed, defineAsyncComponent, onMounted, onUnmounted, ref, watch } from 'vue'
import { ChartBarIcon, ChevronDownIcon, ChevronLeftIcon, ChevronRightIcon } from '@heroicons/vue/24/outline'
import gradeBands from '../../../config/topic-grade-bands.json'

const props = defineProps({ courses: { type: Array, required: true }, topicOnly: Boolean })
const PerformanceChart = defineAsyncComponent(() => import('./DashboardPerformanceChart.vue'))
const desktop = ref(false)
const desktopQuery = window.matchMedia('(min-width: 768px)')
const syncViewport = () => { desktop.value = desktopQuery.matches }
onMounted(() => {
    syncViewport()
    desktopQuery.addEventListener('change', syncViewport)
})
onUnmounted(() => desktopQuery.removeEventListener('change', syncViewport))

const gradeColors = { 'A+': '#82e6a0', A: '#68dcd8', B: '#8bb8ff', C: '#c8aeff', D: '#f1d26e', E: '#ffac7b', U: '#ff8eaa' }
const gradeStyle = grade => ({ '--grade-color': gradeColors[grade] })
const activeSubject = ref(null)
const activeTopic = ref(null)
const topicPage = ref(1)
const pageSelections = new Map()
const topicsPerPage = 6
const topicOrder = new Intl.Collator('en', { numeric: true })
const dateFormat = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', timeZone: 'Indian/Mauritius' })
const yearFormat = new Intl.DateTimeFormat('en-GB', { year: 'numeric', timeZone: 'Indian/Mauritius' })

function gradeIndex(percent) {
    return gradeBands.findIndex(band => Math.round(percent) >= band.minimum)
}

function gradeTrend(latest, previous) {
    if (!previous) return 'First result'
    if (latest.level > previous.level) return 'Improved'
    if (latest.level < previous.level) return 'Grade dropped'
    return 'Same grade'
}

const subjects = computed(() => {
    const topicsBySubject = new Map()
    for (const course of props.courses) {
        for (const topic of course.topics) {
            if (!topic.recent?.length) continue
            const history = topic.recent.map(result => {
                const percent = 100 * result.correct / result.total
                const index = gradeIndex(percent)
                const date = new Date(result.submitted_at)
                return {
                    percent, grade: gradeBands[index].grade, level: gradeBands.length - index,
                    submittedAt: result.submitted_at, date: dateFormat.format(date), year: yearFormat.format(date),
                }
            })
            const latest = history.at(-1)
            const topics = topicsBySubject.get(course.subject) || []
            topics.push({
                id: `${course.id}:${topic.topic}`, name: topic.topic.replace(/^\d+\.\s*/, ''), courseGrade: course.grade,
                history, latest, trend: gradeTrend(latest, history.at(-2)),
            })
            topicsBySubject.set(course.subject, topics)
        }
    }

    return [...topicsBySubject].map(([name, topics]) => {
        const average = topics.reduce((sum, topic) => sum + topic.latest.percent, 0) / topics.length
        topics.sort((a, b) => Math.round(a.latest.percent) - Math.round(b.latest.percent)
            || topicOrder.compare(a.courseGrade, b.courseGrade) || topicOrder.compare(a.name, b.name))
        return {
            name, grade: gradeBands[gradeIndex(average)].grade, topics,
            showCourseGrade: new Set(topics.map(topic => topic.courseGrade)).size > 1,
        }
    }).sort((a, b) => a.name.localeCompare(b.name))
})

const topicOffset = computed(() => (topicPage.value - 1) * topicsPerPage)
const visibleTopics = computed(() => {
    const subject = subjects.value.find(item => item.name === activeSubject.value)
    return subject?.topics.slice(topicOffset.value, topicOffset.value + topicsPerPage) ?? []
})
const selectedTopic = computed(() => visibleTopics.value.find(topic => topic.id === activeTopic.value))

watch(subjects, (items, previous) => {
    if (!previous?.length || (activeSubject.value && !items.some(item => item.name === activeSubject.value))) {
        openSubject(items[0])
    }
}, { immediate: true })

const gridColor = 'rgba(152, 170, 211, .16)'
const labelColor = '#acb8d1'
const gradeAxis = {
    type: 'value', min: 0, max: gradeBands.length, interval: 1,
    axisLabel: {
        color: labelColor, align: 'left', margin: 26,
        formatter: level => gradeBands[gradeBands.length - level]?.grade ?? '',
    },
    splitLine: { lineStyle: { color: gridColor } },
}

const topicChart = computed(() => ({
    animation: false,
    grid: { left: 36, right: 12, top: 12, bottom: 1, outerBoundsMode: 'none' },
    xAxis: { type: 'category', show: false, data: visibleTopics.value.map(topic => topic.id) },
    yAxis: gradeAxis,
    series: [{
        type: 'bar', barMaxWidth: 46, showBackground: true,
        backgroundStyle: { color: 'rgba(152, 170, 211, .07)', borderRadius: [5, 5, 0, 0] },
        itemStyle: { borderRadius: [5, 5, 0, 0] },
        data: visibleTopics.value.map(topic => ({
            value: topic.latest.level,
            itemStyle: { color: gradeColors[topic.latest.grade], opacity: !activeTopic.value || topic.id === activeTopic.value ? 1 : .42 },
        })),
    }],
}))

const historyChart = computed(() => {
    const history = selectedTopic.value?.history ?? []
    const spansYears = history[0]?.year !== history.at(-1)?.year
    return {
        animation: false,
        grid: { left: 36, right: 18, top: 22, bottom: spansYears ? 40 : 27, outerBoundsMode: 'none' },
        xAxis: {
            type: 'category', data: history.map((_, index) => String(index)), boundaryGap: true,
            axisTick: { show: false }, axisLine: { lineStyle: { color: gridColor } },
            axisLabel: { color: labelColor, interval: 0, fontSize: 11, formatter: (_, index) => {
                const result = history[index]
                return spansYears ? `${result.date}\n${result.year}` : result.date
            } },
        },
        yAxis: { ...gradeAxis, min: 1 },
        tooltip: {
            trigger: 'item', renderMode: 'richText', confine: true,
            formatter: ({ dataIndex }) => {
                const result = history[dataIndex]
                return `${result.date} ${result.year} · Grade ${result.grade}`
            },
        },
        series: [{
            type: 'line', symbol: 'circle', symbolSize: 9,
            lineStyle: { color: '#ab9af8', width: 2.5 },
            areaStyle: {
                color: {
                    type: 'linear', x: 0, y: 0, x2: 0, y2: 1,
                    colorStops: [
                        { offset: 0, color: 'rgba(171, 154, 248, .48)' },
                        { offset: 1, color: 'rgba(171, 154, 248, .04)' },
                    ],
                },
            },
            label: { show: true, color: '#edf0ff', fontWeight: 700, formatter: ({ dataIndex }) => history[dataIndex].grade },
            data: history.map(result => ({
                value: result.level, itemStyle: { color: gradeColors[result.grade], borderColor: '#151e30', borderWidth: 2 },
            })),
        }],
    }
})

function selectTopic(topic) {
    if (topic) activeTopic.value = activeTopic.value === topic.id ? null : topic.id
}

function toggleSubject(name) {
    openSubject(activeSubject.value === name ? null : subjects.value.find(subject => subject.name === name))
}

function openSubject(subject) {
    pageSelections.clear()
    activeSubject.value = subject?.name ?? null
    activeTopic.value = subject?.topics[0]?.id ?? null
    topicPage.value = 1
}

function changePage(step) {
    if (activeTopic.value) pageSelections.set(topicPage.value, activeTopic.value)
    topicPage.value += step
    const previous = pageSelections.get(topicPage.value)
    activeTopic.value = visibleTopics.value.find(topic => topic.id === previous)?.id ?? visibleTopics.value[0]?.id ?? null
}
</script>

<style scoped>
.performance {
    min-width: 0;
    padding: clamp(.8rem, 2vw, 1.2rem);
    border: 1px solid var(--app-border);
    border-radius: 18px;
    background: var(--app-panel);
    color: var(--app-text);
}
.performance h2, .performance h3, .performance h4 { margin: 0; }
.performance h2 { font-size: 1.16rem; font-weight: 750; }
.performance h4 { font-size: .88rem; font-weight: 720; overflow-wrap: anywhere; }
.performance p { margin: .16rem 0 0; color: var(--app-muted); font-size: .82rem; }
.subjects { display: grid; gap: .5rem; margin-top: .75rem; }
.subject { min-width: 0; border: 1px solid var(--app-border); border-radius: 12px; background: var(--app-glass); }
.subject-toggle, .topic-bar, .topic-pages button {
    color: inherit;
    font: inherit;
    cursor: pointer;
}
.subject-toggle {
    display: grid;
    grid-template-columns: 2rem minmax(0, 1fr) auto 1rem;
    align-items: center;
    gap: .55rem;
    width: 100%;
    padding: .55rem .65rem;
    border: 0;
    border-radius: 11px;
    background: transparent;
    text-align: start;
}
.subject-toggle:hover, .topic-bar:hover { background: var(--app-glass-hover); }
.subject-toggle:focus-visible, .topic-bar:focus-visible, .topic-pages button:focus-visible { outline: 2px solid #b3a6f1; outline-offset: 2px; }
.subject-icon { display: grid; place-items: center; height: 2rem; border-radius: 8px; background: #a393f329; color: #c9bcff; }
.subject-icon svg, .chevron { width: 1rem; height: 1rem; }
.chevron { color: var(--app-muted); }
.subject-toggle[aria-expanded="true"] .chevron { transform: rotate(180deg); }
.subject-name { font-size: .92rem; font-weight: 750; overflow-wrap: anywhere; }
.subject-name small, .topic-bar small { display: block; color: var(--app-muted); font-size: .7rem; font-weight: 500; }
.subject-grade { display: flex; align-items: center; gap: .45rem; color: var(--app-muted); font-size: .72rem; }
.subject-grade .grade-badge { min-width: 2.2rem; min-height: 1.75rem; font-size: 1rem; }
.grade-badge {
    display: inline-grid;
    place-items: center;
    min-width: 1.8rem;
    min-height: 1.3rem;
    padding: 0 .2rem;
    border-radius: .35rem;
    color: var(--grade-color);
    background: color-mix(in srgb, var(--grade-color) 16%, transparent);
    font-size: .74rem;
    font-weight: 800;
    line-height: 1;
}
.subject-topics { padding: .65rem; border-top: 1px solid var(--app-border); }
.chart-heading { margin: .12rem 0 .55rem; }
.topic-chart {
    min-width: 0;
    border: 1px solid var(--app-border);
    border-radius: 12px;
    background: var(--app-inset);
}
.topic-columns { height: 10rem; }
.topic-labels { display: grid; }
.topic-bar {
    display: grid;
    grid-template-columns: minmax(0, 1fr) clamp(2rem, 18%, 5rem) 1.85rem;
    align-items: center;
    gap: .5rem;
    min-width: 0;
    min-height: 44px;
    padding: .52rem .58rem;
    border: 0;
    background: transparent;
    text-align: start;
}
.topic-bar + .topic-bar { border-top: 1px solid var(--app-border); }
.topic-bar[aria-expanded="true"] { background: color-mix(in srgb, var(--grade-color) 10%, transparent); }
.topic-bar:focus-visible { outline-offset: -2px; }
.grade-track { height: .43rem; border-radius: 999px; background: var(--app-border); }
.grade-track span { display: block; height: 100%; border-radius: inherit; background: var(--grade-color); }
.topic-label {
    min-width: 0;
    overflow-wrap: anywhere;
    font-size: .77rem;
    font-weight: 650;
    line-height: 1.24;
}
.topic-pages, .timeline-header { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .35rem; }
.chart-heading-row { display: flex; align-items: center; justify-content: space-between; gap: .4rem; }
.topic-pages { flex: none; font-size: .78rem; }
.topic-pages svg { width: 1rem; height: 1rem; }
.topic-pages button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .2rem;
    min-width: 44px;
    min-height: 44px;
    padding: 0 .55rem;
    border: 1px solid var(--app-border);
    border-radius: 8px;
    background: var(--app-inset);
}
.topic-pages button:disabled { opacity: .5; cursor: default; }
@media (max-width: 520px) {
    .topic-pages button span { display: none; }
}
.timeline {
    margin-top: .65rem;
    padding: .65rem;
    border: 1px solid var(--app-border);
    border-radius: 12px;
    background: var(--app-inset);
}
.timeline-header div { min-width: 0; }
.timeline-header p, .trend { font-size: .73rem; }
.trend { padding: .2rem .55rem; border-radius: 999px; color: var(--app-muted); background: var(--app-glass); }
.trend[data-trend="Improved"] { color: #9deab6; background: #82e6a018; }
.trend[data-trend="Grade dropped"] { color: #ffadc0; background: #ff8eaa18; }
.topic-columns, .timeline-chart { overflow: hidden; }
.timeline-chart { width: 100%; height: 11rem; margin-top: .25rem; }
@media (min-width: 768px) {
    .topic-labels {
        grid-template-columns: repeat(var(--topic-count), minmax(0, 1fr));
        margin: 0 12px .35rem 36px;
    }
    .topic-bar {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        grid-template-rows: auto 1fr;
        align-items: start;
        justify-items: center;
        gap: .28rem;
        padding: .38rem .25rem;
        border-radius: 6px;
        text-align: center;
    }
    .topic-bar + .topic-bar { border-top: 0; }
    .topic-bar .grade-badge { grid-row: 1; }
    .topic-label {
        display: -webkit-box;
        overflow: hidden;
        -webkit-box-orient: vertical;
        -webkit-line-clamp: 2;
    }
    .timeline-chart { height: 12rem; }
}
</style>
