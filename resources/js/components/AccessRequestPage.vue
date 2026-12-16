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
                <h2 :id="`requests-${column.source}`" class="title is-6 has-text-white mb-2">{{ column.title }}</h2>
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
                        <button type="button" class="button is-success is-small" :disabled="studentBusy(student)"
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
                                    <div><dt class="is-sr-only">Grade</dt><dd>{{ row.grade_name }}</dd></div>
                                    <div><dt class="is-sr-only">Access length</dt><dd>{{ durationLabel(row.duration_months) }}</dd></div>
                                    <div v-if="column.source === 'store'" class="request-price">
                                        <dt class="is-sr-only">Store price</dt><dd>{{ priceLabel(row) }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="row-actions">
                                <button type="button" class="button is-success is-small is-rounded" :disabled="rowBusy(row, student)"
                                    :aria-label="`Accept ${row.title}`" @click="decideRow(row, 'accepted')">Accept</button>
                                <button type="button" class="button is-danger is-small is-rounded" :disabled="rowBusy(row, student)"
                                    :aria-label="`Refuse ${row.title}`" @click="decideRow(row, 'refused')">Refuse</button>
                                <button type="button" class="button is-small is-rounded move-action" :class="`to-${otherSource(row.source)}`"
                                    :disabled="rowBusy(row, student)" :aria-label="`${moveLabel(row.source)}: ${row.title}`"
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
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { ArrowDownIcon, ArrowLeftIcon, ArrowRightIcon, ArrowUpIcon, ChevronDownIcon } from '@heroicons/vue/24/outline'
import api from '../api'
import Loader from './common/Loader.vue'

const columns = [
    { source: 'classroom', title: 'Classroom access', description: 'Topics open as the tutor releases them.' },
    { source: 'store', title: 'Online store', description: 'Approval opens every topic in the requested courses.' },
]

const requests = ref([])
const packageRequests = ref([])
const busyRows = ref(new Set())
const busyGroups = ref(new Set())
const expandedStudents = ref(new Set())
const loading = ref(true)
const loadFailed = ref(false)
const requestError = ref('')
const moveMessage = ref('')
const priceFormat = new Intl.NumberFormat('en-MU', { minimumFractionDigits: 2, maximumFractionDigits: 2 })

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
            await api.post(`/lesson-access/${action}`, { id: row.id, source: row.source })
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

function rowBusy(row, student) {
    return loading.value || busyRows.value.has(row.key) || (row.kind === 'subject' && busyGroups.value.has(student.key))
}

function studentBusy(student) {
    return student.rows.some(row => row.kind === 'subject' && rowBusy(row, student))
}

function durationLabel(months) {
    return `${Number(months || 3)} months`
}

function priceLabel(request) {
    return request.submitted_source === 'classroom' ? 'No Store price recorded' : `Rs ${priceFormat.format(Number(request.requested_price || 0))}`
}
</script>

<style scoped>
.queue-feedback { margin-bottom: .75rem; }
.queue-feedback .button { margin-left: .35rem; }
.request-columns { display: grid; grid-template-columns: minmax(0, 1fr); gap: .9rem; align-items: start; }
.request-column { min-width: 0; border: 1px solid; border-radius: 16px; padding: clamp(.75rem, 2vw, 1.1rem); }
.classroom { background: rgba(20, 184, 166, .1); border-color: rgba(94, 234, 212, .25); }
.store { background: rgba(99, 102, 241, .12); border-color: rgba(165, 180, 252, .28); }
.queue-heading { margin-bottom: .85rem; }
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

@media (max-width: 600px) {
    .row-actions .button, .subject-bulk-actions .button { min-height: 40px; }
}

@media (min-width: 901px) {
    .request-columns { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .move-arrow-wide { display: block; }
    .move-arrow-stacked { display: none; }
}

</style>
