<template>
  <section class="fact-library">
    <div class="library-heading">
      <div>
        <h2 class="title is-5 has-text-white mb-1">Daily fact library</h2>
        <p class="is-size-7 has-text-grey-light">Explore short facts for the 6 am, noon and 6 pm rotation. Backgrounds are chosen by category.</p>
      </div>
      <div class="library-tools">
        <span class="library-total">{{ facts.length }} facts · {{ backgrounds.length }} backgrounds</span>
        <button type="button" class="button is-small" :disabled="!backgrounds.length" @click="previewRevision++">Shuffle previews</button>
        <button type="button" class="button is-small" :aria-pressed="compact" @click="compact = !compact">{{ compact ? 'Card previews' : 'Compact list' }}</button>
      </div>
    </div>

    <div class="fact-statuses" aria-label="Review status">
      <button v-for="option in statuses" :key="option.value" type="button" class="status-button"
        :class="{ 'is-current': statusFilter === option.value }" @click="statusFilter = option.value">
        {{ option.label }} <span>{{ statusCount(option.value) }}</span>
      </button>
    </div>

    <div class="fact-filters">
      <input v-model.trim="search" class="input is-small" type="search" placeholder="Search facts…" aria-label="Search facts">
      <div class="select is-small"><select v-model="subject" aria-label="Filter by category">
        <option value="">All categories</option>
        <option v-for="item in subjects" :key="item" :value="item">{{ item }}</option>
      </select></div>
      <div v-if="topics.length > 1" class="select is-small"><select v-model="topic" aria-label="Filter by topic">
        <option value="">All topics</option>
        <option v-for="item in topics" :key="item" :value="item">{{ item }}</option>
      </select></div>
      <div v-if="levels.length > 1" class="select is-small"><select v-model="level" aria-label="Filter by level">
        <option value="">All levels</option>
        <option v-for="item in levels" :key="item" :value="item">{{ item }}</option>
      </select></div>
    </div>

    <Loader v-if="loading" />
    <div v-else-if="failed" class="empty-state">
      <p>Could not load daily facts.</p>
      <button class="button is-small mt-2" @click="loadFacts">Retry</button>
    </div>
    <template v-else>
      <div class="selection-bar" v-if="filtered.length">
        <label><input type="checkbox" :checked="pageSelected" @change="selectPage($event.target.checked)" /> Select page</label>
        <span class="selection-count">{{ filtered.length }} matching · {{ selected.length }} selected</span>
        <div v-if="selected.length" class="bulk-actions">
          <button class="button is-small is-success" :disabled="saving" @click="review(selected, 'approved')">Keep selected</button>
          <button class="button is-small" :disabled="saving" @click="review(selected, 'hidden')">Hide</button>
          <button class="button is-small is-danger is-light" :disabled="saving" @click="review(selected, 'deleted')">Delete</button>
        </div>
      </div>

      <p v-if="!filtered.length" class="empty-state">No facts match these filters.</p>
      <div v-else class="fact-grid" :class="{ 'is-compact': compact }">
        <article v-for="fact in pageFacts" :key="fact.id" class="fact-card">
          <div class="fact-picture">
            <img v-if="fact.previewUrl" :src="fact.previewUrl" alt="" loading="lazy" decoding="async" />
            <HomeFactCaption v-if="!compact" :text="fact.fact_text" />
            <input class="fact-select" type="checkbox" v-model="selected" :value="fact.id" :aria-label="`Select ${fact.fact_text.split('\n')[0]}`" />
          </div>
          <div class="fact-card-body">
            <div class="fact-info"><span>{{ fact.subject }}</span><span v-if="levels.length > 1" :class="`level-${fact.level.toLowerCase()}`">{{ fact.level }}</span></div>
            <p v-if="topics.length > 1" class="fact-topic">{{ fact.topic }}</p>
            <p v-if="compact" class="compact-fact-copy">{{ fact.fact_text }}</p>
            <div v-if="editingId === fact.id">
              <textarea v-model="draft" class="textarea is-small" rows="3" maxlength="140" aria-label="Edit fact text" />
              <div class="fact-actions mt-2">
                <button class="button is-small is-primary" :disabled="saving || !draft.trim()" @click="saveEdit(fact)">Save</button>
                <button class="button is-small" @click="editingId = null">Cancel</button>
              </div>
            </div>
            <div v-else class="fact-actions">
              <button v-if="fact.status !== 'approved'" class="button is-small is-success is-light" :disabled="saving" @click="review([fact.id], 'approved')">Keep</button>
              <button v-else class="button is-small" :disabled="saving" @click="review([fact.id], 'hidden')">Hide</button>
              <button v-if="fact.status !== 'deleted'" class="button is-small" :disabled="saving" @click="startEdit(fact)">Edit</button>
              <button v-if="fact.status !== 'deleted'" class="button is-small is-danger is-light" :disabled="saving" @click="review([fact.id], 'deleted')">Delete</button>
              <button v-else class="button is-small" :disabled="saving" @click="review([fact.id], 'pending')">Restore</button>
              <a class="fact-reference" :href="fact.reference" target="_blank" rel="noopener noreferrer">Reference</a>
            </div>
          </div>
        </article>
      </div>
      <div v-if="pages > 1" class="pagination-row">
        <button class="button is-small" :disabled="page === 1" @click="page--">Previous</button>
        <span>Page {{ page }} of {{ pages }}</span>
        <button class="button is-small" :disabled="page === pages" @click="page++">Next</button>
      </div>
    </template>
  </section>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import api from '../api';
import Loader from './common/Loader.vue';
import HomeFactCaption from './HomeFactCaption.vue';
import { chooseFactBackground, factBackgroundSeed } from '../utils/factBackgrounds.mjs';
import { showAlert, showConfirm } from '../composables/dialog';

const facts = ref([]);
const backgrounds = ref([]);
const previewRevision = ref(0);
const compact = ref(false);
const loading = ref(false);
const failed = ref(false);
const saving = ref(false);
const statuses = [
  { value: 'pending', label: 'To review' },
  { value: 'approved', label: 'Shown' },
  { value: 'hidden', label: 'Hidden' },
  { value: 'deleted', label: 'Deleted' },
  { value: 'all', label: 'All' },
];
const statusFilter = ref('approved');
const search = ref('');
const subject = ref('');
const topic = ref('');
const level = ref('');
const page = ref(1);
const pageSize = 18;
const selected = ref([]);
const editingId = ref(null);
const draft = ref('');

const subjects = computed(() => [...new Set(facts.value.map(fact => fact.subject))].sort());
const topics = computed(() => [...new Set(facts.value.filter(fact => !subject.value || fact.subject === subject.value).map(fact => fact.topic))].sort());
const levels = computed(() => [...new Set(facts.value.map(fact => fact.level))]);
const filtered = computed(() => {
  const query = search.value.toLowerCase();
  return facts.value.filter(fact => (
    (statusFilter.value === 'all' || fact.status === statusFilter.value) &&
    (!subject.value || fact.subject === subject.value) &&
    (!topic.value || fact.topic === topic.value) &&
    (!level.value || fact.level === level.value) &&
    (!query || `${fact.subject} ${fact.topic} ${fact.fact_text}`.toLowerCase().includes(query))
  ));
});
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize)));
const pageFacts = computed(() => filtered.value.slice((page.value - 1) * pageSize, page.value * pageSize).map(fact => ({
  ...fact,
  previewUrl: chooseFactBackground(backgrounds.value, fact.theme || 'general', factBackgroundSeed(fact.id) + previewRevision.value)?.url,
})));
const pageSelected = computed(() => pageFacts.value.length > 0 && pageFacts.value.every(fact => selected.value.includes(fact.id)));

watch(subject, () => { topic.value = ''; });
watch([statusFilter, subject, topic, level, search], () => { page.value = 1; selected.value = []; editingId.value = null; });
watch(pages, value => { page.value = Math.min(page.value, value); });
watch(page, () => { selected.value = []; editingId.value = null; });

function statusCount(status) {
  return status === 'all' ? facts.value.length : facts.value.filter(fact => fact.status === status).length;
}

function selectPage(checked) {
  selected.value = checked ? pageFacts.value.map(fact => fact.id) : [];
}

async function loadFacts() {
  loading.value = true;
  failed.value = false;
  try {
    const [catalog, photos] = await Promise.all([
      api.get('/homepage-facts/manage'), api.get('/homepage-fact-backgrounds'),
    ]);
    facts.value = catalog.data;
    backgrounds.value = photos.data;
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}

async function saveReview(payload) {
  saving.value = true;
  try {
    const { data } = await api.put('/homepage-facts/review', payload);
    const updates = new Map(data.map(fact => [fact.id, fact]));
    facts.value = facts.value.map(fact => updates.get(fact.id) || fact);
    selected.value = [];
    return true;
  } catch {
    await showAlert({ title: 'Update failed', message: 'Could not save the fact review. Please try again.' });
    return false;
  } finally {
    saving.value = false;
  }
}

async function review(ids, status) {
  if (status === 'deleted' && !await showConfirm({
    title: 'Delete daily facts', message: `Remove ${ids.length} selected fact${ids.length === 1 ? '' : 's'} from the rotation and review queue?`,
    confirmText: 'Delete', cancelText: 'Cancel',
  })) return;
  await saveReview({ ids: [...ids], status });
}

function startEdit(fact) {
  editingId.value = fact.id;
  draft.value = fact.fact_text;
}

async function saveEdit(fact) {
  if (await saveReview({ ids: [fact.id], fact_text: draft.value.trim() })) editingId.value = null;
}

onMounted(loadFacts);
</script>

<style scoped>
.library-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
.library-total { color: #cbd5e1; font-size: .8rem; }
.library-tools { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; }
.fact-statuses { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .8rem; }
.status-button { border: 1px solid #52627e80; background: #172235; color: #cbd5e1; padding: .45rem .65rem; border-radius: 8px; cursor: pointer; font-size: .75rem; }
.status-button span { margin-left: .25rem; font-weight: 600; }
.status-button.is-current { color: white; background: #334766; border-color: #7893bc; }
.fact-filters { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: .5rem; margin-bottom: .8rem; }
.fact-filters .select, .fact-filters select { width: 100%; }
.selection-bar { display: flex; align-items: center; flex-wrap: wrap; gap: .6rem; margin: .75rem 0; font-size: .75rem; color: #cbd5e1; }
.selection-bar label { display: flex; align-items: center; gap: .35rem; cursor: pointer; }
.selection-count { margin-right: auto; }
.bulk-actions, .fact-actions { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; }
.fact-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(225px, 1fr)); gap: .75rem; }
.fact-card { border: 1px solid #47556999; background: var(--app-glass); border-radius: 12px; overflow: hidden; min-width: 0; }
.fact-picture { position: relative; container-type: inline-size; aspect-ratio: 2 / 1; overflow: hidden; background: #1e293b; }
.fact-picture img { width: 100%; height: 100%; object-fit: cover; display: block; }
.fact-select { position: absolute; right: .65rem; top: .65rem; z-index: 4; width: 18px; height: 18px; cursor: pointer; }
.fact-card-body { padding: .65rem; }
.fact-grid.is-compact { grid-template-columns: repeat(auto-fill, minmax(min(100%, 360px), 1fr)); }
.fact-grid.is-compact .fact-card { display: grid; grid-template-columns: 96px minmax(0, 1fr); }
.fact-grid.is-compact .fact-picture { aspect-ratio: auto; min-height: 100%; }
.compact-fact-copy { color: #e2e8f0; font-size: .8rem; white-space: pre-line; overflow-wrap: anywhere; margin-bottom: .55rem; }
.fact-info { display: flex; gap: .4rem; justify-content: space-between; align-items: center; color: #dbeafe; font-size: .7rem; margin-bottom: .35rem; }
.level-foundation { color: #a7d7d1; }.level-intermediate { color: #f4d5a2; }.level-advanced { color: #c4b5fd; }
.fact-topic { color: #aab9ce; font-size: .7rem; margin: .2rem 0 .6rem; }
.fact-reference { font-size: .7rem; color: #a6bde0; margin-left: auto; }
.empty-state { padding: 1.5rem; text-align: center; color: #bac8da; }
.pagination-row { display: flex; align-items: center; justify-content: center; gap: .75rem; margin-top: 1rem; color: #cbd5e1; font-size: .75rem; }
@media (max-width: 768px) { .fact-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); } .fact-grid { grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); } }
@media (max-width: 480px) { .fact-grid { grid-template-columns: minmax(0, 1fr); } .fact-grid.is-compact .fact-card { grid-template-columns: 76px minmax(0, 1fr); } }
</style>
