<template>
    <section class="capacity-overview" aria-label="Class capacity overview">
        <div class="overview-toolbar">
            <h2>Class capacity</h2>
            <button class="quiet-button" type="button" :disabled="loading" @click="load">Refresh</button>
        </div>
        <p v-if="loading" role="status" class="notice">Loading class capacities…</p>
        <div v-else-if="error" class="notice" role="alert">{{ error }} <button class="quiet-button" @click="load">Retry</button></div>
        <template v-else>
            <div class="overview-stats" :class="{filtered: attendance}" role="group" aria-label="Registrations by attendance">
                <div v-if="!attendance || attendance === 'face_to_face'" class="stat face-to-face"><strong>{{ totals.face_to_face }}</strong><span>Face-to-face</span></div>
                <div v-if="!attendance || attendance === 'online'" class="stat online"><strong>{{ totals.online }}</strong><span>Online</span></div>
                <div v-if="!attendance || attendance === 'unknown'" class="stat unspecified"><strong>{{ totals.unknown }}</strong><span>Unspecified</span></div>
            </div>
            <div class="overview-controls" role="group" aria-label="Filter class registrations">
                <div class="grade-picker">
                    <div class="grade-picker-heading"><h3>Grades</h3><span>{{ gradeCountLabel }}</span></div>
                    <nav class="grade-tiles" aria-label="Filter by grade">
                        <button v-for="tile in gradeTiles" :key="tile.value" type="button" class="grade-tile" :class="{active: grade === tile.value}" :aria-pressed="grade === tile.value" :aria-label="tile.label + ', ' + tile.count + ' ' + groupLabel" @click="grade = tile.value">
                            <span>{{ tile.label }}</span><strong>{{ tile.count }}</strong>
                        </button>
                    </nav>
                </div>
                <div class="overview-filters">
                    <label>Subject<select v-model="subject" aria-label="Filter by subject"><option value="">All subjects</option><option v-for="item in subjects" :key="item">{{ item }}</option></select></label>
                    <label>Attendance<select v-model="attendance" aria-label="Filter by attendance"><option value="">All modes</option><option value="face_to_face">Face-to-face</option><option value="online">Online</option><option value="unknown">Not specified</option></select></label>
                </div>
            </div>
            <section v-for="group in groups" :key="group.grade" class="grade-group">
                <header class="grade-heading"><h3>{{ group.grade }}</h3><small><template v-if="group.courses.length > 1">{{ group.courses.length }} subjects &middot; </template>{{ group.count }} {{ groupLabel }}</small></header>
                <div class="class-grid">
                    <article v-for="course in group.courses" :key="course.name" class="subject-card" :class="{wide: course.rows.length > 1}" :style="{'--accent': subjectColor(course.name)}">
                        <header class="subject-header">
                            <h3>{{ course.name }}</h3>
                            <small v-if="showCapacity && course.previous != null">Previous limit &middot; {{ course.previous }} combined</small>
                        </header>
                        <div class="batch-grid">
                            <section v-for="item in course.rows" :key="item.batch" class="class-card">
                                <div class="schedule">
                                    <strong v-if="item.batch_label" class="batch-tag">{{ item.batch_label }}</strong>
                                    <div class="meeting-list">
                                        <div v-for="meeting in item.meetings" :key="meeting.day + meeting.time" class="meeting">
                                            <span>{{ meeting.day }}</span>
                                            <span>{{ meeting.time }}</span>
                                            <small v-if="item.meetings.length > 1">{{ meeting.note?.split('\u00b7')[0].trim() }}</small>
                                        </div>
                                    </div>
                                </div>
                                <div v-if="showCapacity" class="seats">
                                    <div class="seat-line">
                                        <strong>{{ occupied(item) }}<template v-if="item.capacity != null"> / {{ item.capacity }}</template></strong>
                                        <span v-if="item.batch === 'unassigned'" class="amber">Needs review</span>
                                        <span v-else-if="item.capacity != null" class="seat-availability" :class="tone(item)">{{ availability(item) }}</span>
                                        <span v-else>Face-to-face</span>
                                    </div>
                                    <div v-if="item.capacity != null" class="capacity-track" :class="tone(item)" :aria-label="occupied(item) + ' of ' + item.capacity + ' seats'">
                                        <div :style="{width: percentage(item) + '%'}"></div>
                                    </div>
                                    <small v-if="item.shared_counts" class="shared-note">{{ sharedBreakdown(item) }}</small>
                                    <span v-if="item.unknown" class="unresolved">{{ item.unknown }} unspecified</span>
                                </div>
                                <div v-else class="seats"><strong>{{ item[attendance] }}</strong> {{ groupLabel }}</div>
                                <div class="row-actions">
                                    <button v-if="showCapacity && item.batch !== 'unassigned'" type="button" class="capacity-button" @click="edit(item)">{{ item.capacity === null ? 'Set limit' : 'Edit limit' }}</button>
                                    <button type="button" class="view-button" aria-label="View registrations" @click="$emit('view', {...item, attendance})">View <span aria-hidden="true">&rarr;</span></button>
                                </div>
                            </section>
                        </div>
                    </article>
                </div>
            </section>
            <p v-if="!groups.length" class="notice">No classes match these filters.</p>
        </template>
        <dialog ref="editor" class="capacity-dialog" aria-labelledby="capacity-title" @cancel.prevent="closeEditor">
            <form v-if="editing" class="capacity-edit" @submit.prevent="save(Number(limit))">
                <header class="editor-heading">
                    <div><h3 id="capacity-title">Maximum capacity</h3><p>{{ editing.shared_counts ? 'Grades 12 & 13' : editing.grade }} &middot; {{ editing.subject }}<template v-if="editing.batch_label"> &middot; {{ editing.batch_label }}</template></p><p v-for="(meeting, index) in editing.meetings" :key="index">{{ meeting.day }} · {{ meeting.time }}</p></div>
                    <button type="button" class="close-button" aria-label="Close capacity editor" :disabled="saving" @click="closeEditor">&times;</button>
                </header>
                <div class="editor-metrics">
                    <div class="registered-metric"><span>Registered</span><strong>{{ occupied(editing) }}</strong><small>Face-to-face</small></div>
                    <label>Maximum seats<input ref="limitInput" v-model.number="limit" type="number" min="0" max="100000" step="1" placeholder="Enter limit" inputmode="numeric" required :disabled="saving"></label>
                </div>
                <div v-if="preview" class="limit-preview" :class="tone(preview)" aria-live="polite">
                    <div class="capacity-track"><div :style="{ width: percentage(preview) + '%' }"></div></div>
                    <span>{{ availability(preview) }}</span>
                </div>
                <p v-if="saveError" role="alert" class="edit-error">{{ saveError }}</p>
                <footer class="edit-actions">
                    <button v-if="editing.capacity !== null" type="button" class="clear-limit" :disabled="saving" @click="save(null)">Clear limit</button>
                    <button type="button" class="quiet-button cancel-button" :disabled="saving" @click="closeEditor">Cancel</button>
                    <button type="submit" class="solid-button" :disabled="saving || !preview">{{ saving ? 'Saving…' : 'Save limit' }}</button>
                </footer>
            </form>
        </dialog>
    </section>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import api from '../../api';

defineEmits(['view']);
const props = defineProps({active: {type: Boolean, default: true}});
const classes = ref([]), grade = ref(''), subject = ref(''), attendance = ref('face_to_face');
const loading = ref(false), error = ref(''), editing = ref(null), limit = ref('');
const editor = ref(null), limitInput = ref(null);
const saving = ref(false), saveError = ref('');
const preview = computed(() => {
    if (!editing.value || limit.value === '' || !Number.isInteger(limit.value) || limit.value < 0 || limit.value > 100000) return null;
    return {...editing.value, capacity: limit.value};
});
const grades = computed(() => [...new Set(classes.value.map(item => item.grade))]);
const subjects = computed(() => [...new Set(classes.value.filter(item => !grade.value || item.grade === grade.value).map(item => item.subject))].sort());
watch(grade, () => { if (!subjects.value.includes(subject.value)) subject.value = ''; });
const visible = computed(() => classes.value.filter(item => (!grade.value || item.grade === grade.value)
    && (!subject.value || item.subject === subject.value) && (!attendance.value || attendance.value === 'face_to_face' || item[attendance.value] > 0)));
const showCapacity = computed(() => !attendance.value || attendance.value === 'face_to_face');
const groupLabel = computed(() => ({face_to_face: 'face-to-face', online: 'online', unknown: 'unspecified'}[attendance.value || 'face_to_face']));
const gradeCountLabel = computed(() => ({face_to_face: 'Face-to-face registrations', online: 'Online registrations', unknown: 'Unspecified attendance'}[attendance.value || 'face_to_face']));
const gradeTiles = computed(() => {
    const mode = attendance.value || 'face_to_face';
    const counts = Object.fromEntries(grades.value.map(name => [name, 0]));
    let total = 0;
    for (const item of classes.value) {
        if (subject.value && item.subject !== subject.value) continue;
        counts[item.grade] += item[mode];
        total += item[mode];
    }
    return [{value: '', label: 'All grades', count: total}, ...grades.value.map(name => ({value: name, label: name, count: counts[name]}))];
});
const totals = computed(() => visible.value.reduce((sum, item) => ({
    face_to_face: sum.face_to_face + item.face_to_face, online: sum.online + item.online, unknown: sum.unknown + item.unknown,
}), {face_to_face: 0, online: 0, unknown: 0}));
const subjectColors = {
    Mathematics: '#83bcff', English: '#c4a7ff', French: '#ff9ec4', Accounts: '#69dfbc',
    Economics: '#ffcd76', Business: '#ffa582', Physics: '#79e3fa', Chemistry: '#d6e988',
    Science: '#9be59a', BEE: '#edabff',
};
function subjectColor(name) {
    const family = Object.keys(subjectColors).find(key => name.includes(key));
    return subjectColors[family] ?? '#cbd5e1';
}
function groupCourses(items) {
    const courses = new Map();
    for (const item of items) {
        if (!courses.has(item.subject)) courses.set(item.subject, {name: item.subject, rows: []});
        const course = courses.get(item.subject);
        course.rows.push(item);
        if (item.capacity === null && item.legacy_capacity != null) course.previous = item.legacy_capacity;
    }
    return [...courses.values()].sort((a, b) => Number(b.rows.length > 1) - Number(a.rows.length > 1));
}
const groups = computed(() => grades.value.map(name => {
    const items = visible.value.filter(item => item.grade === name);
    return {grade: name, courses: groupCourses(items), count: items.reduce((sum, item) => sum + item[attendance.value || 'face_to_face'], 0)};
}).filter(group => group.courses.length));
// Prefer an open class close to filling. With no limits, use the busiest grade.
function initialGrade() {
    const ranked = classes.value.filter(item => item.capacity > 0 && occupied(item) > 0)
        .sort((a, b) => percentage(b) - percentage(a));
    return ranked.find(item => occupied(item) < item.capacity)?.grade
        ?? ranked[0]?.grade
        ?? gradeTiles.value.slice(1).sort((a, b) => b.count - a.count)[0]?.value
        ?? '';
}

function occupied(item) {
    return item.shared_counts ? Object.values(item.shared_counts).reduce((sum, n) => sum + n, 0) : item.face_to_face;
}
function sharedBreakdown(item) {
    return Object.entries(item.shared_counts).map(([grade, count]) => grade + ' (' + count + ')').join(' \u00b7 ');
}
function percentage(item) {
    if (item.capacity === null) return 0;
    return item.capacity === 0 ? 100 : Math.min(100, occupied(item) / item.capacity * 100);
}
function tone(item) {
    if (item.capacity === null) return 'neutral';
    if (occupied(item) >= item.capacity) return 'full';
    return percentage(item) >= 80 ? 'amber' : 'green';
}
function availability(item) {
    if (item.capacity === null) return 'Capacity not set';
    const remaining = item.capacity - occupied(item);
    return remaining < 0 ? Math.abs(remaining) + ' over capacity' : remaining === 0 ? 'Full' : remaining + ' left';
}
async function load() {
    loading.value = true; error.value = '';
    try {
        const {data} = await api.get('/admin/registrations/capacities');
        const firstLoad = !classes.value.length;
        classes.value = data.classes;
        if (firstLoad) grade.value = initialGrade();
    } catch (err) {
        error.value = err.response?.data?.message || 'Could not load class capacities.';
    } finally { loading.value = false; }
}
async function edit(item) {
    if (saving.value) return;
    editing.value = item;
    limit.value = item.capacity ?? '';
    saveError.value = '';
    await nextTick();
    editor.value?.showModal();
    limitInput.value?.focus({preventScroll:true});
}
function closeEditor() {
    if (saving.value) return;
    editor.value?.close();
    editing.value = null;
}
async function save(capacity) {
    if (saving.value || !editing.value || (capacity !== null && !preview.value)) return;
    const item = editing.value;
    saving.value = true; saveError.value = '';
    try {
        const {data} = await api.put('/admin/registrations/capacities', {
            grade: item.grade, subject: item.subject, batch: item.batch, capacity,
        });
        classes.value = data.classes;
        editor.value?.close();
        editing.value = null;
    } catch (err) {
        saveError.value = err.response?.data?.message || 'Could not save capacity.';
    } finally { saving.value = false; }
}
watch(() => props.active, active => { if (active) load(); }, {immediate: true});
</script>

<style scoped>
.capacity-overview { color:#e2e8f0; }
.overview-toolbar { display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:18px; }
.overview-toolbar h2 { color:#f8fafc; font-size:19px; font-weight:650; margin:0 0 5px; }
.overview-controls { padding:14px; margin-bottom:20px; background:#141f31; border:1px solid #334155; border-radius:12px; }
.overview-filters { display:grid; grid-template-columns:repeat(2,minmax(0,240px)); gap:12px; padding-top:13px; border-top:1px solid #2f3c50; margin-top:13px; }
label { display:block; color:#cbd5e1; font-size:12px; }
select,input { display:block; width:100%; min-width:0; min-height:42px; padding:8px 10px; margin-top:5px; background:#111c2e; border:1px solid #475569; border-radius:8px; color:#f1f5f9; font-size:14px; }
.overview-stats { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); border:1px solid #36455b; border-radius:12px; overflow:hidden; background:#192538; }
.overview-stats.filtered { grid-template-columns:minmax(0,1fr); }
.overview-stats.filtered .stat { display:flex; flex-direction:row-reverse; align-items:center; justify-content:space-between; gap:12px; padding:12px 16px; }
.stat { display:flex; flex-direction:column; align-items:flex-start; justify-content:center; gap:5px; min-width:0; padding:16px 18px; background:linear-gradient(140deg,var(--stat-tint),transparent 82%); }
.stat + .stat { border-left:1px solid #36455b; }
.stat span { display:block; color:#b5c2d4; font-size:12px; font-weight:550; line-height:1.35; }
.stat strong { display:block; color:var(--stat-accent); font-size:29px; line-height:1; font-weight:700; font-variant-numeric:tabular-nums; }
.face-to-face { --stat-tint:rgba(67,170,149,.13); --stat-accent:#9ad7c5; }
.online { --stat-tint:rgba(91,151,215,.14); --stat-accent:#a8caee; }
.unspecified { --stat-tint:rgba(185,148,83,.12); --stat-accent:#e6c88d; }
.overview-stats { margin-bottom:12px; }
.grade-picker-heading,.grade-heading { display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:10px; }
.grade-picker-heading h3,.grade-heading h3 { color:#f8fafc; font-size:15px; font-weight:650; margin:0; }
.grade-picker-heading span,.grade-heading small { color:#aab8cc; font-size:12px; text-align:right; }
.grade-tiles { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,110px),1fr)); gap:8px; }
.grade-tile { --tile-tint:rgba(138,152,184,.10); --tile-accent:#d0d8e8; --tile-border:#53627b; box-sizing:border-box; display:flex; align-items:center; justify-content:space-between; gap:5px; min-height:46px; border:1px solid #344256; background:linear-gradient(140deg,var(--tile-tint),#1a2639 80%); color:#e2e8f0; border-radius:8px; padding:8px 10px; font-size:12px; font-weight:600; text-align:left; }
.grade-tile:nth-child(2),.grade-tile:nth-child(3) { --tile-tint:rgba(80,170,149,.13); --tile-accent:#a3d4c7; --tile-border:#579889; }
.grade-tile:nth-child(4),.grade-tile:nth-child(5) { --tile-tint:rgba(85,145,213,.15); --tile-accent:#aecdef; --tile-border:#648dbb; }
.grade-tile:nth-child(n+6) { --tile-tint:rgba(148,131,211,.13); --tile-accent:#d0c4ec; --tile-border:#9484ba; }
.grade-tile strong { flex-shrink:0; margin-left:auto; padding:3px 7px; border-radius:6px; background:var(--tile-tint); color:var(--tile-accent); font-size:12px; font-weight:700; }
.grade-tile:hover,.grade-tile:focus-visible { border-color:var(--tile-border); }
.grade-tile.active { border-color:var(--tile-border); background:linear-gradient(140deg,var(--tile-tint),var(--tile-tint)),#233147; box-shadow:inset 0 0 0 1px var(--tile-border); color:#f1f5f9; }
.grade-tile.active strong { background:var(--tile-tint); color:#f8fafc; }
.grade-group { margin-bottom:20px; }
.class-grid { container-type:inline-size; display:grid; gap:14px; font-variant-numeric:tabular-nums; }
.subject-card { display:grid; grid-template-columns:19% minmax(0,1fr); background:#152135; border:1px solid #34445b; border-radius:14px; overflow:hidden; }
.subject-header { background:color-mix(in srgb,var(--accent) 8%,transparent); display:flex; flex-direction:column; justify-content:center; gap:6px; padding:16px 18px; }
.subject-header h3 { display:flex; align-items:center; gap:10px; color:var(--accent); font-size:16px; font-weight:650; line-height:1.35; margin:0; }
.subject-header h3::before { content:''; width:4px; height:21px; flex:none; border-radius:4px; background:currentColor; }
.subject-header small { font-size:12px; color:#fcd34d; }
.class-card { display:grid; grid-template-columns:minmax(295px,1.5fr) minmax(165px,1fr) auto; align-items:center; gap:24px; padding:17px 20px; font-size:13px; color:#bac9dd; }
.class-card + .class-card { border-top:1px solid #35435a; }
.schedule { display:flex; align-items:center; gap:18px; }
.batch-tag { flex:none; padding:6px 10px; border:1px solid color-mix(in srgb,var(--accent) 32%,transparent); background:color-mix(in srgb,var(--accent) 9%,transparent); border-radius:8px; color:var(--accent); font-size:13px; line-height:1.4; }
.meeting-list { display:grid; flex:1; gap:10px; }
.meeting { display:grid; grid-template-columns:86px auto; align-items:baseline; gap:3px 12px; line-height:1.45; }
.meeting span:first-child { color:#f1f5f9; font-size:14px; font-weight:600; }
.meeting span:nth-child(2) { white-space:nowrap; }
.meeting small { grid-column:1/-1; font-size:12px; color:var(--accent); }
.seat-line,.row-actions { display:flex; align-items:center; gap:10px; }
.seat-line { justify-content:space-between; flex-wrap:wrap; }
.seats strong { color:#f8fafc; font-size:18px; }
.shared-note,.unresolved { display:block; color:var(--accent); font-size:12px; margin-top:6px; }
.unresolved { color:#fcd68c; }
.row-actions { justify-content:flex-end; }
.row-actions button { min-height:44px; font-size:13px; justify-content:center; white-space:nowrap; }
.capacity-button { border:1px solid #536781; border-radius:8px; color:var(--accent); font-weight:600; background:#202f46; padding:9px 14px; }
.row-actions button:hover,.row-actions button:focus-visible { border-color:var(--accent); background:#334761; }
.class-card .capacity-track { height:6px; margin:7px 0 2px; }
@container (max-width:990px) {
    .subject-card { grid-template-columns:minmax(0,1fr); }
    .subject-header { padding:14px 16px; }
}
@container (max-width:760px) {
    .class-card { grid-template-columns:minmax(0,1fr) auto; gap:16px 24px; padding:16px; }
    .schedule { grid-column:1/-1; }
    .meeting { grid-template-columns:100px auto 1fr; }
    .meeting small { grid-column:auto; text-align:right; }
}
@container (max-width:490px) {
    .class-card { grid-template-columns:minmax(0,1fr); gap:16px; }
    .schedule { justify-content:space-between; }
    .batch-tag + .meeting-list .meeting { grid-template-columns:1fr; text-align:right; }
    .meeting { grid-template-columns:1fr auto; }
    .meeting small { grid-column:1/-1; text-align:left; }
    .row-actions button { flex:1; }
    .class-card + .class-card { border-top:4px solid #0e192b; }
}
.capacity-track { height:8px; margin:7px 0 10px; border-radius:99px; background:#344258; overflow:hidden; }
.capacity-track > div { height:100%; border-radius:99px; background:var(--ring-color,#94a3b8); transition:width .2s ease; }
.green { --ring-color:#4ade80; color:#86efac; }
.amber { --ring-color:#fbbf24; color:#fcd34d; }
.full { --ring-color:#fb7185; color:#fda4af; }
.blue { color:#93c5fd; }
.neutral { color:#cbd5e1; }
.view-button,.quiet-button,.solid-button { border:1px solid #475569; background:#202d43; color:#dbeafe; border-radius:8px; font-size:12px; padding:9px 12px; min-height:42px; }
.view-button { box-sizing:border-box; display:flex; align-items:center; justify-content:space-between; gap:6px; flex-shrink:0; white-space:nowrap; }
.solid-button { background:#4f46e5; border-color:#818cf8; color:white; }
.capacity-dialog { box-sizing:border-box; width:min(370px,calc(100vw - 24px)); max-width:100%; max-height:calc(100dvh - 24px); padding:0; margin:auto; border:1px solid #475569; border-radius:14px; background:#182337; color:#e2e8f0; overflow-y:auto; box-shadow:0 18px 50px rgba(0,0,0,.4); }
.capacity-dialog::backdrop { background:rgba(2,6,23,.72); }
.capacity-edit { padding:16px; }
.editor-heading { display:flex; justify-content:space-between; align-items:flex-start; gap:10px; margin-bottom:16px; }
.editor-heading h3 { color:#f8fafc; margin:0 0 4px; font-size:18px; font-weight:650; line-height:1.3; }
.editor-heading p { color:#aab8cc; font-size:12px; line-height:1.4; }
.close-button { box-sizing:border-box; flex:0 0 40px; min-height:40px; border-radius:8px; color:#cbd5e1; background:#263348; font-size:24px; line-height:1; }
.editor-metrics { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); align-items:stretch; gap:12px; }
.registered-metric { display:grid; gap:2px; align-content:center; border:1px solid #28594d; background:#142e2b; border-radius:9px; padding:10px 12px; }
.registered-metric span,.registered-metric small { color:#a7c6b9; font-size:11px; line-height:1.3; }
.registered-metric strong { color:#86efac; font-size:24px; line-height:1.1; }
.editor-metrics label { display:flex; flex-direction:column; justify-content:center; gap:4px; color:#cbd5e1; font-size:12px; font-weight:550; }
.editor-metrics input { box-sizing:border-box; margin:0; height:48px; font-size:18px; font-weight:650; }
.editor-metrics input:focus { outline:2px solid #818cf8; outline-offset:2px; }
.limit-preview { display:flex; align-items:center; gap:10px; margin-top:13px; }
.limit-preview .capacity-track { flex:1; margin:0; height:7px; }
.limit-preview span { font-size:12px; font-weight:600; text-align:right; }
.edit-actions { display:flex; justify-content:flex-end; align-items:center; flex-wrap:wrap; gap:7px; margin-top:16px; padding-top:13px; border-top:1px solid #334155; }
.edit-actions button { box-sizing:border-box; min-height:44px; font-size:12px; padding:8px 11px; }
.clear-limit { margin-right:auto; color:#fda4af; background:transparent; border:0; }
.edit-actions button:disabled,.close-button:disabled { opacity:.55; cursor:not-allowed; }
.edit-error { color:#fda4af; font-size:12px; margin-top:8px; }
.notice { padding:16px; color:#cbd5e1; background:#172438; border:1px solid #334155; border-radius:10px; }
@media(max-width:480px) {
    .overview-controls { padding:10px; margin-bottom:16px; }
    .overview-filters { grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; }
    .stat { padding:12px 10px; }
    .stat span { font-size:11px; }
    .stat strong { font-size:25px; }
    .grade-tiles { grid-template-columns:repeat(2,minmax(0,1fr)); gap:6px; }
    .capacity-dialog { inset:auto 0 max(12px,env(safe-area-inset-bottom)) 0; margin:0 auto; }
    .capacity-edit { padding:14px; }
    .edit-actions button { padding:8px 9px; }
}
</style>
