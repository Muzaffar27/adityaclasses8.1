<template>
    <p v-if="requestError" role="alert" class="queue-feedback has-text-danger-light">
        {{ requestError }} <button type="button" class="button is-small" :disabled="loading" @click="refreshQueues">Refresh</button>
    </p>
    <p v-if="moveMessage" role="status" class="queue-feedback has-text-success-light">{{ moveMessage }}</p>
    <Loader v-if="loading" />

    <div class="request-columns" :aria-busy="loading">
        <section v-for="column in columns" :key="column.source" class="request-column" :class="column.source"
            :aria-labelledby="`requests-${column.source}`">
            <header class="queue-heading">
                <div class="queue-heading-top">
                    <h2 :id="`requests-${column.source}`" class="title is-6 has-text-white mb-2">{{ column.title }}</h2>
                    <button v-if="column.source === 'store'" type="button" class="button is-small history-button"
                        @click="openHistory"><ClockIcon aria-hidden="true" /> History</button>
                </div>
                <p>{{ column.description }}</p>
            </header>

            <p v-if="!loading && !loadFailed && !groups[column.source].length" class="queue-empty">No pending requests.</p>

            <article v-for="student in groups[column.source]" :key="student.key" class="card student-card p-3 mb-3"
                :aria-labelledby="`student-requests-${student.key}`">
                <header class="student-header">
                    <h3>
                        <button :id="`student-requests-${student.key}`" type="button" class="student-toggle"
                            :aria-expanded="expandedStudents.has(student.key)" :aria-controls="`request-rows-${student.key}`"
                            @click="toggleStudent(student.key)">
                            <ChevronDownIcon class="student-chevron" aria-hidden="true" />
                            <span class="student-name">{{ student.name }}</span>
                            <span class="tag is-warning is-light is-rounded">{{ student.rows.length }}</span>
                        </button>
                    </h3>
                    <div v-if="student.subjectIds.length > 1" class="subject-bulk-actions">
                        <button type="button" class="button is-success is-small" :disabled="studentBusy(student) || student.rows.some(needsGrade)"
                            aria-label="Accept all subjects" @click="decideSubjects(student, 'accepted')">Accept subjects</button>
                        <button type="button" class="button is-danger is-small" :disabled="studentBusy(student)"
                            aria-label="Refuse all subjects" @click="decideSubjects(student, 'refused')">Refuse subjects</button>
                    </div>
                </header>

                <div v-show="expandedStudents.has(student.key)" :id="`request-rows-${student.key}`">
                    <ul class="request-rows">
                        <li v-for="row in student.rows" :key="row.key" class="request-row">
                            <div class="request-details">
                                <h4>{{ row.title }} <span v-if="row.kind === 'package'" class="package-label">Package</span></h4>
                                <p v-if="row.kind === 'package'" class="included-subjects">{{ row.subjects.map(subject => subject.name).join(', ') }}</p>
                                <dl class="request-meta">
                                    <div><dt class="is-sr-only">Grade</dt><dd>{{ row.grade_name || 'Grade not assigned' }}</dd></div>
                                    <div v-if="column.source === 'store'">
                                        <dt class="is-sr-only">Access length</dt>
                                        <dd><label class="duration-control">Access length
                                            <select :value="Number(row.duration_months ?? 3)" :disabled="rowBusy(row, student)"
                                                :aria-label="`Access length for ${row.title}`" @change="changeDuration(row, $event)">
                                                <option v-if="Number(row.duration_months) === 0" :value="0" disabled>{{ durationLabel(row) }}</option>
                                                <option v-for="months in 12" :key="months" :value="months">{{ months }} {{ months === 1 ? 'month' : 'months' }}</option>
                                            </select>
                                        </label></dd>
                                    </div>
                                    <div v-else><dt class="is-sr-only">Access length</dt><dd>{{ durationLabel(row) }}</dd></div>
                                    <div v-if="column.source === 'store'" class="request-price">
                                        <dt class="is-sr-only">Store price</dt><dd>{{ priceLabel(row) }}</dd>
                                    </div>
                                </dl>
                                <label v-if="needsGrade(row)" class="is-size-7">
                                    Choose grade before accepting
                                    <select v-model="selectedGrades[row.id]" class="select is-small" :aria-label="`Grade for ${row.title}`">
                                        <option :value="undefined" disabled>Select grade</option>
                                        <option v-for="grade in grades" :key="grade.id" :value="grade.id">{{ grade.name }}</option>
                                    </select>
                                </label>
                            </div>

                            <div class="row-actions">
                                <button type="button" class="button is-success is-small is-rounded" :disabled="rowBusy(row, student) || (needsGrade(row) && !selectedGrades[row.id])"
                                    :aria-label="`Accept ${row.title}`" @click="decideRow(row, 'accepted')">Accept</button>
                                <button type="button" class="button is-danger is-small is-rounded" :disabled="rowBusy(row, student)"
                                    :aria-label="`Refuse ${row.title}`" @click="decideRow(row, 'refused')">Refuse</button>
                                <button type="button" class="button is-small is-rounded move-action" :class="`to-${otherSource(row.source)}`"
                                    :disabled="rowBusy(row, student) || needsGrade(row)" :aria-label="`${moveLabel(row.source)}: ${row.title}`"
                                    :title="moveLabel(row.source)" @click="moveRequest(row)">
                                    <span>Move</span>
                                    <component :is="row.source === 'classroom' ? ArrowRightIcon : ArrowLeftIcon" class="move-arrow-wide" aria-hidden="true" />
                                    <component :is="row.source === 'classroom' ? ArrowDownIcon : ArrowUpIcon" class="move-arrow-stacked" aria-hidden="true" />
                                </button>
                            </div>
                        </li>
                    </ul>

                </div>
            </article>
        </section>
    </div>

    <dialog ref="historyDialog" class="store-history-dialog" aria-labelledby="store-history-title" @close="historySequence++">
        <div class="history-shell">
            <header class="history-header">
                <div>
                    <h2 id="store-history-title">Online store history</h2>
                    <p>Requests submitted through the online store.</p>
                </div>
                <button type="button" class="button is-small history-close" aria-label="Close history" @click="historyDialog.close()">
                    <XMarkIcon aria-hidden="true" />
                </button>
            </header>
            <form class="history-filters" @submit.prevent="loadHistory(1)">
                <label>Year
                    <select v-model="historyYear" @change="loadHistory(1)">
                        <option v-for="year in historyMeta.years" :key="year" :value="year">{{ year }}</option>
                    </select>
                </label>
                <label class="history-search">Search
                    <input v-model="historySearch" type="search" placeholder="Student, subject or package" maxlength="100" />
                </label>
                <button class="button is-small history-button" type="submit">Search</button>
            </form>
            <div class="history-results" :aria-busy="historyLoading">
                <div v-if="historyLoading" class="history-state" role="status"><Loader /> Loading history…</div>
                <div v-else-if="historyError" class="history-state" role="alert">
                    {{ historyError }} <button type="button" class="button is-small history-button" @click="loadHistory(historyMeta.page)">Try again</button>
                </div>
                <p v-else-if="!historyRows.length" class="history-state">No online store requests found for this year.</p>
                <ul v-else class="history-list">
                    <li v-for="row in historyRows" :key="`${row.kind}-${row.id}`" class="history-row">
                        <div class="history-person">
                            <strong>{{ row.student_name }}</strong>
                            <small>{{ historyDate(row.created_at) }}</small>
                        </div>
                        <div class="history-course">
                            <strong>{{ row.title }} <span v-if="row.kind === 'package'" class="package-label">Package</span></strong>
                            <small>{{ row.grade_name }} · {{ durationLabel(row) }} · {{ priceLabel(row) }}</small>
                        </div>
                        <div class="history-outcome">
                            <span class="history-status" :class="row.status">{{ historyStatus[row.status] || row.status }}</span>
                            <small v-if="row.source === 'classroom'">Moved to classroom</small>
                        </div>
                    </li>
                </ul>
            </div>
            <footer class="history-footer">
                <span aria-live="polite">{{ historyMeta.total }} {{ historyMeta.total === 1 ? 'request' : 'requests' }} · Page {{ historyMeta.page }} of {{ historyMeta.last_page }}</span>
                <div class="history-pagination">
                    <button type="button" class="button is-small history-button" :disabled="historyLoading || historyMeta.page <= 1"
                        @click="loadHistory(historyMeta.page - 1)">Previous</button>
                    <button type="button" class="button is-small history-button" :disabled="historyLoading || historyMeta.page >= historyMeta.last_page"
                        @click="loadHistory(historyMeta.page + 1)">Next</button>
                </div>
            </footer>
        </div>
    </dialog>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { ArrowDownIcon, ArrowLeftIcon, ArrowRightIcon, ArrowUpIcon, ChevronDownIcon, ClockIcon, XMarkIcon } from '@heroicons/vue/24/outline'
import api from '../api'
import Loader from './common/Loader.vue'

const columns = [
    { source: 'classroom', title: 'Classroom access', description: 'Topics open as the tutor releases them.' },
    { source: 'store', title: 'Online store', description: 'Approval opens every topic in the requested courses.' },
]

const requests = ref([])
const packageRequests = ref([])
const grades = ref([])
const selectedGrades = ref({})
const needsGrade = row => row.kind === 'subject' && !row.grade_name
const busyRows = ref(new Set())
const busyGroups = ref(new Set())
const expandedStudents = ref(new Set())
const loading = ref(true)
const loadFailed = ref(false)
const requestError = ref('')
const moveMessage = ref('')
const priceFormat = new Intl.NumberFormat('en-MU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const historyDialog = ref(null)
const historyRows = ref([])
const historyYear = ref(new Date().getFullYear())
const historySearch = ref('')
const historyMeta = ref({ years: [historyYear.value], page: 1, last_page: 1, total: 0 })
const historyLoading = ref(false)
const historyError = ref('')
const historyStatus = { pending: 'Pending', accepted: 'Accepted', refused: 'Refused', removed: 'Removed' }
const historyDateFormat = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Indian/Mauritius' })
let historySequence = 0

const studentKey = (source, id) => `${source}-${id}`
const otherSource = source => source === 'classroom' ? 'store' : 'classroom'
const sourceLabel = source => columns.find(column => column.source === source).title
const moveLabel = source => `Move to ${sourceLabel(otherSource(source))}`

const groups = computed(() => {
    const queues = { classroom: new Map(), store: new Map() }
    const rows = [
        ...requests.value.map(row => ({ ...row, kind: 'subject', studentId: row.student_id, studentName: row.student_name, title: row.subject_name })),
        ...packageRequests.value.map(row => ({ ...row, kind: 'package', studentId: row.user_id ?? row.user.id, studentName: row.user.name, title: row.package_name })),
    ]

    for (const row of rows) {
        const source = row.source === 'classroom' ? 'classroom' : 'store'
        const queue = queues[source]
        if (!queue.has(row.studentId)) {
            queue.set(row.studentId, { key: studentKey(source, row.studentId), source, name: row.studentName, rows: [], subjectIds: [] })
        }
        const student = queue.get(row.studentId)
        student.rows.push({ ...row, source, key: `${row.kind}-${row.id}` })
        if (row.kind === 'subject') student.subjectIds.push(row.id)
    }

    return { classroom: [...queues.classroom.values()], store: [...queues.store.values()] }
})

onMounted(refreshQueues)

function openHistory() {
    historyDialog.value.showModal()
    loadHistory(1)
}

async function loadHistory(page) {
    const sequence = ++historySequence
    historyLoading.value = true
    historyError.value = ''
    try {
        const { data } = await api.get('/lesson-access/store-history', {
            params: { year: historyYear.value, search: historySearch.value.trim(), page },
        })
        if (sequence !== historySequence) return
        historyRows.value = data.data
        historyMeta.value = data.meta
        historyYear.value = data.meta.year
    } catch (error) {
        if (sequence === historySequence) historyError.value = error.response?.data?.message || 'Could not load history.'
    } finally {
        if (sequence === historySequence) historyLoading.value = false
    }
}

function historyDate(value) {
    return historyDateFormat.format(new Date(value.includes(' ') ? value.replace(' ', 'T') + '+04:00' : value))
}

async function refreshQueues() {
    loading.value = true
    loadFailed.value = false
    requestError.value = ''
    moveMessage.value = ''
    try {
        const [subjects, packages] = await Promise.allSettled([
            api.get('/lesson-access/list_request'), api.get('/package-access/requests'),
        ])
        if (subjects.status === 'fulfilled') requests.value = subjects.value.data
        if (packages.status === 'fulfilled') packageRequests.value = packages.value.data
        if (requests.value.some(row => !row.grade_name)) {
            try {
                const { data } = await api.get('/grades')
                grades.value = data
            } catch {
                requestError.value = 'Could not load grades. Refresh to retry or refuse a request.'
            }
        }
        loadFailed.value = subjects.status === 'rejected' || packages.status === 'rejected'
        if (loadFailed.value) requestError.value = 'Could not load all access requests.'
    } finally {
        loading.value = false
    }
}

function toggleStudent(key) {
    if (expandedStudents.value.has(key)) expandedStudents.value.delete(key)
    else expandedStudents.value.add(key)
}

async function withAction(busy, key, callback) {
    busy.add(key)
    requestError.value = ''
    moveMessage.value = ''
    try {
        await callback()
    } catch (error) {
        requestError.value = error.response?.data?.message || 'Could not update the access request. Try again.'
    } finally {
        busy.delete(key)
    }
}

function decideRow(row, status) {
    withAction(busyRows.value, row.key, async () => {
        if (row.kind === 'package') {
            await api.put(`/package-access/requests/${row.id}`, { status, source: row.source })
            packageRequests.value = packageRequests.value.filter(request => request.id !== row.id)
        } else {
            const action = status === 'accepted' ? 'accept' : 'refuse'
            const grade = status === 'accepted' && needsGrade(row) ? { grade_id: selectedGrades.value[row.id] } : {}
            await api.post(`/lesson-access/${action}`, { id: row.id, source: row.source, ...grade })
            requests.value = requests.value.filter(request => request.id !== row.id)
        }
    })
}

function decideSubjects(student, status) {
    withAction(busyGroups.value, student.key, async () => {
        const action = status === 'accepted' ? 'accept-multiple' : 'refuse-multiple'
        await api.post(`/lesson-access/${action}`, { ids: student.subjectIds, source: student.source })
        requests.value = requests.value.filter(request => !student.subjectIds.includes(request.id))
    })
}

function moveRequest(row) {
    const source = otherSource(row.source)
    const list = row.kind === 'package' ? packageRequests : requests
    const path = row.kind === 'package' ? '/package-access/requests' : '/lesson-access'

    withAction(busyRows.value, row.key, async () => {
        const { data } = await api.patch(`${path}/${row.id}/source`, { source })
        list.value = list.value.map(request => request.id === row.id ? { ...request, ...data } : request)
        expandedStudents.value.add(studentKey(source, row.studentId))
        moveMessage.value = `Moved to ${sourceLabel(source)}.`
    })
}

function changeDuration(row, event) {
    const duration = Number(event.target.value)
    event.target.value = Number(row.duration_months ?? 3)
    const list = row.kind === 'package' ? packageRequests : requests
    const path = row.kind === 'package' ? '/package-access/requests' : '/lesson-access'
    withAction(busyRows.value, row.key, async () => {
        const { data } = await api.patch(`${path}/${row.id}/source`, { source: row.source, duration_months: duration })
        list.value = list.value.map(request => request.id === row.id ? { ...request, ...data } : request)
        moveMessage.value = 'Access length updated.'
    })
}

function rowBusy(row, student) {
    return loading.value || busyRows.value.has(row.key) || (row.kind === 'subject' && busyGroups.value.has(student.key))
}

function studentBusy(student) {
    return student.rows.some(row => row.kind === 'subject' && rowBusy(row, student))
}

function durationLabel(row) {
    if (Number(row.duration_months) === 0 && row.expires_at) {
        const date = new Date(row.expires_at.includes(' ') ? row.expires_at.replace(' ', 'T') + '+04:00' : row.expires_at)
        return `Until ${date.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Indian/Mauritius' })}`
    }
    const months = Number(row.duration_months || 3)
    return `${months} ${months === 1 ? 'month' : 'months'}`
}

function priceLabel(request) {
    return request.submitted_source === 'classroom' ? 'No Store price recorded' : `Rs ${priceFormat.format(Number(request.requested_price || 0))}`
}
</script>

<style scoped>
.duration-control { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
.duration-control select { max-width: 100%; font: inherit; padding: .2rem; border-radius: 5px; }
.queue-feedback { margin-bottom: .75rem; }
.queue-feedback .button { margin-left: .35rem; }
.request-columns { display: grid; grid-template-columns: minmax(0, 1fr); gap: .9rem; align-items: start; }
.request-column { min-width: 0; border: 1px solid; border-radius: 16px; padding: clamp(.75rem, 2vw, 1.1rem); }
.classroom { background: rgba(20, 184, 166, .1); border-color: rgba(94, 234, 212, .25); }
.store { background: rgba(99, 102, 241, .12); border-color: rgba(165, 180, 252, .28); }
.queue-heading { margin-bottom: .85rem; }
.queue-heading-top { display: flex; justify-content: space-between; align-items: center; gap: .5rem; }
.history-button { border-color: #505f91; background: #303c61; color: #e1e6ff; gap: .35rem; }
.history-button:hover:not(:disabled) { border-color: #818cf8; background: #394672; color: #fff; }
.history-button svg, .history-close svg { width: 16px; height: 16px; }
.queue-heading p, .queue-empty { color: #cbd5e1; font-size: .84rem; }
.student-card { min-width: 0; }
.student-header { display: flex; align-items: center; flex-wrap: wrap; justify-content: space-between; gap: .5rem; }
.student-header h3 { flex: 1 1 auto; min-width: 0; }
.student-toggle { display: flex; align-items: center; gap: .5rem; width: 100%; min-height: 40px; padding: 4px; border: 0; background: transparent; color: #fff; text-align: left; cursor: pointer; }
.student-toggle:focus-visible { outline: 2px solid #c7d2fe; outline-offset: -2px; }
.student-chevron { flex: 0 0 16px; height: 16px; }
.student-toggle[aria-expanded="false"] .student-chevron { transform: rotate(-90deg); }
.student-name { min-width: 0; font-weight: 650; overflow-wrap: anywhere; }
.request-rows { margin-top: .65rem; }
.request-row { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: .4rem .8rem; padding: .45rem 0; }
.request-row + .request-row { border-top: 1px solid rgba(148, 163, 184, .2); }
.request-details { min-width: 0; }
.request-details h4 { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; color: #f1f5f9; font-size: .88rem; font-weight: 650; overflow-wrap: anywhere; }
.package-label { border: 1px solid rgba(203, 213, 225, .28); border-radius: 5px; color: #dbe4f5; padding: 0 5px; font-size: .66rem; }
.included-subjects { color: #c1cbdf; font-size: .75rem; overflow-wrap: anywhere; margin-top: 3px; }
.request-meta { display: flex; flex-wrap: wrap; gap: 3px .4rem; margin-top: 4px; color: #cbd5e1; font-size: .76rem; line-height: 1.35; }
.request-meta > div { display: inline-flex; gap: .4rem; align-items: baseline; }
.request-meta > div + div::before { content: '·'; color: #a0acc2; }
.request-price dd { color: #f1f5f9; font-weight: 650; font-variant-numeric: tabular-nums; }
.row-actions, .subject-bulk-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.move-action { gap: .25rem; }
.to-classroom { background: #203f46; border-color: #3b666a; color: #99f6e4; }
.to-store { background: #303c61; border-color: #505f91; color: #c7d2fe; }
.move-action:hover:not(:disabled) { filter: brightness(1.2); color: white; }
.move-action svg { width: 14px; height: 14px; }
.move-arrow-wide { display: none; }

.store-history-dialog {
    width: min(780px, calc(100vw - 24px));
    max-width: calc(100vw - 24px);
    max-height: calc(100dvh - 24px);
    margin: auto;
    padding: 0;
    border: 1px solid #505f91;
    border-radius: 16px;
    background: #171e32;
    color: #e2e8f0;
    overflow: hidden;
}
.store-history-dialog::backdrop { background: rgba(2, 6, 23, .72); }
:global(html:has(.store-history-dialog[open])), :global(body:has(.store-history-dialog[open])) { overflow: hidden; }
.history-shell { display: flex; flex-direction: column; max-height: calc(100dvh - 26px); }
.history-header, .history-filters, .history-footer { padding: 14px 18px; flex-shrink: 0; }
.history-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; border-bottom: 1px solid #364363; }
.history-header h2 { color: #f1f5f9; font-size: 1.12rem; font-weight: 700; }
.history-header p, .history-footer { color: #b7c5df; font-size: .8rem; }
.history-close { border-color: #505f91; background: #252e48; color: #e1e6ff; }
.history-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; }
.history-filters label { display: grid; gap: 4px; color: #dbe4f5; font-size: .8rem; font-weight: 600; }
.history-search { flex: 1 1 180px; min-width: 0; }
.history-filters input, .history-filters select { width: 100%; min-width: 0; height: 36px; background: #11182a; border: 1px solid #505f91; border-radius: 7px; padding: 0 9px; color: #f1f5f9; font: inherit; }
.history-filters .button { height: 36px; }
.history-results { min-height: 90px; overflow-y: auto; overscroll-behavior: contain; padding: 0 18px; }
.history-state { padding: 24px 4px; text-align: center; color: #cbd5e1; font-size: .85rem; }
.history-list { border: 1px solid #364363; border-radius: 10px; overflow: hidden; }
.history-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.25fr) minmax(95px, auto); gap: 12px; align-items: center; padding: 11px 12px; background: #202940; }
.history-row + .history-row { border-top: 1px solid #364363; }
.history-person, .history-course, .history-outcome { min-width: 0; display: grid; gap: 4px; overflow-wrap: anywhere; }
.history-row strong { color: #f1f5f9; font-size: .85rem; font-weight: 650; }
.history-row small { color: #b7c5df; font-size: .75rem; }
.history-outcome { justify-items: end; text-align: right; }
.history-status { padding: 3px 8px; border-radius: 6px; font-size: .74rem; font-weight: 650; color: #cbd5e1; background: #35415a; }
.history-status.accepted { color: #a7f3d0; background: #194638; }
.history-status.pending { color: #fde68a; background: #4c4125; }
.history-status.refused { color: #fecaca; background: #512e40; }
.history-footer { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; }
.history-pagination { display: flex; gap: 6px; }

@media (max-width: 600px) {
    .row-actions .button, .subject-bulk-actions .button { min-height: 40px; }
    .history-header, .history-filters, .history-footer { padding: 12px; }
    .history-results { padding: 0 12px; }
    .history-row { grid-template-columns: minmax(0, 1fr) auto; gap: 7px 10px; padding: 10px; }
    .history-course { grid-row: 2; grid-column: 1 / -1; }
    .history-outcome { grid-row: 1; grid-column: 2; }
    .history-button, .history-close { min-height: 36px; }
}

@media (min-width: 901px) {
    .request-columns { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .move-arrow-wide { display: block; }
    .move-arrow-stacked { display: none; }
}

</style>
