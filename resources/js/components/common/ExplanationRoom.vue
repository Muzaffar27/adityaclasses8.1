<template>
    <Teleport to="body">
        <dialog ref="dialog" class="explain" aria-labelledby="room-heading" @cancel.prevent="close">
            <header ref="roomHeader">
                <div>
                    <small>{{ group ? student : 'Tutor' }} · Question {{ number }}<template v-if="joined"> · {{ dirty ? 'Saving marks…' : connected ? 'Live' : 'Periodic sync' }}</template></small>
                    <h2 id="room-heading">{{ noteOnly ? 'Tutor feedback' : data?.topic || 'Question working' }}</h2>
                </div>
                <button type="button" :disabled="busy" @click="close">Close</button>
                <div v-if="canMark && editing && (own.length || note.trim())" class="quick-send">
                    <button class="accent" :disabled="busy" @click="share('send')">Send feedback</button>
                </div>
            </header>
            <div class="room-body">
                <p v-if="error" role="alert">{{ error }}
                    <button v-if="editing" :disabled="busy" @click="refreshCopy">Refresh copy and keep marks</button>
                    <button v-else @click="sync()">Retry</button>
                </p>
                <p v-if="!data && !error">Loading saved working…</p>
                <template v-if="data">
                    <div v-if="!noteOnly" class="prompt">
                        <StructuredQuestion :content="data.content" />
                        <div v-for="url in data.diagrams" :key="url">
                            <img v-if="images[url]" :src="images[url]" alt="Question diagram" />
                            <button v-else @click="loadDiagram(url)">Load diagram</button>
                        </div>
                    </div>
                    <div v-if="!noteOnly && base.answer" class="answer">
                        <strong>Student answer</strong>
                        <MathsEntryField :model-value="base.answer" label="Saved final answer" :maximum="1000" read-only />
                    </div>
                    <template v-if="group && !board">
                        <div class="row">
                            <button v-if="openBoard" class="accent" @click="choose(openBoard.id)">Return to live help</button>
                            <template v-else-if="data.active">
                                <button class="accent" :disabled="busy" @click="share('invite')">Start live help</button>
                                <button v-if="!noteOpen" @click="noteOpen = true">Add note</button>
                                <button v-if="editing" :disabled="busy" @click="discard">Discard</button>
                                <button v-else-if="data.requested" :disabled="busy" @click="action('resolve')">Lower hand</button>
                            </template>
                        </div>
                        <textarea v-if="noteOpen" v-model="note" :disabled="busy" maxlength="2000" placeholder="Write a hint…" aria-label="Tutor note" @input="beginCopy" />
                        <small v-if="canMark">{{ editing ? 'Only you can see these marks until you share.' : 'Draw directly below or start live help. The original stays unchanged.' }}</small>
                    </template>
                    <template v-else-if="board">
                        <p v-if="board.note" class="note">{{ board.note }}</p>
                        <div class="row state" role="status">
                            <strong>{{ !data.active || board.state === 'saved' ? 'Saved feedback' : joined ? 'Live together' : group ? 'Invitation sent · Waiting for student' : 'Your tutor is ready' }}</strong>
                            <button v-if="!group && data.active && board.state === 'invited'" class="accent" :disabled="busy" @click="action('join')">Join now</button>
                            <button v-if="data.active && board.state !== 'saved'" :disabled="busy || dirty" @click="action('end')">
                                {{ joined ? 'Finish & save' : group ? 'Cancel invite' : 'Decline' }}
                            </button>
                            <button v-else-if="group" @click="choose(0)">Back to working</button>
                        </div>
                        <small v-if="joined">{{ dirty ? (error ? 'Marks not saved' : 'Saving…') : group ? 'Your student draws in blue.' : 'Draw in blue to show your tutor.' }}</small>
                    </template>
                    <div v-if="editable && showPad" class="row pens">
                        <button v-for="tool in tools" :key="tool" :aria-pressed="pen === tool" :class="tool"
                            @pointerup="selectTouchTool($event, tool)" @click="pen = tool">
                            {{ tool === 'erase' ? 'Eraser' : tool }}
                        </button>
                        <button :disabled="!own.length" @click="change(own.slice(0,-1))">Undo</button>
                    </div>
                    <HandwritingPad v-if="showPad" :model-value="base.working_ink" :legacy-working="base.working" available read-only label="Student working">
                        <template #overlay="{page}">
                            <ExplanationLayer :key="page" :page="page" :own="own" :other="preview || other" :editable="editable"
                                :pen="pen" @preview="stream" @change="change" />
                        </template>
                    </HandwritingPad>
                    <button v-else-if="noteOpen && !noteOnly" class="show-working" type="button" @click="showNoteWorking = true">Show working</button>
                    <details v-if="group && !editing && !joined">
                        <summary>Question details{{ data.boards.length ? ' & history' : '' }}</summary>
                        <p>{{ duration(data.seconds) }} on this question · {{ data.visits }} {{ data.visits === 1 ? 'visit' : 'visits' }}</p>
                        <div class="row">
                            <button v-for="entry in data.boards" :key="entry.id" :disabled="busy || entry.id === selected"
                                @click="choose(entry.id)">{{ entry.state === 'saved' ? 'Feedback' : 'Live' }} · {{ entry.created_at }}</button>
                        </div>
                    </details>
                </template>
            </div>
        </dialog>
    </Teleport>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import api from '../../api';
import HandwritingPad from './HandwritingPad.vue';
import StructuredQuestion from './StructuredQuestion.vue';
import MathsEntryField from './MathsEntryField.vue';
import ExplanationLayer from './ExplanationLayer.vue';
import { useLiveInk, onClassEvent } from '../../composables/classroomRealtime';
import { syncDelay } from '../../composables/classroomSocket';

const props = defineProps({ group:Number, student:String, attempt:String, type:String, number:Number, view:Number, initial:Object });
const emit = defineEmits(['close']);
const endpoint = '/test-papers/classroom/' + props.type + '/' + props.attempt + '/' + props.number;
const dialog = ref(null), roomHeader = ref(null), data = ref(null), error = ref(''), busy = ref(false), images = ref({});
let headerSize;
const selected = ref(props.view || 0), editing = ref(false), copy = ref(null), note = ref('');
const own = ref([]), dirty = ref(false), pen = ref(props.group ? 'red' : 'blue');
const tools = props.group ? ['red','green','highlight','erase'] : ['blue','erase'];
function selectTouchTool(event, tool) {
    if (event.pointerType === 'touch' && event.isPrimary) pen.value = tool;
}
const side = props.group ? 'tutor' : 'student';
const board = computed(() => selected.value && data.value?.board?.id === selected.value ? data.value.board : null);
const openBoard = computed(() => data.value?.boards.find(b => b.state !== 'saved'));
const joined = computed(() => data.value?.active && board.value?.state === 'joined');
const noteOpen = ref(false);
const showNoteWorking = ref(false);
const noteOnly = computed(() => !props.group && board.value?.state === 'saved' && !!board.value.note?.trim()
    && !board.value.tutor_ink?.length && !board.value.student_ink?.length);
const showPad = computed(() => !noteOnly.value && (!noteOpen.value || showNoteWorking.value || own.value.length > 0));
const canMark = computed(() => !!props.group && data.value?.active && !selected.value && !openBoard.value);
const editable = computed(() => (canMark.value && !busy.value) || joined.value);
const observing = computed(() => !editing.value && !board.value);
const base = computed(() => copy.value?.draft || board.value?.snapshot || data.value.draft);
const other = computed(() => board.value?.[props.group ? 'student_ink' : 'tutor_ink'] || []);
const { preview, stream, commit, connected } = useLiveInk(board, joined, own, other);
onClassEvent('state', event => {
    if (event.student && event.student !== data.value?.student_id) return;
    if (!event.endpoint || event.endpoint === endpoint) sync();
});
onClassEvent('progress', event => {
    if (event.saved && observing.value && !reading && (!event.student || event.student === data.value?.student_id)) sync();
});
const duration = seconds => Math.floor(seconds/60) + 'm ' + seconds%60 + 's';
let timer, stopped = false, serial = 0, loaded = false, revision = 0, changes = 0, lastWrite = 0, reading = false;
async function loadDiagram(url) {
    try {
        const file = await api.get(url,{ responseType:'blob', background:true });
        if (!stopped && !images.value[url]) images.value[url] = URL.createObjectURL(file.data);
    } catch { error.value = 'Could not load the diagram.'; }
}
function accept(next, reset = false) {
    if (next.unchanged) return;
    data.value = next;
    if (!loaded) {
        loaded = true;
        if (!selected.value && next.board?.state && next.board.state !== 'saved') selected.value = next.board.id;
        if (!noteOnly.value) for (const url of next.diagrams || []) loadDiagram(url);
    }
    if (reset || (!dirty.value && !editing.value)) {
        own.value = board.value?.[side + '_ink'] || [];
        revision = board.value?.[side + '_revision'] || 0;
    }
    if (dirty.value && !joined.value) error.value = 'This board closed. Your last marks have not been shared.';
}
function schedule() {
    clearTimeout(timer);
    if (!stopped && !editing.value && (!data.value || observing.value || (data.value.active && board.value?.state !== 'saved'))) {
        // Combine rapid strokes into one write, leaving room for other requests under the API rate limit.
        const delay = dirty.value && joined.value ? Math.max(500, lastWrite + 2500 - Date.now())
            : joined.value && connected.value ? 6500 : 3000;
        timer = setTimeout(sync, delay);
    }
}
async function sync(force = false) {
    if (stopped || busy.value || editing.value) return;
    if (dirty.value && joined.value) return action('draw');
    if (document.hidden) return schedule();
    if (syncDelay()) { clearTimeout(timer); timer = setTimeout(sync, syncDelay()); return; }
    const token = ++serial;
    reading = true;
    try {
        const response = await api.get(endpoint, { background:true, params:{
            group:props.group, view:selected.value || undefined, known:force ? undefined : data.value?.version,
        }});
        if (token !== serial || stopped) return;
        error.value = '';
        accept(response.data);
    } catch (e) {
        syncDelay(e);
        if (token === serial) error.value = e.response?.status === 404 ? 'Question access is no longer available.' : 'Updates paused. Retrying automatically.';
    } finally { if (token === serial) { reading = false; schedule(); } }
}
async function action(action) {
    if (busy.value) return;
    clearTimeout(timer);
    ++serial;
    reading = false;
    busy.value = true;
    error.value = '';
    const saved = changes;
    if (action === 'draw') lastWrite = Date.now();
    const creating = ['invite','send'].includes(action);
    const payload = { action, board:board.value?.id, revision };
    if (creating || action === 'draw') payload.ink = own.value;
    if (creating) Object.assign(payload, { note:note.value, draft_hash:copy.value.draft_hash });
    try {
        const {data:next} = await api.post(endpoint, payload, { background:true, params:{group:props.group,view:selected.value || undefined} });
        if (stopped) return;
        if (creating) {
            editing.value = false;
            copy.value = null;
            note.value = '';
            noteOpen.value = false;
            showNoteWorking.value = false;
            selected.value = next.board.id;
        }
        if (action === 'draw') {
            revision = next.board[side + '_revision'];
            dirty.value = saved !== changes;
        }
        accept(next, creating);
    } catch (e) {
        error.value = Object.values(e.response?.data?.errors || {}).flat()[0] || e.response?.data?.message || 'Save failed. Your marks are still here.';
        if (e.response?.status === 409 && action === 'draw') return;
    } finally {
        busy.value = false;
        if (!error.value || action !== 'draw') schedule();
    }
}
function choose(id) {
    if (busy.value || dirty.value) return;
    selected.value = id;
    own.value = [];
    sync(true);
}
async function refreshCopy() {
    if (busy.value) return;
    busy.value = true;
    try {
        const { data:next } = await api.get(endpoint, { background:true, params:{ group:props.group } });
        data.value = copy.value = next;
        error.value = '';
    } catch { error.value = 'Unable to load the latest working.'; }
    finally { busy.value = false; }
}
function beginCopy() {
    if (!canMark.value || editing.value) return;
    clearTimeout(timer);
    ++serial;
    copy.value = data.value;
    editing.value = true;
}
function share(kind) {
    beginCopy();
    if (copy.value) action(kind);
}
function discard() {
    editing.value = false;
    copy.value = null;
    note.value = '';
    noteOpen.value = false;
    showNoteWorking.value = false;
    own.value = [];
    error.value = '';
    sync();
}
function change(ink) {
    if (ink.length > 250 || ink.reduce((n, s) => n + s.points.length, 0) > 6000) {
        commit?.(own.value);
        error.value = 'Board full. Undo a stroke or finish this explanation.';
        return;
    }
    beginCopy();
    commit?.(ink);
    own.value = ink;
    changes++;
    if (joined.value && !dirty.value) {
        dirty.value = true;
        if (!busy.value) schedule();
    }
}
async function close() {
    if (busy.value) return;
    if (dirty.value && joined.value) await action('draw');
    if ((dirty.value || (editing.value && (note.value || own.value.length))) && !window.confirm('Discard unsaved marks and notes?')) return;
    emit('close', board.value?.state);
}
function warnUnsaved(event) {
    if (!dirty.value) return;
    event.preventDefault();
    event.returnValue = '';
}
function visibilityChanged() {
    if (document.hidden && joined.value && dirty.value && !busy.value) action('draw');
    else if (!document.hidden && !dirty.value) sync();
}
onMounted(() => {
    window.addEventListener('beforeunload', warnUnsaved);
    document.addEventListener('visibilitychange', visibilityChanged);
    dialog.value.showModal();
    headerSize = new ResizeObserver(() => {
        dialog.value?.style.setProperty('--board-header-height', roomHeader.value.getBoundingClientRect().height + 'px');
    });
    headerSize.observe(roomHeader.value);
    if (props.initial?.board?.id && props.initial.board.id === props.view) {
        accept(props.initial, true);
        schedule();
    } else sync();
});
onBeforeUnmount(() => {
    headerSize?.disconnect();
    window.removeEventListener('beforeunload', warnUnsaved);
    document.removeEventListener('visibilitychange', visibilityChanged);
    stopped = true;
    clearTimeout(timer);
    dialog.value?.close();
    Object.values(images.value).forEach(url => URL.revokeObjectURL(url));
});
</script>

<style scoped>
.explain { width:min(800px,96vw); max-height:94dvh; margin:auto; padding:0; background:#111d34; color:#f2f6ff; border:1px solid #465879; border-radius:18px; font:15px/1.5 system-ui,sans-serif; overscroll-behavior:contain; }
.explain::backdrop { background:#02091ac9; }
header,.row,.answer { display:flex; align-items:center; flex-wrap:wrap; gap:8px; }
header { justify-content:space-between; position:sticky; top:0; background:#162644; padding:12px 18px; z-index:10; }
header div { flex:1; min-width:0; overflow-wrap:anywhere; }
header .quick-send { flex:0 0 auto; order:-1; }
header .quick-send button { font-size:14px; }
summary { color:#c5d2f8; cursor:pointer; padding:8px 0; }
.state { justify-content:space-between; }
.state strong { color:#8ce3cc; }
@media(max-width:500px) {
    header { padding:8px; gap:5px; }
    header .quick-send { order:1; }
    header .quick-send button,header button { padding:6px 8px; font-size:13px; }
    header h2 { font-size:.94rem; }
}
h2 { margin:0; font-size:1.12rem; color:inherit; font-weight:700; }
small,p { color:#bdd0ef; margin:0; }
.room-body { padding:14px; display:grid; gap:12px; grid-template-columns:minmax(0,1fr); }
.prompt,.note { padding:12px; background:#203452; border-radius:10px; overflow-wrap:anywhere; white-space:pre-wrap; }
.prompt img { max-width:100%; background:white; }
.show-working { justify-self:start; }
.explain strong { color:inherit; }
.explain button,.explain select,textarea { cursor:pointer; font:inherit; padding:8px 12px; color:inherit; background:#233754; border-radius:10px; border:1px solid #52698f; min-height:40px; max-width:100%; }
textarea { width:100%; min-height:78px; box-sizing:border-box; cursor:text; }
textarea::placeholder { color:#c3cfe1; }
.explain button:hover,.explain button[aria-pressed=true] { border-color:#82e9cd; background:#26505b; }
.explain button:disabled { opacity:.55; }
.explain button.accent { background:#8ce3cc; color:#0b2632; font-weight:650; }
.pens { position:sticky; top:var(--board-header-height,79px); background:#111d34; z-index:6; padding:5px 0; }
.pens button { text-transform:capitalize; font-size:13px; padding:7px; touch-action:manipulation; }
.pens button:is(.red,.green,.highlight,.blue)::before { content:''; display:inline-block; width:10px; height:10px; border-radius:50%; margin-right:6px; background:var(--ink); }
.red { --ink:#ff6273; }.green { --ink:#47d59d; }.blue { --ink:#55aaff; }.highlight { --ink:#ffe375; }
[role=alert] { color:#ffbfab; }
.answer :deep(.maths-entry) { max-width:100%; }
</style>
