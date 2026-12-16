<template>
    <section class="generation" aria-labelledby="generation-heading">
        <header>
            <h2 id="generation-heading">Generation</h2>
            <button type="button" :disabled="loading" @click="load">{{ loading ? 'Checking…' : 'Recheck' }}</button>
        </header>
        <p v-if="error" role="alert">Couldn’t check the question bank. Use Recheck to try again.</p>
        <p v-if="loading" role="status">Checking approved questions and answers…</p>
        <template v-if="report">
            <div class="filters">
                <select v-model="filter" aria-label="Generation status">
                    <option value="">All issues ({{ report.rows.length }})</option>
                    <option v-for="(label, status) in labels" :key="status" :value="status">{{ label }} ({{ counts[status] }})</option>
                </select>
                <input v-model.trim="search" type="search" placeholder="Find a topic or rule" aria-label="Find a topic or rule">
            </div>
            <p v-if="!groups.length">{{ report.rows.length ? 'No matching issues.' : 'No generation issues.' }}</p>
            <details v-for="group in groups" :key="group.id" class="group">
                <summary>
                    <span><strong>{{ group.name }}</strong>
                        <small>{{ labels[group.status] }} · {{ group.topics.size }} {{ group.topics.size === 1 ? 'topic' : 'topics' }}</small>
                    </span>
                    <b>{{ group.rows.length }}</b>
                </summary>
                <article v-for="(row, i) in group.rows" :key="i">
                    <small>{{ row.course }} · {{ row.topics.join(' / ') }}</small>
                    <StructuredQuestion v-if="row.content.math || row.content.text" :content="row.content" />
                    <p v-else>{{ row.content.instructions || 'Diagram question' }}</p>
                    <p v-if="row.answer">Approved answer · {{ row.answer }}</p>
                    <p><strong>{{ labels[row.status] }}</strong> · {{ row.reason }}</p>
                </article>
            </details>
        </template>
    </section>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../api';
import StructuredQuestion from '../common/StructuredQuestion.vue';

const report = ref(null), loading = ref(false), error = ref(false);
const filter = ref(''), search = ref('');
const labels = { missing: 'Rule needed', review: 'Needs review' };
const counts = computed(() => Object.fromEntries(Object.keys(labels).map(status =>
    [status, report.value.rows.filter(row => row.status === status).length]
)));
const groups = computed(() => {
    const list = new Map();
    const query = search.value.toLowerCase();
    for (const row of report.value.rows) {
        if (filter.value && filter.value !== row.status) continue;
        if (![row.pattern, row.course, ...row.topics].join(' ').toLowerCase().includes(query)) continue;
        const id = row.status + ':' + row.pattern;
        if (!list.has(id)) list.set(id, { id, name: row.pattern, status: row.status, rows: [], topics: new Set() });
        const group = list.get(id);
        group.rows.push(row);
        row.topics.forEach(topic => group.topics.add(row.course + topic));
    }
    return [...list.values()].sort((a, b) => b.rows.length - a.rows.length);
});
async function load() {
    loading.value = true;
    error.value = false;
    report.value = null;
    try {
        const { data } = await api.get('/admin/generation-report', { timeout: 60000 });
        report.value = { rows: data.rows.filter(row => Object.hasOwn(labels, row.status)) };
    } catch {
        error.value = true;
    } finally {
        loading.value = false;
    }
}
onMounted(load);
</script>

<style scoped>
.generation{max-width:900px;color:var(--app-text);overflow-wrap:anywhere}
header,.filters,summary{display:flex;align-items:center;gap:10px}
header,summary{justify-content:space-between}
h2{font-size:1.4rem;font-weight:700}
button,input,select{color:inherit;background:var(--app-panel);border:1px solid var(--app-border);border-radius:10px;min-height:44px;padding:8px 12px;font:inherit;min-width:0;max-width:100%}
button,summary{cursor:pointer}
button:disabled{opacity:.65}
.filters{flex-wrap:wrap;margin:16px 0}
.filters>*{flex:1 1 200px}
p,small{display:block;color:var(--app-muted);margin:6px 0;font-size:.875rem}
strong{color:var(--app-text)}
.group{background:var(--app-panel);border:1px solid var(--app-border);border-radius:12px;margin:8px 0;padding:0 14px}
summary{min-height:44px;padding:10px 0}
summary::before{content:'›';font-size:1.4rem;color:var(--app-muted)}
details[open]>summary::before{transform:rotate(90deg)}
summary span{flex:1;min-width:0}
summary small{margin:2px 0 0}
b{padding:3px 9px;border-radius:8px;background:var(--app-inset)}
article,.sample{padding:12px 0;border-top:1px solid var(--app-border)}
article summary{justify-content:flex-start;font-size:.9rem}
article :deep(.instructions),article :deep(.question-text){margin:4px 0;font-size:1rem}
article :deep(.question-maths){padding:6px 0}
</style>
