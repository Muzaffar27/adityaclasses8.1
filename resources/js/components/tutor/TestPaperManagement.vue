<template>
    <section class="management">
        <header class="heading">
            <span class="heading-icon"><ClipboardDocumentListIcon /></span>
            <div><h1>Test Papers</h1><p>Student papers and assessment results</p></div>
        </header>
        <div class="workspace">
            <aside class="directory" aria-label="Find an account">
                <div class="directory-heading"><h2>Learning accounts</h2><button v-if="ownAccount" class="self-button" type="button" @click="selectStudent(ownAccount)">My account</button></div>
                <div class="account-filters">
                    <label class="search"><MagnifyingGlassIcon /><input v-model.trim="search" type="search" placeholder="Search name or email" aria-label="Search accounts" /></label>
                    <select v-if="grades.length" v-model="grade" aria-label="Filter by grade"><option value="">All grades</option><option v-for="item in grades" :key="item">{{ item }}</option></select>
                    <select v-if="subjects.length" v-model="subject" aria-label="Filter by subject"><option value="">All subjects</option><option v-for="item in subjects" :key="item">{{ item }}</option></select>
                    <select v-if="topics.length" v-model="topic" aria-label="Filter by topic"><option value="">All topics</option><option v-for="item in topics" :key="item">{{ item }}</option></select>
                </div>
                <p v-if="loading" role="status" class="muted">Loading accounts…</p>
                <p v-else-if="directoryError" role="alert" class="muted">Could not load accounts. <button @click="loadStudents">Retry</button></p>
                <template v-else>
                    <p class="muted count">{{ filtered.length }} {{ filtered.length === 1 ? 'account' : 'accounts' }}</p>
                    <div class="student-list">
                        <button v-for="student in visible" :key="student.id" type="button" class="student-row" :class="{ selected: selected?.id === student.id }" :aria-pressed="selected?.id === student.id" @click="selectStudent(student)">
                            <span class="avatar">{{ initials(student.name) }}</span>
                            <span class="student-copy"><strong>{{ student.name }}</strong><small>{{ student.email }}</small><small>{{ accountLabel(student) }}</small></span>
                            <ChevronRightIcon />
                        </button>
                        <p v-if="!filtered.length" class="muted">No matching accounts.</p>
                    </div>
                    <nav v-if="pages > 1" class="pagination" aria-label="Account pages">
                        <button :disabled="page === 1" @click="page--">Previous</button><span>{{ page }} / {{ pages }}</span><button :disabled="page === pages" @click="page++">Next</button>
                    </nav>
                </template>
            </aside>
            <div class="details" aria-live="polite">
                <template v-if="selected">
                    <header class="student-heading">
                        <span class="avatar large">{{ initials(selected.name) }}</span>
                        <div class="student-copy"><h2>{{ selected.name }}</h2><p>{{ accountLabel(selected) }} · {{ selected.email }}</p></div>
                        <button type="button" class="statistics-button" :aria-expanded="statisticsOpen" aria-controls="account-statistics" @click="statisticsOpen = !statisticsOpen"><ChartBarIcon />{{ statisticsOpen ? 'Hide statistics' : 'View statistics' }}</button>
                        <router-link class="manage-button" :to="{ name: 'testPapers', query: { student: selected.id } }">Manage papers <ArrowRightIcon /></router-link>
                    </header>
                    <div v-if="statisticsOpen" id="account-statistics" class="details">
                        <p v-if="performanceLoading" class="placeholder" role="status">Loading performance…</p>
                        <p v-else-if="performanceError" class="placeholder" role="alert">Could not load performance. <button @click="loadPerformance">Retry</button></p>
                        <template v-else-if="performance">
                            <div class="metrics">
                                <article><span class="metric-icon blue"><ClipboardDocumentCheckIcon /></span><div><small>Submitted papers</small><strong>{{ performance.submitted }}</strong></div></article>
                                <article><span class="metric-icon green"><ChartBarIcon /></span><div><small>Average marked paper score</small><strong>{{ performance.average_score == null ? '—' : `${performance.average_score}%` }}</strong></div></article>
                                <article><span class="metric-icon purple"><AcademicCapIcon /></span><div><small>Marked topics</small><strong>{{ topicCount }}</strong></div></article>
                            </div>
                            <DashboardPerformance :key="`${selected.id}:${grade}:${subject}:${topic}`" :courses="performance.courses" :topic-only="Boolean(topic)">
                                <template #empty><p class="muted empty-results">Subject grades and topic history will appear when these papers are marked.</p></template>
                            </DashboardPerformance>
                        </template>
                    </div>
                </template>
                <div v-else class="placeholder"><ClipboardDocumentListIcon class="empty-icon" /><h2>Select an account</h2><p>Open papers, check automatic generation and review assessment results.</p></div>
            </div>
        </div>
    </section>
</template>

<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { AcademicCapIcon, ArrowRightIcon, ChartBarIcon, ChevronRightIcon, ClipboardDocumentCheckIcon, ClipboardDocumentListIcon, MagnifyingGlassIcon } from '@heroicons/vue/24/outline';
import DashboardPerformance from '../DashboardPerformance.vue';
import api from '../../api';
import { useAuthStore } from '../../stores/auth';

const route = useRoute(), router = useRouter(), auth = useAuthStore();
const students = ref([]), search = ref(''), grade = ref(''), subject = ref(''), topic = ref(''), page = ref(1);
const statisticsOpen = ref(false);
const loading = ref(false), directoryError = ref(false), performanceLoading = ref(false), performanceError = ref(false), performance = ref(null);
const ownAccount = computed(() => students.value.find(student => student.id === auth.user?.id));
const selected = computed(() => students.value.find(student => String(student.id) === route.query.student));
const sortedOptions = values => [...new Set(values.filter(Boolean))].sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));
const paperTopics = computed(() => students.value.flatMap(student => student.paper_topics || []));
const grades = computed(() => sortedOptions([...students.value.map(student => student.grade), ...paperTopics.value.map(row => row.grade)]));
const subjects = computed(() => sortedOptions(paperTopics.value.filter(row => !grade.value || row.grade === grade.value).map(row => row.subject)));
const topics = computed(() => sortedOptions(paperTopics.value.filter(row => (!grade.value || row.grade === grade.value) && (!subject.value || row.subject === subject.value)).map(row => row.topic)));
function matchesFilters(student) {
    if (!subject.value && !topic.value && (!grade.value || student.grade === grade.value)) return true;
    return (student.paper_topics || []).some(row => (!grade.value || row.grade === grade.value) && (!subject.value || row.subject === subject.value) && (!topic.value || row.topic === topic.value));
}
const filtered = computed(() => students.value.filter(student => matchesFilters(student) && `${student.name} ${student.email}`.toLowerCase().includes(search.value.toLowerCase())));
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / 8)));
const visible = computed(() => filtered.value.slice((page.value - 1) * 8, page.value * 8));
const topicCount = computed(() => performance.value?.courses.reduce((total, course) => total + course.topics.length, 0) ?? 0);
const initials = name => name.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join('').toUpperCase();
function accountLabel(account) {
    const label = { student: account.grade || 'Student', tutor: 'Tutor', admin: 'Admin' }[account.role] || account.grade || 'Account';
    return account.id === auth.user?.id ? label + ' ? You' : label;
}
let requestSerial = 0;

watch(grade, () => { if (!subjects.value.includes(subject.value)) subject.value = ''; });
watch([grade, subject], () => { if (!topics.value.includes(topic.value)) topic.value = ''; });
watch([search, grade, subject, topic], () => { page.value = 1; });
watch(pages, count => { page.value = Math.min(page.value, count); });
watch(() => selected.value?.id, id => { statisticsOpen.value = Boolean(id); });
watch([selected, statisticsOpen, grade, subject, topic], loadPerformance);
function selectStudent(student) {
    router.replace({ query: { tool: 'testPapers', student: String(student.id) } });
}
async function loadStudents() {
    loading.value = true;
    directoryError.value = false;
    try {
        const { data } = await api.get('/admin/test-paper-students');
        students.value = data;
        const index = students.value.findIndex(student => String(student.id) === route.query.student);
        if (index >= 0) page.value = Math.floor(index / 8) + 1;
    } catch { directoryError.value = true; }
    finally { loading.value = false; }
}
async function loadPerformance() {
    const serial = ++requestSerial;
    performance.value = null;
    performanceError.value = false;
    performanceLoading.value = Boolean(selected.value && statisticsOpen.value);
    if (!performanceLoading.value) return;
    try {
        const { data } = await api.get(`/admin/test-paper-students/${selected.value.id}/performance`, { params: { grade: grade.value || undefined, subject: subject.value || undefined, topic: topic.value || undefined } });
        if (serial === requestSerial) performance.value = data;
    } catch { if (serial === requestSerial) performanceError.value = true; }
    finally { if (serial === requestSerial) performanceLoading.value = false; }
}
onMounted(loadStudents);
onBeforeUnmount(() => { requestSerial++; });
</script>

<style scoped>
.management { min-width: 0; display: grid; gap: 16px; }
.heading, .student-heading { display: flex; align-items: center; gap: 12px; min-width: 0; flex-wrap: wrap; }
.heading h1 { font-size: 1.55rem; font-weight: 750; margin: 0; }
.heading p, .student-heading p { color: var(--app-muted); font-size: .82rem; margin: 0; overflow-wrap: anywhere; }
.heading-icon, .metric-icon, .avatar { display: grid; place-items: center; flex-shrink: 0; border-radius: 12px; width: 44px; height: 44px; background: #818cf829; color: #a5b4fc; }
.heading-icon svg, .metric-icon svg { width: 23px; height: 23px; }
.workspace { display: grid; grid-template-columns: minmax(0, 320px) minmax(0, 1fr); gap: 16px; align-items: start; }
.directory, .student-heading, .placeholder, .metrics article { border: 1px solid var(--app-border); background: var(--app-glass); border-radius: var(--app-radius); padding: 14px; min-width: 0; }
.directory { display: grid; gap: 10px; }
.account-filters { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.account-filters .search { grid-column: 1 / -1; }
.directory-heading { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.self-button { border: 1px solid #818cf84d; border-radius: 8px; padding: 7px 9px; color: #c7d2fe; background: #818cf81a; cursor: pointer; font-size: .78rem; min-height: 36px; }
h2 { font-size: 1rem; font-weight: 700; margin: 0; }
.search { display: flex; align-items: center; gap: 8px; border: 1px solid var(--app-border); border-radius: 10px; padding: 0 10px; }
.search svg { width: 19px; height: 19px; flex-shrink: 0; color: var(--app-muted); }
.search input, select { min-width: 0; width: 100%; min-height: 42px; color: var(--app-text); background: transparent; font: inherit; font-size: .82rem; }
.search input { border: 0; outline: none; }
.search:focus-within { outline: 2px solid var(--app-accent); }
select { border: 1px solid var(--app-border); border-radius: 10px; padding: 0 8px; }
.muted { color: var(--app-muted); font-size: .8rem; }
.count { margin: 0; }
.student-list { display: grid; grid-template-columns: minmax(0, 1fr); gap: 2px; }
.student-row { display: flex; align-items: center; text-align: left; gap: 9px; width: 100%; padding: 8px; border: 1px solid transparent; background: transparent; color: var(--app-text); cursor: pointer; border-radius: 10px; min-width: 0; min-height: 54px; }
.student-row:hover, .student-row.selected { background: #818cf81a; border-color: #818cf84d; }
.avatar { width: 34px; height: 34px; border-radius: 50%; font-size: .72rem; font-weight: 700; }
.avatar.large { width: 48px; height: 48px; font-size: 1rem; }
.student-copy { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.student-copy strong, .student-copy small { display: block; }
.student-copy strong { font-size: .83rem; }
.student-copy small { color: var(--app-muted); font-size: .73rem; }
.student-row svg, .manage-button svg, .statistics-button svg { width: 16px; height: 16px; flex-shrink: 0; }
.pagination { display: flex; align-items: center; justify-content: space-between; gap: 5px; margin: 0; font-size: .75rem; }
.pagination button, .placeholder button, .directory p button { background: #818cf81a; border: 1px solid var(--app-border); color: var(--app-text); padding: 7px; border-radius: 8px; cursor: pointer; min-height: 36px; }
button:disabled { opacity: .4; cursor: default; }
.details { display: grid; gap: 12px; min-width: 0; }
.statistics-button { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid var(--app-border); background: #818cf81a; color: var(--app-text); border-radius: 9px; padding: 10px 12px; font: inherit; font-size: .8rem; font-weight: 650; min-height: 44px; cursor: pointer; }
.manage-button { display: inline-flex; align-items: center; gap: 6px; background: #4f46e5; color: white; border-radius: 9px; padding: 10px 12px; font-size: .8rem; font-weight: 650; min-height: 44px; }
.metrics { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(145px, 100%), 1fr)); gap: 8px; }
.metrics article { display: flex; align-items: center; gap: 9px; padding: 11px; }
.metrics small, .metrics strong { display: block; }
.metrics small { font-size: .73rem; color: var(--app-muted); }
.metrics strong { font-size: 1.45rem; line-height: 1.3; }
.metric-icon { width: 36px; height: 36px; }
.metric-icon.green { background: #34d39920; color: #6ee7b7; }
.metric-icon.purple { background: #c084fc20; color: #d8b4fe; }
.placeholder { text-align: center; padding: 36px 16px; color: var(--app-muted); }
.placeholder h2 { color: var(--app-text); }
.placeholder p { margin: 8px 0 0; font-size: .85rem; }
.empty-icon { width: 34px; height: 34px; margin: 0 auto 12px; color: var(--app-muted); }
.empty-results { padding: 12px; }
@media (max-width: 1000px) {
    .workspace { grid-template-columns: minmax(0, 1fr); }
    .student-list { max-height: 260px; overflow-y: auto; }
}
@media (max-width: 480px) { .manage-button, .statistics-button { flex: 1 1 140px; justify-content: center; } }
</style>
