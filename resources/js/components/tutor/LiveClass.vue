<template>
    <section class="live-class" :data-live="connected">
        <header class="line class-header">
            <div>
                <h1>Live Class</h1>
                <p>Manage your groups and follow students as they work.</p>
            </div>
            <button v-if="ready" class="primary" :disabled="saving" @click="edit(null)">+ New group</button>
        </header>
        <p v-if="error" class="error" role="alert">{{ error }} <button v-if="!ready" @click="load">Retry</button></p>
        <p v-if="notice" class="notice" role="status">{{ notice }}</p>
        <p v-if="!ready && !error" class="panel">Loading groups...</p>
        <div v-if="ready" class="workspace">
            <aside class="group-nav" aria-label="Your groups">
                <div class="line nav-title"><h2>Your groups</h2><small>{{ groups.length }}</small></div>
                <input v-if="groups.length > 5 || groupSearch" v-model.trim="groupSearch" type="search" placeholder="Find a group" aria-label="Find a group" />
                <div class="group-list">
                    <button v-for="g in filteredGroups" :key="g.id" type="button" class="group-link"
                        :disabled="saving" :aria-current="g.id === groupId && !mode ? 'true' : undefined"
                        @click="selectGroup(g)">
                        <span class="group-icon"><UsersIcon /></span>
                        <span><strong>{{ g.name }}</strong><small>{{ g.student_ids.length }} students</small></span>
                        <span class="chevron" aria-hidden="true">&rsaquo;</span>
                    </button>
                    <p v-if="!filteredGroups.length">{{ groups.length ? 'No matching groups.' : 'Create a group to get started.' }}</p>
                </div>
            </aside>
            <div class="group-content">
                <form v-if="mode" class="panel editor" @submit.prevent="save">
                    <fieldset :disabled="saving">
                        <div class="line">
                            <div><h2>{{ editingId ? 'Edit group' : 'New group' }}</h2><p>Choose the students who belong in this group.</p></div>
                            <button type="button" @click="cancel">Cancel</button>
                        </div>
                        <label class="name-field">Group name
                            <input v-model.trim="name" maxlength="100" required placeholder="e.g. Wednesday Maths" />
                        </label>
                        <div class="member-tabs" role="group" aria-label="Student list">
                            <button type="button" :aria-pressed="!onlySelected" @click="onlySelected = false">All students <small>{{ students.length }}</small></button>
                            <button type="button" :aria-pressed="onlySelected" @click="onlySelected = true">Group members <small>{{ members.length }}</small></button>
                        </div>
                        <div class="actions">
                            <input v-model.trim="search" type="search" aria-label="Search students" placeholder="Search name, email or student ID" />
                        </div>
                        <div class="choices">
                            <div v-for="s in options" :key="s.id" class="student-choice">
                                <span class="student-info"><strong>{{ s.name }}</strong><small>{{ s.email }} | #{{ s.id }}</small></span>
                                <button type="button" class="member-action" :class="{chosen: members.includes(s.id)}"
                                    :aria-label="(members.includes(s.id) ? 'Remove ' : 'Add ') + s.name"
                                    @click="toggleMember(s.id)">{{ members.includes(s.id) ? 'Remove' : '+ Add' }}</button>
                            </div>
                            <p v-if="!options.length">{{ search ? 'No matching students.' : 'No students in this list yet.' }}</p>
                        </div>
                        <div class="line editor-footer">
                            <strong>{{ members.length }} students selected</strong>
                            <button class="primary" :disabled="!name">{{ saving ? 'Saving...' : editingId ? 'Save group' : 'Create group' }}</button>
                        </div>
                    </fieldset>
                </form>
                <div v-else-if="!active" class="panel empty">
                    <UsersIcon />
                    <h2>Set up your first group</h2>
                    <p>Choose a name and add students to start monitoring their progress.</p>
                    <button class="primary" @click="edit(null)">Create group</button>
                </div>
                <div v-else class="panel progress-panel">
                    <div class="line group-heading">
                        <div><h2>{{ active.name }}</h2><p>{{ active.student_ids.length }} students | {{ connected ? 'Live updates' : 'Periodic updates' }}</p></div>
                        <div class="actions">
                            <button class="manage" :disabled="saving" @click="edit(active)">Manage members</button>
                            <button class="danger" :disabled="saving" @click="confirmDelete = true">Delete group</button>
                        </div>
                    </div>
                    <div v-if="confirmDelete" class="delete-confirm" role="alert">
                        <p>Delete {{ active.name }}? Its group membership will be removed. Student accounts and test records will be kept.</p>
                        <div class="actions">
                            <button :disabled="saving" @click="confirmDelete = false">Cancel</button>
                            <button class="danger" :disabled="saving" @click="removeGroup">{{ saving ? 'Deleting...' : 'Delete group' }}</button>
                        </div>
                    </div>
                    <small class="sync" :class="{good: updated && !syncError}">{{ syncError ? 'Updates paused' : updated ? 'Updated ' + updated : 'Connecting...' }}</small>
                    <p v-if="syncError" class="error" role="alert">{{ syncError }} <button @click="refresh">Retry</button></p>
                    <template v-if="updated">
                        <div class="counts">
                            <button v-for="(label, key) in statuses" :key="key" :aria-pressed="filter === key" @click="filter = key">
                                <b>{{ counts[key] }}</b> {{ label }}
                            </button>
                        </div>
                        <p v-if="!rows.length">Use Manage members to add students.</p>
                        <template v-else>
                            <div v-if="summary" class="overview">
                                <span>{{ summary.progress }}% average progress</span>
                                <span v-if="summary.mean !== null">{{ duration(summary.mean) }} per answered question</span>
                                <span>{{ summary.skips }} skipped</span>
                            </div>
                            <section v-if="alerts.length" class="attention" aria-label="Class alerts">
                                <h2>{{ alerts.some(alert => alert.hand) ? 'Help requests and alerts' : 'Classroom observations' }} · {{ alerts.length }}</h2>
                                <div v-for="alert in alerts" :key="alert.key" class="line">
                                    <span><strong>{{ alert.row.name }} · Q{{ alert.number }}</strong> {{ alert.label }}</span>
                                    <div class="actions">
                                        <button @click="inspect(alert.row, alert.number)">{{ alert.hand ? 'Help student' : 'View working' }}</button>
                                        <button v-if="!alert.hand" @click="dismissed.add(alert.key)">Dismiss</button>
                                    </div>
                                </div>
                            </section>
                            <div class="legend">
                                <span><i class="done"></i> Answered</span>
                                <span><i class="current"></i> Current question</span>
                                <span><i></i> Unanswered</span>
                            </div>
                            <article v-for="{id, name: studentName, test} in visible" :key="id">
                                <div>
                                    <strong>{{ studentName }}</strong>
                                    <div class="detail">
                                        <span class="badge" :class="test?.status">{{ statuses[test?.status || 'waiting'] }}</span>
                                        <small>Student #{{ id }}</small>
                                    </div>
                                </div>
                                <template v-if="test">
                                    <div>
                                        <small>{{ test.subject }} · {{ test.type === 'paper' ? 'Test paper' : 'Practice' }}</small>
                                        <div class="topic"><b>Q{{ test.question }}</b> {{ test.topic }}</div>
                                        <small>{{ duration(test.activity[test.question]?.seconds || 0) }} on Q{{ test.question }} · {{ duration(total(test)) }} total</small>
                                    </div>
                                    <div>
                                        <div class="line">
                                            <strong>{{ test.completed.filter(Boolean).length }} / {{ test.completed.length }} answered</strong>
                                            <small>{{ test.preview ? 'Live preview' : age(test.seconds_ago) }}</small>
                                        </div>
                                        <div class="track" :aria-label="'Question progress for ' + studentName" role="group">
                                            <button v-for="(done, i) in test.completed" :key="i"
                                                :class="{done, skipped: skipped(test,i), current: test.question === i+1 && test.status !== 'submitted'}"
                                                :aria-label="'View Q' + (i+1) + ' working for ' + studentName" @click="inspect({test, name:studentName}, i+1)"
                                                :title="'Q' + (i+1) + (done ? ' answered' : ' unanswered') + ' · ' + duration(test.activity[i+1]?.seconds || 0)">{{ i+1 }}</button>
                                        </div>
                                        <div class="line inspect">
                                            <small>{{ skips(test) }} skipped · {{ revisits(test) }} revisits</small>
                                            <button v-if="test.board" class="primary" @click="inspect({test, name:studentName}, test.board.number)">
                                                {{ test.board.state === 'joined' ? 'Live board' : 'Invitation sent' }} · Q{{ test.board.number }}
                                            </button>
                                            <button v-else @click="inspect({test, name:studentName}, test.question)">View working</button>
                                        </div>
                                    </div>
                                </template>
                                <small v-else>No recent test activity</small>
                            </article>
                            <p v-if="!visible.length">No students in this view.</p>
                            <p class="hint">Select any question to inspect working. Amber means skipped. Times estimate visible screen time and include revisits. Away means hidden or no update for 35 seconds. Live entries expire after four hours.</p>
                        </template>
                    </template>
                </div>
            </div>
        </div>
        <ExplanationRoom v-if="room" v-bind="room" @close="room = null; refresh()" />
    </section>
</template>

<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
const ExplanationRoom = defineAsyncComponent(() => import('../common/ExplanationRoom.vue'));
import { UsersIcon } from '@heroicons/vue/24/outline';
import api from '../../api';
import { isPaired, onClassEvent, useClassChannel } from '../../composables/classroomRealtime';
import { syncDelay } from '../../composables/classroomSocket';

const base = '/admin/tutor-groups';
const ready = ref(false), saving = ref(false), error = ref(''), notice = ref('');
const groups = ref([]), students = ref([]), groupId = ref(null), groupSearch = ref('');
const active = computed(() => groups.value.find(g => g.id === groupId.value));
const filteredGroups = computed(() => groups.value.filter(g => g.name.toLowerCase().includes(groupSearch.value.toLowerCase())));
const mode = ref(''), editingId = ref(null), name = ref(''), members = ref([]);
const search = ref(''), onlySelected = ref(false), confirmDelete = ref(false);
const options = computed(() => students.value.filter(s =>
    (!onlySelected.value || members.value.includes(s.id))
    && (s.name + ' ' + (s.email || '') + ' #' + s.id).toLowerCase().includes(search.value.toLowerCase())
));
const message = e => Object.values(e.response?.data?.errors || {}).flat()[0] || e.response?.data?.message || 'Could not connect. Please try again.';

async function load() {
    error.value = '';
    try {
        const {data} = await api.get(base);
        groups.value = data.groups;
        students.value = data.students;
        groupId.value = groups.value[0]?.id ?? null;
        ready.value = true;
    } catch (e) { error.value = message(e); }
}

function switchMode(next) {
    search.value = error.value = notice.value = '';
    onlySelected.value = false;
    confirmDelete.value = false;
    mode.value = next;
}
function selectGroup(group) {
    groupId.value = group.id;
    switchMode('');
}
function edit(group) {
    name.value = group?.name || '';
    editingId.value = group?.id;
    members.value = [...(group?.student_ids || [])];
    switchMode('group');
    onlySelected.value = !!group;
}
function toggleMember(id) {
    members.value = members.value.includes(id) ? members.value.filter(member => member !== id) : [...members.value, id];
}
function cancel() {
    switchMode('');
}
async function save() {
    if (saving.value) return;
    saving.value = true;
    error.value = '';
    try {
        const data = { name: name.value, student_ids: members.value };
        const saved = editingId.value ? await api.put(base + '/' + editingId.value, data) : await api.post(base, data);
        const id = saved.data.id;
        groups.value = [...groups.value.filter(g => g.id !== id), { id, ...data }].sort((a,b) => a.name.localeCompare(b.name));
        groupId.value = id;
        groupSearch.value = '';
        switchMode('');
        notice.value = 'Group saved.';
    } catch (e) { error.value = message(e); }
    finally { saving.value = false; }
}
async function removeGroup() {
    if (saving.value || !active.value) return;
    saving.value = true;
    error.value = '';
    const id = active.value.id;
    try {
        await api.delete(base + '/' + id);
        groups.value = groups.value.filter(g => g.id !== id);
        groupId.value = groups.value[0]?.id ?? null;
        groupSearch.value = '';
        switchMode('');
        notice.value = 'Group deleted.';
    } catch (e) { error.value = message(e); }
    finally { saving.value = false; }
}

const roster = ref([]), filter = ref('all'), updated = ref(''), syncError = ref('');
// Keep previews separate from saved activity, timing, submission status and scores.
const previews = ref(new Map());
const expiry = new Map();
function clearPreview(key) {
    clearTimeout(expiry.get(key));
    expiry.delete(key);
    previews.value.delete(key);
}
function clearPreviews() {
    for (const key of expiry.keys()) clearPreview(key);
}
function preview(event) {
    const test = roster.value.find(row => row.id === event.student)?.test;
    if (!test || test.id !== event.attempt) { notify(true); return; }
    if (test.status === 'submitted' ||
        event.question > test.completed.length || (event.boxes && event.boxes.length !== test.completed.length)) return;
    const key = event.kind + event.student;
    clearTimeout(expiry.get(key));
    previews.value.set(key, event);
    expiry.set(key, setTimeout(() => clearPreview(key), event.kind === 'hand' ? 5000 : 15000));
}
onClassEvent('position', preview);
onClassEvent('hand', preview);
function reconcile(students) {
    for (const [key, event] of previews.value) {
        const test = students.find(row => row.id === event.student)?.test;
        if (!test || test.id !== event.attempt || test.status === 'submitted') clearPreview(key);
        else if (event.kind === 'hand') {
            if ((test.activity[event.question]?.waiting != null) === event.raised) clearPreview(key);
        } else if (event.question === test.question && event.boxes === test.completed.map(Number).join('')) {
            clearPreview(key);
        }
    }
    roster.value = students;
}
const rows = computed(() => roster.value.map(row => {
    const position = previews.value.get('position' + row.id);
    const hand = previews.value.get('hand' + row.id);
    if (!position && !hand) return row;
    const test = { ...row.test };
    if (position) {
        test.question = position.question;
        test.topic = test.topics?.[position.question - 1] ?? test.topic;
        test.completed = Array.from(position.boxes, bit => bit === '1');
        test.preview = position.boxes !== row.test.completed.map(Number).join('');
    }
    if (hand) {
        const old = test.activity[hand.question] || {seconds:0, visits:0};
        test.activity = {...test.activity, [hand.question]:{...old, waiting:hand.raised ? 0 : null}};
    }
    return {...row, test};
}));
const dismissed = ref(new Set()), room = ref(null);
const duration = seconds => Math.floor(seconds / 60) + 'm ' + seconds % 60 + 's';
const total = test => Object.values(test.activity).reduce((n,a) => n + a.seconds, 0);
const revisits = test => Object.values(test.activity).reduce((n,a) => n + Math.max(0,a.visits - 1), 0);
const skipped = (test,i) => !test.completed[i] && i+1 !== test.question &&
    (i+1 < test.question || test.activity[i+1]?.visits > 0);
const skips = test => test.completed.filter((_,i) => skipped(test,i)).length;
const summary = computed(() => {
    const tests = rows.value.map(s => s.test).filter(Boolean);
    if (!tests.length) return null;
    const times = tests.flatMap(t => t.completed.flatMap((done,i) => done && t.activity[i+1]?.visits ? [t.activity[i+1].seconds] : []));
    return {
        progress: Math.round(100 * tests.reduce((n,t) => n + t.completed.filter(Boolean).length / t.completed.length, 0) / tests.length),
        mean: times.length ? Math.round(times.reduce((n,t) => n+t,0) / times.length) : null,
        skips: tests.reduce((n,t) => n + skips(t),0),
    };
});
function inspect(row,number) {
    room.value = { group:groupId.value, student:row.name, type:row.test.type, attempt:row.test.id, number };
}
const alerts = computed(() => {
    const list = [];
    // Group once per update rather than rescanning the class for each student.
    const cohort = ({grade_id, test}) => JSON.stringify([grade_id, test.subject, test.type,
        test.completed.length, test.type === 'practice' ? test.topic : null]);
    const groups = new Map();
    for (const row of rows.value) {
        if (row.test?.status !== 'live') continue;
        const key = cohort(row);
        const group = groups.get(key) || {count:0, answers:0};
        group.count++;
        group.answers += row.test.completed.filter(Boolean).length;
        groups.set(key, group);
    }
    for (const row of rows.value) {
        const t = row.test;
        if (!t || t.status === 'submitted') continue;
        const add = (kind, label, number = t.question, wait = null) => {
            const key = [t.id,kind,number].join('-');
            if (!dismissed.value.has(key)) list.push({row,number,label,key,hand:wait !== null,wait});
        };
        for (const [number,a] of Object.entries(t.activity)) {
            if (a.waiting != null) add('hand', 'Hand raised · ' + duration(a.waiting), Number(number), a.waiting);
        }
        const seconds = t.activity[t.question]?.seconds || 0;
        if (t.status === 'away') add('away','Away · last seen ' + age(t.seconds_ago));
        else if (seconds >= 180 && !t.completed[t.question-1] && !t.activity[t.question]?.help_saved &&
            t.board?.number !== t.question) add('time','May need help · ' + duration(seconds));
        if (skips(t) >= 3) add('skip', skips(t) + ' questions skipped', t.completed.findIndex((_,i) => skipped(t,i))+1);
        const group = groups.get(cohort(row));
        if (t.status === 'live' && group.count >= 3 && total(t) >= 120) {
            const answered = t.completed.filter(Boolean).length;
            const mean = Math.round((group.answers - answered) / (group.count - 1));
            if (mean - answered >= 4) add('pace','Check progress · peers average ' + mean + ' answered');
        }
        if (t.completed.filter(Boolean).length >= 5 && total(t) > 0 && total(t) <= 20 &&
            t.completed.every((done,i) => !done || t.activity[i+1]?.visits)) add('fast','Check pace · 5 or more answered in 20 seconds');
    }
    return list.sort((a,b) => (b.wait ?? -1) - (a.wait ?? -1));
});
const statuses = { all: 'Students', live: 'Live', away: 'Away', submitted: 'Submitted', waiting: 'Waiting' };
const counts = computed(() => {
    const totals = { all: rows.value.length, live: 0, away: 0, submitted: 0, waiting: 0 };
    for (const row of rows.value) totals[row.test?.status || 'waiting']++;
    return totals;
});
const visible = computed(() => rows.value.filter(s => filter.value === 'all' || (s.test?.status || 'waiting') === filter.value));
const age = seconds => seconds < 60 ? seconds + 's ago' : seconds < 3600 ? Math.floor(seconds/60) + 'm ago' : Math.floor(seconds/3600) + 'h ago';

const connected = useClassChannel(() => !mode.value && groupId.value && {group:groupId.value});
let timer, request, queued, refreshPending = false, lastFetch = 0;
function notify(urgent = false) {
    if (request) { refreshPending = true; return; }
    if (urgent) clearTimeout(queued);
    if (!queued || urgent) queued = setTimeout(refresh, Math.max(syncDelay(), urgent ? 80 : 180,
        lastFetch + (urgent ? 1500 : 4000) - Date.now()));
}
onClassEvent('progress', () => notify());
onClassEvent('state', () => notify(true));
function stop() {
    clearTimeout(queued);
    queued = null;
    refreshPending = false;
    clearTimeout(timer);
    request?.abort();
    request = null;
}
async function refresh() {
    stop();
    if (document.hidden || mode.value || !groupId.value) return;
    if (syncDelay()) { timer = setTimeout(refresh, syncDelay()); return; }
    request = new AbortController();
    lastFetch = Date.now();
    const { signal } = request;
    try {
        const {data} = await api.get(base + '/' + groupId.value + '/progress', { background: true, signal });
        if (signal.aborted) return;
        reconcile(data.students);
        updated.value = new Date().toLocaleTimeString();
        syncError.value = '';
    } catch (e) {
        if (signal.aborted) return;
        updated.value = '';
        if (!syncDelay(e)) reconcile([]);
        syncError.value = message(e);
    } finally {
        if (!signal.aborted) {
            request = null;
            if (refreshPending) notify();
            else timer = setTimeout(refresh, isPaired() ? 12000 : 5000);
        }
    }
}
watch([groupId, mode], () => {
    reconcile([]);
    filter.value = 'all';
    updated.value = syncError.value = '';
    refresh();
});
onMounted(() => {
    document.addEventListener('visibilitychange', refresh);
    load();
});
onBeforeUnmount(() => {
    clearPreviews();
    stop();
    document.removeEventListener('visibilitychange', refresh);
});
</script>

<style scoped>
.live-class { --line:var(--app-border,#ffffff25); --mint:#63e0c0; --dim:var(--app-muted,#a9b3c9); color:var(--app-text,#fff); font-size:.9rem; container-type:inline-size; overflow-wrap:anywhere; }
.live-class * { box-sizing:border-box; min-width:0; }
h1,h2,p { margin:0; color:inherit; }
h1 { font-size:1.55rem; font-weight:750; letter-spacing:-.03em; }
h2 { font-size:1.1rem; font-weight:700; }
p,small,.legend { color:var(--dim); }
p { font-size:.86rem; line-height:1.55; }
small,.legend { font-size:.77rem; }
strong { color:inherit; font-weight:650; }
.line,.actions,.detail,.legend,.legend span { display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
.line { justify-content:space-between; }
.panel { padding:clamp(13px,2.4cqw,26px); border:1px solid var(--line); background:var(--app-glass,#10182b); border-radius:18px; margin-top:18px; }
.empty { padding:50px 16px; text-align:center; }
.empty svg { width:42px; color:var(--mint); margin:0 auto 10px; }
.live-class :is(button,input,select) { max-width:100%; font:inherit; color:inherit; border:1px solid var(--line); background:#ffffff09; border-radius:10px; padding:9px 13px; min-height:42px; }
.live-class :is(button,select) { cursor:pointer; }
.live-class button:hover,.live-class button[aria-pressed=true] { background:#8299ff22; border-color:#a4b6ff; }
.live-class button.primary { background:#b5c5ff; color:#101932; font-weight:700; }
.live-class button.primary:hover { background:#d0dbff; }
.live-class :disabled { opacity:.6; cursor:default; }
.live-class :focus-visible { outline:2px solid var(--mint); outline-offset:2px; }
.live-class option { color:#fff; background:#141b30; }
.live-class select { text-overflow:ellipsis; }
.live-class input::placeholder { color:var(--dim); }
.error,.notice { margin:12px 0; padding:10px 14px; border-radius:10px; background:#f8717119; color:#fecaca; }
.notice { color:var(--mint); background:#34d39913; }
.hint { margin-top:12px; font-size:.79rem; }
fieldset { border:0; display:grid; gap:15px; margin:0; padding:0; }
fieldset > label { display:grid; gap:6px; }
.actions input { flex:1 1 200px; }
.choices { max-height:min(45vh,420px); overflow:auto; border-block:1px solid var(--line); }
.choices p { padding:20px; text-align:center; }
.sync.good:before { content:''; display:inline-block; width:7px; height:7px; background:var(--mint); border-radius:50%; margin-right:6px; }
.counts { display:grid; grid-template-columns:repeat(5,1fr); gap:8px; margin:20px 0; }
.counts button { text-align:left; color:var(--dim); font-size:.8rem; }
.counts b { color:var(--app-text,#fff); font-size:1.45rem; display:block; }
.counts button:nth-child(2) b,.badge.live { color:var(--mint); }
.counts button:nth-child(3) b,.badge.away { color:#ffce86; }
.counts button:nth-child(4) b,.badge.submitted { color:#b7c6ff; }
.legend { gap:9px 18px; margin-bottom:14px; }
.legend span { gap:6px; }
article { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(290px,1.6fr); gap:14px; padding:18px 0; border-top:1px solid var(--line); align-items:center; }
.detail { margin-top:6px; }
.badge { padding:2px 8px; border:1px solid currentColor; font-size:.7rem; border-radius:16px; color:var(--dim); }
.topic { margin-top:5px; }
.topic b { color:#c0ccff; margin-right:4px; }
.track { margin-top:7px; display:flex; gap:3px; }
i { background:#ffffff13; display:block; width:12px; height:12px; border-radius:3px; }
.live-class .track button { flex:1; min-width:0; min-height:32px; padding:0; background:#ffffff13; font-size:clamp(.56rem,1.55cqw,.7rem); border-radius:4px; border:0; }
.live-class .track button.done { background:var(--mint); color:#082a25; }
.live-class .track button.skipped { background:#ffcf89; color:#3e2407; }
.live-class .track button.current,.live-class .track button:hover { outline:2px solid #bbcbff; }
.overview { display:flex; flex-wrap:wrap; gap:8px 18px; color:#bfd1ff; font-size:.85rem; margin-bottom:14px; }
.attention { margin-bottom:14px; padding:12px; border-radius:12px; background:#ffbf6012; border:1px solid #ffce8655; }
.attention h2 { color:#ffce86; font-size:1rem; }
.attention .line,.inspect { margin-top:8px; }
.attention .line { gap:6px; }
.live-class .attention button,.live-class .inspect button { padding:6px 10px; font-size:.81rem; min-height:36px; }
i.done { background:var(--mint); color:#082a25; }
i.current { outline:2px solid #bbcbff; outline-offset:0; }
@container (max-width:740px) {
    article { grid-template-columns:1fr 1fr; }
    article > :nth-child(3) { grid-column:1/-1; }
    .counts { gap:4px; }
    .counts button { font-size:clamp(.61rem,2.6cqw,.8rem); padding:8px 0; text-align:center; }
    .counts b { font-size:1.15rem; }
    .track { gap:2px; }
    .track i { font-size:clamp(.56rem,2.7cqw,.7rem); }
    .actions { width:100%; }
    .actions select { flex:1; }
}
@container (max-width:380px) {
    .live-class :is(button,input,select) { padding-inline:8px; font-size:.8rem; }
    .live-class .counts button { padding-inline:0; font-size:.59rem; }
    .legend { gap:6px; font-size:.68rem; }
    .actions { gap:6px; }
    .track i { font-size:.55rem; }
}

.class-header { padding:18px 20px; border:1px solid #899bd32e; border-radius:16px; background:linear-gradient(115deg,#718bdb22,#53bca80d 70%),var(--app-glass); }
.workspace { display:grid; grid-template-columns:minmax(190px,245px) minmax(0,1fr); gap:16px; align-items:start; margin-top:16px; }
.group-nav { padding:12px; border:1px solid var(--line); border-radius:16px; background:#6c82b70d; display:grid; gap:10px; }
.nav-title { padding:4px 5px; }
.nav-title small { background:#8ea7f323; color:#bfcfff; border-radius:8px; padding:3px 8px; }
.group-list { display:grid; gap:6px; max-height:55vh; overflow:auto; }
.group-list p { padding:10px; }
.live-class .group-link { display:flex; align-items:center; gap:10px; width:100%; text-align:left; border-color:transparent; background:transparent; padding:10px; }
.group-link > span:nth-child(2) { flex:1; }
.group-link small { display:block; margin-top:3px; }
.group-icon { display:grid; place-items:center; width:34px; height:34px; border-radius:10px; background:#8ea7f31c; color:#bfcfff; flex:none; }
.group-icon svg { width:18px; }
.group-link[aria-current=true] { background:#7894db24; border-color:#9bb3f360; box-shadow:inset 3px 0 #9bb3f3; }
.chevron { font-size:1.2rem; color:#a6b9e9; }
.group-content .panel { margin:0; }
.group-heading { padding-bottom:12px; border-bottom:1px solid var(--line); margin-bottom:10px; }
.group-heading h2 { font-size:1.3rem; }
.live-class .manage,.live-class .member-tabs button[aria-pressed=true] { background:#5fc5af18; color:#a5e6d6; border-color:#5fc5af55; }
.live-class .danger { color:#f2aeb2; border-color:#d7788144; background:#d778810e; }
.delete-confirm { border:1px solid #d7788155; background:#d7788114; padding:12px; border-radius:12px; margin:12px 0; display:grid; gap:10px; }
.name-field { max-width:520px; }
.member-tabs { display:flex; gap:8px; flex-wrap:wrap; }
.member-tabs small { padding-left:6px; }
.choices { max-height:min(48vh,460px); border:1px solid var(--line); border-radius:12px; }
.student-choice { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:10px 12px; border-bottom:1px solid var(--line); }
.student-choice:last-child { border-bottom:0; }
.student-choice:nth-child(even) { background:#8198b908; }
.student-info { display:grid; gap:4px; }
.live-class .member-action { min-width:88px; min-height:36px; flex:none; color:#a5e6d6; background:#5fc5af10; border-color:#5fc5af33; }
.live-class .member-action.chosen { color:#e8b5bd; background:#d778810c; border-color:#d7788135; }
.editor-footer { padding-top:8px; }
.empty button { margin-top:16px; }
.counts button:nth-child(1) { background:#8ea7f310; }
.counts button:nth-child(2) { background:#5fc5af12; }
.counts button:nth-child(3) { background:#ffce8610; }
.counts button:nth-child(4) { background:#b7c6ff10; }
@container (max-width:920px) {
    .workspace { grid-template-columns:1fr; }
    .group-list { grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); max-height:220px; }
    .group-heading .actions { width:auto; }
}
@container (max-width:420px) {
    .class-header { padding:13px; }
    .group-list { grid-template-columns:1fr 1fr; }
    .group-icon { display:none; }
    .member-tabs { gap:5px; }
    .student-choice { padding:9px 8px; }
    .student-info small { font-size:.68rem; }
}
</style>
