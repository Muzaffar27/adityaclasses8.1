<template>
    <section class="answer-editor" :class="{ 'inline-review': inlineReview }">
        <button v-if="!inlineReview" type="button" class="show-answer" :aria-expanded="open" @click="toggleAnswer">{{ open ? 'Hide answer' : 'Show answer' }}</button>
        <div v-show="open" class="answer-body">
            <p v-if="busy === 'load' || busy === 'generate' || busy === 'ai'" role="status">{{ busy === 'load' ? 'Checking for an answer…' : busy === 'ai' ? 'Preparing an AI draft…' : 'Preparing a maths draft…' }}</p>
            <p v-if="error" class="answer-error" role="alert">{{ error }}</p>
            <p v-if="message" role="status">{{ message }}</p>
            <div v-if="currentKey" class="answer-preview">
                <div class="preview-heading">
                    <strong>{{ currentKey.status === 'approved' ? 'Approved answer' : currentKey.generator?.startsWith('workers-ai-') ? 'AI draft · awaiting tutor approval' : 'Awaiting tutor approval' }}</strong>
                    <span v-if="currentKey.answer.marks" class="answer-hint">Marks · {{ currentKey.answer.marks }}</span>
                </div>
                <ul class="answer-working" aria-label="Working">
                    <li v-for="(step, index) in workingSteps" :key="index">
                        <template v-if="step.calculations">
                            <p class="working-action">{{ step.text }}</p>
                            <div class="working-calculation">
                                <p v-for="(line, lineIndex) in step.calculations" :key="lineIndex">
                                    <span v-if="lineIndex" class="working-result-arrow" aria-label="So">⇒ </span><AnswerMathText :text="line" />
                                </p>
                            </div>
                        </template>
                        <AnswerMathText v-else :text="step.text" />
                    </li>
                </ul>
                <div class="final-answer-box" role="group" aria-label="Final answer">
                    <strong>Final answer</strong>
                    <p class="final-answer"><AnswerMathText :text="currentKey.answer.final_answer" /></p>
                    <p v-if="currentKey.answer.unit" class="answer-hint">Unit · {{ currentKey.answer.unit }}</p>
                </div>
            </div>
            <div class="answer-actions">
                <button v-if="error && !busy && !questionHash" type="button" @click="loadAnswer">Retry loading answer</button>
                <button v-if="aiEligible && !currentKey && !dirty" type="button" :disabled="!!busy" @click="requestAiDraft">Draft with AI</button>
                <button v-if="error && questionHash && !currentKey && !dirty && !busy && !aiAvailable" type="button" @click="generate">Retry maths draft</button>
                <button v-if="questionHash && (editOpen || !busy)" type="button" :aria-expanded="editOpen" :disabled="!!busy" @click="editOpen = !editOpen">{{ editOpen ? 'Hide editor' : currentKey ? 'Edit answer' : 'Enter answer' }}</button>
                <label v-if="currentKey?.status === 'draft' && !editOpen" class="quick-marks">Total marks
                    <input v-model="form.marks" :disabled="!!busy || approvalPending" type="number" inputmode="decimal" min="0.01" max="1000" step="0.01" />
                </label>
                <button v-if="currentKey?.status === 'draft' && !editOpen" class="approve-answer" type="button" :disabled="!!busy || !canApprove" @click="approve">{{ busy === 'approve' ? 'Approving…' : 'Approve answer' }}</button>
            </div>
            <p v-if="currentKey?.status === 'draft' && !canApprove && !approvalPending" class="answer-hint">{{ needsRubric ? 'Add a marking rubric in Edit answer before approval.' : 'Enter total marks to approve this answer.' }}</p>
            <form v-if="questionHash" v-show="editOpen" @submit.prevent="save">
                <p v-if="published && (currentKey?.id !== published.id || dirty)" class="answer-hint">Version {{ published.version }} remains approved while you work on this answer.</p>
                <fieldset :disabled="!!busy || approvalPending">
                    <label>Final answer <textarea v-model="form.final_answer" rows="2" maxlength="2000" /></label>
                    <label>Worked solution <span class="answer-hint">One step per line. For maths, write the action, a colon, then the calculation.</span>
                        <textarea v-model="form.working" rows="4" />
                    </label>
                    <div class="answer-grid">
                        <label>Total marks <input v-model="form.marks" type="number" inputmode="decimal" min="0.01" max="1000" step="0.01" /></label>
                        <label>Unit <span class="answer-hint">Optional</span><input v-model="form.unit" maxlength="30" /></label>
                        <label>Marking method
                            <select v-model="form.marking_method" @change="changeMarkingMethod">
                                <option value="tutor_review">Tutor marking</option>
                                <option value="exact_numeric">Exact numeric answer</option>
                                <option value="exact_symbolic">Exact algebraic answer</option>
                            </select>
                        </label>
                        <label v-if="form.marking_method === 'exact_symbolic'">Required answer form
                            <select v-model="form.answer_form">
                                <option value="variable_values">Variable values</option>
                                <option value="inequality">Inequality</option>
                                <option value="expanded_polynomial">Expanded and simplified polynomial</option>
                                <option value="factorised_polynomial">Factorised polynomial</option>
                                <option value="index_form">Index form</option>
                                <option value="standard_form">Standard form</option>
                                <option value="simplified_surd">Simplified surd</option>
                                <option value="rearranged_formula">Rearranged formula</option>
                                <option value="gradient_direction">Gradient and direction</option>
                                <option value="monomial">Single algebraic term</option>
                                <option value="multiple_choice">Multiple choice</option>
                                <option value="labelled_numbers">Labelled numerical answers</option>
                                <option value="proportionality">Proportionality and equation</option>
                                <option value="rounded_values">Variable values to two decimal places</option>
                                <option value="expanded_binomial">Expanded binomial</option>
                                <option value="ascending_binomial">Binomial terms in ascending order</option>
                                <option value="pi_multiple">Exact multiple of π</option>
                                <option value="statistics_summary">Mode, mean and median</option>
                                <option value="double_entry">Debit and credit accounts</option>
                                <option value="ledger_entry">Cash or bank ledger entry</option>
                                <option value="completed_square">Completed square</option>
                                <option value="polygon_name">Polygon name</option>
                                <option value="measurement_pair">Two measured lengths</option>
                                <option value="angle_values">Angle values in degrees</option>
                                <option value="labelled_counts">Labelled counts</option>
                                <option value="labelled_ratios">Labelled ratios</option>
                                <option value="reciprocal_power">Reciprocal power</option>
                                <option value="exact_measurement_pair">Two exact measured lengths</option>
                                <option value="expanded_area">Expanded area expression</option>
                                <option value="labelled_quantities">Labelled quantities with units</option>
                                <option value="quantity_pair">Two quantities with units</option>
                                <option value="inverse_function">Inverse function</option>
                                <option value="function_parts">Multi-part function answers</option>
                                <option value="logarithmic_values">Logarithmic solutions</option>
                                <option value="derivative_expression">Equivalent derivative</option>
                                <option value="rounded_angle_values">Rounded angle solutions</option>
                                <option value="sine_parameters">Sine curve parameters</option>
                                <option value="cosine_parameters">Cosine curve parameters</option>
                                <option value="grouped_statistics">Grouped data class and mean</option>
                                <option value="labelled_results">Labelled multi-part results</option>
                                <option value="named_results">Named numerical values</option>
                                <option value="number_set">Unordered numerical answers</option>
                                <option value="log_multiple">Multiple of ln 2</option>
                                <option value="progression_power">Progression power expression</option>
                                <option value="pi_interval">Exact radian interval</option>
                                <option value="asset_depreciation">Asset depreciation by year</option>
                                <option value="two_year_depreciation">Equal annual depreciation</option>
                                <option value="spinner_table">Complete possibility table and probabilities</option>
                                <option value="cosine_readings">Curve parameters and related values</option>
                                <option value="cubic_readings">Cubic equation and solution intervals</option>
                                <option value="gp_divergence">Geometric progression and convergence</option>
                                <option value="trial_balance">Complete trial balance</option>
                                <option value="income_statement">Complete income statement</option>
                                <option value="financial_position">Statement of financial position</option>
                                <option value="cash_account">Complete cash or bank account</option>
                                <option value="three_column_cash_book">Three-column cash book</option>
                                <option value="reviewed_short_answer">Verified short answer with tutor fallback</option>
                                <option value="verified_proof">Complete verified identity proof</option>
                                <option value="progression_proof">Progression proof and numerical answers</option>
                                <option value="graph_sketch">Drawn graph and requested values</option>
                            </select>
                        </label>
                        <label v-if="(form.marking_method === 'exact_numeric' || form.answer_form === 'pi_multiple') && form.unit"><span><input v-model="form.unit_optional" type="checkbox" /> Allow answer without unit</span></label>
                        <label v-if="form.marking_method === 'exact_numeric'">Required answer form
                            <select v-model="form.answer_form">
                                <option value="equivalent_numeric">Any equivalent numeric form</option>
                                <option value="lowest_terms_fraction">Fraction in lowest terms</option>
                                <option value="decimal">Decimal</option>
                                <option value="approximate_numeric">Measurement to at least 3 significant figures</option>
                            </select>
                        </label>
                    </div>
                    <details>
                        <summary>Accepted alternatives <span class="answer-hint">Optional</span></summary>
                        <label>Other valid answers <span class="answer-hint">One per line.</span>
                            <textarea v-model="form.accepted_answers" rows="2" />
                        </label>
                    </details>
                    <div v-if="form.marking_method === 'tutor_review'" class="rubric">
                        <strong>Marking rubric</strong>
                        <p class="answer-hint">Before approval, add marking criteria whose marks add up to the total.</p>
                        <div v-for="(row, index) in form.rubric" :key="index" class="rubric-row">
                            <label>Criterion {{ index + 1 }}<input v-model="row.description" maxlength="500" /></label>
                            <label>Marks <span class="sr-only">for criterion {{ index + 1 }}</span><input v-model="row.marks" type="number" inputmode="decimal" min="0.01" max="1000" step="0.01" /></label>
                            <button type="button" :aria-label="`Remove criterion ${index + 1}`" @click="form.rubric.splice(index, 1)">Remove</button>
                        </div>
                        <button type="button" :disabled="form.rubric.length >= 20" @click="form.rubric.push({ description: '', marks: '' })">Add criterion</button>
                    </div>
                </fieldset>
                <div class="answer-actions">
                    <button type="submit" :disabled="!!busy || approvalPending || !dirty || !hasAnswer">{{ busy === 'save' ? 'Saving…' : 'Save answer draft' }}</button>
                    <button v-if="currentKey?.status === 'draft'" class="approve-answer" type="button" :disabled="!!busy || !canApprove" @click="approve">{{ busy === 'approve' ? 'Approving…' : 'Approve answer' }}</button>
                </div>
            </form>
        </div>
    </section>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api from '../../api';
import AnswerMathText from '../common/AnswerMathText.vue';
import { answerKeyPath as endpoint } from '../../composables/answerReview';

const props = defineProps({
    questionId: { type: String, required: true }, inlineReview: Boolean, preloaded: Promise,
    approvalPending: Boolean, failedDraft: Object,
});
const emit = defineEmits(['queue-approval', 'already-approved']);
const questionEndpoint = `${endpoint}/questions/${props.questionId}`;
const questionHash = ref('');
const currentKey = ref(null), published = ref(null);
const workingSteps = computed(() => (currentKey.value?.answer.working ?? []).map(text => {
    const parts = text.match(/^([^:\r\n]{1,250}):\s+(\S[\s\S]*)$/u);
    if (!parts || !/\d/.test(parts[2]) || !/[=+×÷/*−%]/u.test(parts[2])) return { text };
    return { text: parts[1], calculations: parts[2].split(/\s+[→⇒]\s+/u) };
}));
const aiEligible = ref(false);
const aiAvailable = ref(false);
const open = ref(props.inlineReview), editOpen = ref(false);
const busy = ref(''), error = ref(''), message = ref('');
const form = ref(fields());
const saved = ref(JSON.stringify(form.value));
let pendingSave;

const dirty = computed(() => JSON.stringify(form.value) !== saved.value);
const hasAnswer = computed(() => form.value.final_answer.trim() && form.value.working.trim());
const needsRubric = computed(() => form.value.marking_method === 'tutor_review' && !form.value.rubric.length);
const canApprove = computed(() => !props.approvalPending && hasAnswer.value && Number(form.value.marks) >= .01 && Number(form.value.marks) <= 1000 && !needsRubric.value);
onMounted(() => { if (props.inlineReview) loadAnswer(); });
watch(() => props.approvalPending, (pending, wasPending) => {
    if (!pending && wasPending) loadAnswer(true);
});

function fields(answer) {
    return {
        final_answer: answer?.final_answer ?? '',
        accepted_answers: answer?.accepted_answers.join('\n') ?? '',
        working: answer?.working.join('\n') ?? '',
        marks: answer?.marks ?? '1',
        unit: answer?.unit ?? '',
        marking_method: answer?.marking_method ?? 'tutor_review',
        answer_form: answer?.marking_method && answer.marking_method !== 'tutor_review' ? answer.answer_form : 'equivalent_numeric',
        unit_optional: answer?.unit_optional ?? false,
        rubric: answer?.rubric.map(row => ({ ...row })) ?? [],
    };
}

function changeMarkingMethod() {
    form.value.answer_form = form.value.marking_method === 'exact_symbolic' ? 'variable_values' : 'equivalent_numeric';
    if (form.value.marking_method !== 'exact_numeric') form.value.unit_optional = false;
    if (form.value.marking_method === 'exact_symbolic') form.value.unit = '';
}

function showKey(key = null) {
    currentKey.value = key;
    form.value = fields(key?.answer);
    saved.value = JSON.stringify(form.value);
    pendingSave = null;
}

function toggleAnswer() {
    open.value = !open.value;
    if (open.value && !questionHash.value && !busy.value) loadAnswer();
}

async function run(action, fallback, callback) {
    if (busy.value) return;
    busy.value = action;
    error.value = '';
    message.value = '';
    try {
        await callback();
    } catch (failure) {
        const data = failure.response?.data;
        error.value = Object.values(data?.errors ?? {}).flat().join(' ') || data?.message || fallback;
    } finally {
        busy.value = '';
    }
}

async function loadAnswer(refresh = false) {
    let suggestion;
    await run('load', 'Could not load the answer. Try again.', async () => {
        const cached = refresh === true ? null : await props.preloaded;
        const data = cached ?? (await api.get(questionEndpoint, { background: props.inlineReview })).data;
        if (props.inlineReview && data.approved_key) {
            emit('already-approved', props.questionId);
            return;
        }
        questionHash.value = data.question_content_hash;
        published.value = data.approved_key;
        showKey(data.editable_draft || data.approved_key);
        if (props.failedDraft) {
            form.value = fields(props.failedDraft);
            editOpen.value = true;
        }
        suggestion = data.suggestion;
    });
    if (!error.value && questionHash.value && !currentKey.value) await generate(suggestion);
}

function requestAiDraft() {
    if (aiAvailable.value) return generate(null, true);
    error.value = '';
    message.value = 'AI drafting needs a Cloudflare connection. You can enter the answer and working manually for now.';
}

function generate(suggestion, tryAi = false) {
    return run(tryAi ? 'ai' : 'generate', 'Could not generate a draft. Try again or enter the answer below.', async () => {
        const payload = tryAi ? { try_ai: true, question_content_hash: questionHash.value } : {};
        const data = suggestion?.key || suggestion?.needs_tutor ? suggestion : (await api.post(`${questionEndpoint}/generate`, payload,
            { background: props.inlineReview, timeout: tryAi ? 25000 : 12000 })).data;
        aiEligible.value = !!data.ai_eligible;
        aiAvailable.value = !!data.ai_available;
        if (data.needs_tutor || data.key?.status === 'revoked') {
            message.value = tryAi ? data.reason : aiEligible.value ? 'No local draft available.' : 'No answer yet. A tutor can enter the answer and working.';
            return;
        }
        if (data.key.question_content_hash !== questionHash.value) {
            error.value = 'The question changed. Reopen it in Question Review before you continue.';
            return;
        }
        if (data.key.status === 'approved') {
            if (props.inlineReview) {
                emit('already-approved', props.questionId);
                return;
            }
            published.value = data.key;
        }
        showKey(data.key);
    });
}

function lines(field) {
    const original = currentKey.value?.answer[field];
    if (original?.join('\n') === form.value[field]) return original;
    return form.value[field].split('\n').map(line => line.trim()).filter(Boolean);
}

function save() {
    if (!dirty.value || !hasAnswer.value) return;
    return run('save', 'Could not save the draft. Your edits are still here. Try again.', async () => {
        await persistDraft();
        message.value = 'Draft saved.';
    });
}

function draftPayload() {
    const automatic = form.value.marking_method !== 'tutor_review';
    const answer = {
        ...form.value,
        final_answer: form.value.final_answer.trim(),
        working: lines('working'),
        accepted_answers: lines('accepted_answers'),
        answer_form: automatic ? form.value.answer_form : 'tutor_review',
        marks: form.value.marks === '' ? null : form.value.marks,
        unit: form.value.unit.trim() || null,
        unit_optional: (form.value.marking_method === 'exact_numeric' || form.value.answer_form === 'pi_multiple') && form.value.unit_optional,
        rubric: automatic ? [] : form.value.rubric.map(row => ({ ...row })),
    };
    const signature = JSON.stringify(answer);
    if (pendingSave?.signature !== signature) pendingSave = { signature, id: crypto.randomUUID() };
    return {
        question_content_hash: questionHash.value,
        request_key: pendingSave.id,
        answer,
    };
}

async function persistDraft() {
    const { data } = await api.post(questionEndpoint, draftPayload());
    showKey(data);
}

function approve() {
    if (!canApprove.value || currentKey.value?.status !== 'draft') return;
    const saveMarks = dirty.value || currentKey.value.answer.marks === null;
    if (props.inlineReview) {
        emit('queue-approval', { questionId: props.questionId, questionHash: questionHash.value, keyId: currentKey.value.id,
            draft: saveMarks ? draftPayload() : null });
        return;
    }
    return run('approve', 'Could not approve the answer. The saved draft is still available.', async () => {
        if (saveMarks) await persistDraft();
        const { data } = await api.post(`${endpoint}/${currentKey.value.id}/approve`, { question_content_hash: questionHash.value });
        published.value = data;
        showKey(data);
        message.value = 'Answer approved.';
    });
}
</script>

<style scoped>
.answer-editor { border-top: 1px solid var(--app-border); margin-top: 1rem; padding-top: .8rem; min-width: 0; overflow-wrap: anywhere; }
.answer-editor.inline-review { border:0; margin:0; padding:0; }
.inline-review .answer-body { margin-top:0; }
summary { cursor: pointer; font-weight: 650; }
.answer-body { display: grid; gap: .65rem; margin-top: .75rem; }
.answer-preview { display: grid; gap: .45rem; padding: .8rem; background: var(--app-inset); border: 1px solid var(--app-border); border-radius: 10px; }
.preview-heading { display: flex; gap: .5rem; flex-wrap: wrap; justify-content: space-between; }
.final-answer { font-size: 1.2rem; font-weight: 650; white-space: pre-wrap; margin: 0; }
.final-answer-box { display:grid; gap:.25rem; padding:.55rem .7rem; margin-top:.3rem; border:1px solid var(--app-accent); border-radius:8px; background:var(--app-panel); }
.final-answer-box > strong { font-size:.82rem; color:var(--app-accent); }
.answer-working { list-style: disc; margin: 0; padding-inline-start: 1.25rem; white-space: pre-wrap; }
.answer-working > li + li { margin-top:.45rem; }
.working-action { margin:0; font-weight:600; }
.working-calculation { margin-top:.22rem; padding:.3rem .55rem; border-inline-start:2px solid var(--app-border); font-variant-numeric:tabular-nums; }
.working-calculation p { margin:0; }
.working-calculation p + p { margin-top:.22rem; }
.working-result-arrow { color:var(--app-accent); }
form, fieldset, .rubric { display: grid; gap: .8rem; min-width: 0; }
form { margin-top: .75rem; }
fieldset { padding: 0; margin: 0; border: 0; }
label { display: grid; gap: .25rem; min-width: 0; font-weight: 600; }
.answer-grid, .rubric-row { display: grid; gap: .65rem; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.rubric-row { align-items: end; grid-template-columns: minmax(0, 1fr) minmax(4.6rem, .3fr) auto; }
input, select, textarea, button { font: inherit; min-width: 0; }
input, select, textarea { box-sizing: border-box; width: 100%; border: 1px solid var(--app-border); border-radius: 9px; padding: .55rem .65rem; color: var(--app-text); background: var(--app-panel); }
select option { color: var(--app-text); background: var(--app-bg); }
textarea { resize: vertical; }
button { justify-self: start; min-height: 2.75rem; padding: .35rem .75rem; cursor: pointer; border: 1px solid var(--app-border); border-radius: 10px; background: var(--app-panel); color: var(--app-text); }
button:disabled { opacity: .55; cursor: default; }
.show-answer { background: var(--app-accent); color: #101827; font-weight: 650; }
.approve-answer { background: #176043; color: #fff; border-color: #176043; }
:is(summary, button, input, select, textarea):focus-visible { outline: 3px solid var(--app-accent); outline-offset: 2px; }
.answer-hint { color: var(--app-muted); font-size: .88em; font-weight: 400; }
.answer-error { border-inline-start: .2rem solid #d44b4b; padding-inline-start: .55rem; }
.answer-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
.answer-actions:has(.quick-marks) { align-items: end; }
.quick-marks { width: 6rem; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
@media (max-width: 480px) {
    .answer-grid { grid-template-columns: 1fr; }
    .rubric-row { grid-template-columns: minmax(0, 1fr) auto; }
    .rubric-row label:first-child { grid-column: 1 / -1; }
}
</style>
