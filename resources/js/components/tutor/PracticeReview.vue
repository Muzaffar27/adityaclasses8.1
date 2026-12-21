<template>
    <section aria-label="Generated topic">
        <button type="button" :disabled="saving" @click="$emit('back')">Back to topics</button>
        <h3>{{ topic.course }} · {{ topic.topic }}</h3>
        <p v-if="loading" role="status">Loading questions…</p>
        <p v-if="error" role="alert">{{ error }} <button type="button" @click="load">Retry</button></p>
        <template v-if="!loading && row">
            <nav aria-label="Generated questions">
                <button type="button" :disabled="saving || !index" @click="index--">Previous</button>
                <span>{{ index + 1 }} of {{ rows.length }}</span>
                <button type="button" :disabled="saving || index + 1 === rows.length" @click="index++">Next</button>
            </nav>
            <article :key="row.id">
                <strong>Generated · {{ row.snapshot.auto_approved ? 'Auto-approved' : row.status === 'approved' ? 'Approved' : 'Pending' }}</strong>
                <p>Lesson · {{ topic.lessons[row.snapshot.lesson] }}</p>
                <StructuredQuestion :content="row.snapshot.content" />
                <h4>Answer · <AnswerMathText :text="String(row.snapshot.answer)" /></h4>
                <details><summary>Working</summary><p v-for="(step,j) in practiceWorking(row.snapshot.content, row.snapshot.working)" :key="j"><AnswerMathText :text="step" /></p></details>
                <p v-if="row.validation" :role="row.validation.status === 'invalid' ? 'alert' : 'status'">{{ row.validation.reason }}</p>
                <div v-if="row.status === 'pending'" class="actions">
                    <button type="button" class="approve" :disabled="saving || row.validation?.status === 'invalid'" @click="decide('approved')">Approve question and answer</button>
                    <button type="button" :disabled="saving" @click="decide('rejected')">Reject</button>
                </div>
            </article>
            <p role="status">{{ saving ? 'Saving…' : pending.length + ' pending in this topic' }}</p>
            <button v-if="bulkEligible.length > 1" type="button" :disabled="saving" @click="confirmAll = !confirmAll">Approve validated pending ({{ bulkEligible.length }})</button>
            <button v-if="confirmAll" type="button" :disabled="saving" @click="decide('approved', bulkEligible)">Confirm {{ bulkEligible.length }} questions and answers</button>
        </template>
        <p v-else-if="!loading && !error" role="status">No generated questions are available for this topic.</p>
    </section>
</template>
<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../api';
import StructuredQuestion from '../common/StructuredQuestion.vue';
import AnswerMathText from '../common/AnswerMathText.vue';
import { practiceWorking } from '../../utils/mathPresentation.mjs';

const props = defineProps({ topic: { type: Object, required: true } });
const emit = defineEmits(['back', 'changed']);
const rows = ref([]), index = ref(0), loading = ref(false), saving = ref(false), error = ref('');
const confirmAll = ref(false);
const pending = computed(() => rows.value.filter(r => r.status === 'pending'));
const bulkEligible = computed(() => pending.value.filter(r => ['verified', 'option_consistent', 'source_validated'].includes(r.validation?.status)));
const row = computed(() => rows.value[index.value]);
const url = '/admin/generation-report/' + props.topic.id;

async function load() {
    loading.value = true;
    error.value = '';
    confirmAll.value = false;
    try {
        const { data } = await api.get(url, { timeout: 60000, background: true });
        rows.value = data.rows.filter(r => r.snapshot.topic === props.topic.topic);
        index.value = Math.max(0, rows.value.findIndex(r => r.status === 'pending'));
    } catch { error.value = 'Could not load these questions.'; }
    finally { loading.value = false; }
}
async function decide(decision, selection = [row.value]) {
    saving.value = true;
    confirmAll.value = false;
    error.value = '';
    try {
        await api.post(url, { ids: selection.map(r => r.id), decision }, { timeout: 60000, background: true });
        if (decision === 'rejected') await load();
        else {
            selection.forEach(r => { r.status = 'approved'; });
            if (pending.value.length) index.value = rows.value.indexOf(pending.value[0]);
        }
        emit('changed');
    } catch { error.value = 'Review could not be confirmed. Retry to refresh the list.'; }
    finally { saving.value = false; }
}
onMounted(load);
</script>
<style scoped>
section{min-width:0;overflow-wrap:anywhere}
h3,h4,strong{font-weight:700;color:var(--app-text);margin:12px 0}
strong{color:#fb923c;display:block}
nav,.actions{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px}
article{margin:12px 0;padding:10px 16px;border-radius:12px;border-inline-start:3px solid #fb923c;background:var(--app-panel);color:#f8fafc}
button,summary{cursor:pointer;min-height:44px;padding:10px}
button{font:inherit;font-size:.875rem;color:var(--app-text);border-radius:9px;background:var(--app-inset);border:1px solid var(--app-border);max-width:100%}
button:disabled{opacity:.5;cursor:default}.approve{background:#9a4313;color:white}
p{margin:10px 0}
</style>
