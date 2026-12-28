<template>
    <div v-if="!active || classroom?.grouped" class="student-help" :data-live="isPaired()">
        <div class="help-row">
            <button v-if="active && (raisedQuestion || !live)" type="button" :disabled="busy"
                :aria-pressed="!!raisedQuestion" @click="hand">
                {{ raisedQuestion ? 'Cancel help request' : 'Raise hand' }}
            </button>
            <button v-if="live" type="button" class="invite" :disabled="busy" @click="enter(live)">
                {{ live.state === 'joined' ? 'Return to board' : 'Join tutor' }}
            </button>
            <button v-if="!active || hasFeedback" type="button" class="feedback" :aria-expanded="showHistory"
                @click="showHistory ? showHistory = false : history(1)">Feedback</button>
            <small v-if="raisedQuestion" role="status">Hand raised for Q{{ raisedQuestion }}</small>
            <small v-else-if="active && !live" class="visibility-note">Your class tutor can see your progress.</small>
        </div>
        <p v-if="error" role="alert">{{ error }}</p>
        <div v-if="showHistory" class="inbox">
            <p v-if="!items.length">No feedback yet.</p>
            <button type="button" v-for="item in items" :key="item.id" @click="open(item)">
                <strong>Question {{ item.number }}</strong>
                <small>{{ item.type === 'paper' ? 'Paper' : 'Practice' }} · {{ item.created_at.slice(0,16) }}</small>
            </button>
            <div class="help-row">
                <button v-if="page > 1" type="button" @click="history(page - 1)">Previous</button>
                <button v-if="more" type="button" @click="history(page + 1)">Next</button>
            </div>
        </div>
        <Teleport to="body">
            <dialog ref="prompt" class="help-invite" aria-labelledby="invite-title" @cancel.prevent="later">
                <template v-if="invitation">
                    <h2 id="invite-title">Your tutor is ready</h2>
                    <p>Join your tutor on Question {{ invitation.number }}. Your answer stays the same.</p>
                    <p v-if="error" role="alert">{{ error }}</p>
                    <div class="help-row">
                        <button type="button" :disabled="busy" @click="later">Later</button>
                        <button type="button" class="invite" :disabled="busy" @click="enter(invitation)">{{ busy ? 'Joining…' : 'Join now' }}</button>
                    </div>
                </template>
            </dialog>
        </Teleport>
        <ExplanationRoom v-if="room" :key="room.view" v-bind="room" @close="finish" />
    </div>
</template>

<script setup>
import { computed, defineAsyncComponent, ref, watch } from 'vue';
import api from '../../api';
import { isPaired, sendClassPreview } from '../../composables/classroomRealtime';
const ExplanationRoom = defineAsyncComponent(() => import('./ExplanationRoom.vue'));
const props = defineProps({ type:String, attempt:String, number:Number, active:Boolean, classroom:Object });
const room = ref(null), error = ref(''), busy = ref(false), handState = ref(null);
const showHistory = ref(false), items = ref([]), page = ref(1), more = ref(false);
const prompt = ref(null), postponed = ref(new Set()), finished = ref(new Set());
const records = computed(() => props.classroom?.items || []);
const raisedQuestion = computed(() => {
    if (handState.value?.raised) return handState.value.number;
    return records.value.find(i => i.requested && i.number !== handState.value?.number)?.number;
});
const hasFeedback = computed(() => records.value.some(i => i.state === 'saved' || finished.value.has(i.id)));
const activeBoards = computed(() => records.value.filter(i => i.id && i.state !== 'saved' && !finished.value.has(i.id)).reverse());
const live = computed(() => activeBoards.value[0]);
const invitation = computed(() => !props.active || room.value ? null :
    activeBoards.value.find(i => i.state === 'invited' && !postponed.value.has(i.id)));
const endpoint = number => '/test-papers/classroom/' + props.type + '/' + props.attempt + '/' + number;
watch(records, () => { handState.value = null; });
watch([prompt, () => invitation.value?.id], ([dialog, id]) => {
    if (!dialog) return;
    if (id && !dialog.open) {
        error.value = '';
        dialog.showModal();
    } else if (!id && dialog.open) dialog.close();
}, { flush:'post' });
function later() {
    if (invitation.value && !busy.value) postponed.value.add(invitation.value.id);
}
async function enter(item) {
    if (busy.value) return;
    if (item.state === 'joined') return open(item);
    busy.value = true;
    error.value = '';
    try {
        const {data} = await api.post(endpoint(item.number), {action:'join', board:item.id}, {background:true, params:{view:item.id}});
        postponed.value.add(item.id);
        open(item, data);
    } catch (e) {
        if (e.response?.status === 409) {
            const { data } = await api.get(endpoint(item.number), {params:{view:item.id}, background:true}).catch(() => ({}));
            if (data?.board?.state === 'joined') return open(item);
            if (data?.board?.state === 'saved') finished.value.add(item.id);
        }
        error.value = 'Could not join. Try again or ask your tutor to invite you again.';
    } finally { busy.value = false; }
}
async function hand() {
    if (busy.value) return;
    const number = raisedQuestion.value || props.number;
    const event = {kind:'hand', attempt:props.attempt, question:number, raised:!raisedQuestion.value};
    sendClassPreview(event);
    busy.value = true;
    error.value = '';
    try {
        const { data } = await api.post(endpoint(number), { action: event.raised ? 'raise' : 'lower' }, { background:true });
        handState.value = {number, raised: data.requested};
    } catch {
        sendClassPreview({...event, raised:!event.raised});
        error.value = 'Could not update your hand. Please try again.';
    }
    finally { busy.value = false; }
}
async function history(target) {
    error.value = '';
    try {
        const { data } = await api.get('/test-papers/classroom/history', { params:{ attempt:props.attempt, page:target } });
        items.value = data.items;
        more.value = data.more;
        page.value = target;
        showHistory.value = true;
    } catch { error.value = 'Could not load saved explanations.'; }
}
function open(item, initial = null) {
    showHistory.value = false;
    room.value = { type:item.type || props.type, attempt:item.attempt || props.attempt, number:item.number, view:item.id, initial };
}
function finish(state) {
    if (state === 'saved') finished.value.add(room.value.view);
    room.value = null;
}
</script>

<style scoped>
.student-help { margin:8px 0 0; }
.help-row { display:flex; align-items:center; flex-wrap:wrap; gap:5px 8px; }
.student-help button,.help-invite button { padding:7px 12px; background:var(--app-raised,#202e4f); border:1px solid var(--app-border,#8096d6); color:var(--app-text,#eef3ff); border-radius:9px; font-size:.84rem; font-weight:650; cursor:pointer; min-height:44px; }
.student-help .feedback { background:transparent; color:var(--app-text,#eef3ff); }
.visibility-note,.student-help small { font-size:.74rem; color:var(--app-muted,#a5b3cd); line-height:1.3; }
.visibility-note { flex:1 1 120px; min-width:0; }
.student-help button[aria-pressed=true] { background:#ffe1a9; color:#472803; }
.student-help .invite,.help-invite .invite { background:#80e8ce; color:#102b28; font-weight:700; border-color:transparent; }
.student-help [role=alert],.help-invite [role=alert] { color:#ffb9ba; }
.inbox { display:grid; gap:6px; max-height:280px; overflow:auto; }
.inbox button { display:flex; justify-content:space-between; gap:6px; flex-wrap:wrap; align-items:center; }
.inbox strong { color:inherit; }
.help-invite { margin:auto; padding:22px; border-radius:18px; width:min(360px,92vw); box-sizing:border-box; color:#f3f6ff; background:#14233d; border:1px solid #54728f; }
.help-invite::backdrop { background:#03091bbc; }
.help-invite h2 { color:inherit; font:700 1.22rem/1.4 system-ui,sans-serif; margin:0; }
.help-invite p { margin:8px 0 18px; color:#cbd8ee; font:15px/1.5 system-ui,sans-serif; }
.help-invite .help-row { justify-content:flex-end; margin:0; }
</style>
