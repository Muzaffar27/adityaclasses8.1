<template>
  <section class="background-manager">
    <div class="manager-heading">
      <div>
        <h2 class="title is-5 has-text-white mb-1">Daily fact backgrounds</h2>
        <p class="is-size-7 has-text-grey-light">Photos are selected by theme independently of the fact. Hidden or deleted photos leave the rotation.</p>
      </div>
      <div class="upload-controls">
        <div class="select is-small">
          <select v-model="uploadTheme" aria-label="Theme for new background">
            <option v-for="(label, value) in factBackgroundThemes" :key="value" :value="value">{{ label }}</option>
          </select>
        </div>
        <label class="button is-small is-primary" :class="{ 'is-loading': uploading }">
          <input type="file" accept="image/*" multiple hidden :disabled="uploading" @change="uploadPhotos">
          Add photos
        </label>
      </div>
    </div>

    <div class="manager-tabs" aria-label="Background status">
      <button v-for="option in statuses" :key="option.value" class="status-button" type="button"
        :class="{ 'is-current': status === option.value }" @click="status = option.value">{{ option.label }} {{ statusCount(option.value) }}</button>
    </div>

    <div class="background-filters">
      <input v-model.trim="search" class="input is-small" type="search" placeholder="Search photos…" aria-label="Search background photos">
      <div class="select is-small">
        <select v-model="theme" aria-label="Filter backgrounds by theme">
          <option value="">All themes</option>
          <option v-for="(label, value) in factBackgroundThemes" :key="value" :value="value">{{ label }} ({{ themeCount(value) }})</option>
        </select>
      </div>
    </div>

    <Loader v-if="loading" />
    <div v-else-if="failed" class="empty-state">
      <p>Could not load backgrounds.</p>
      <button class="button is-small mt-2" @click="loadPhotos">Retry</button>
    </div>
    <template v-else>
      <div class="selection-bar" v-if="filtered.length">
        <label><input type="checkbox" :checked="pageSelected" @change="selectPage($event.target.checked)"> Select page</label>
        <span>{{ filtered.length }} photos · {{ selected.length }} selected</span>
        <div v-if="selected.length" class="background-actions">
          <button class="button is-small is-success is-light" :disabled="saving" @click="review(selected, { status: 'active' })">Show</button>
          <button class="button is-small" :disabled="saving" @click="review(selected, { status: 'hidden' })">Hide</button>
          <button class="button is-small is-danger is-light" :disabled="saving" @click="review(selected, { status: 'deleted' })">Delete</button>
        </div>
      </div>

      <p v-if="!filtered.length" class="empty-state">No backgrounds match these filters.</p>
      <div v-else class="background-grid">
        <article v-for="photo in pagePhotos" :key="photo.name" class="background-card">
          <div class="background-picture">
            <img :src="photo.url" alt="" loading="lazy" decoding="async">
            <input class="photo-select" type="checkbox" v-model="selected" :value="photo.name" :aria-label="`Select ${photoLabel(photo.name)}`">
          </div>
          <div class="background-card-body">
            <span class="photo-name" :title="photo.name">{{ photoLabel(photo.name) }}</span>
            <div class="select is-small theme-select">
              <select :value="photo.theme" :disabled="saving" :aria-label="`Theme for ${photoLabel(photo.name)}`" @change="changeTheme(photo, $event)">
                <option v-for="(label, value) in factBackgroundThemes" :key="value" :value="value">{{ label }}</option>
              </select>
            </div>
            <div class="background-actions">
              <button v-if="photo.status === 'active'" class="button is-small" :disabled="saving" @click="review([photo.name], { status: 'hidden' })">Hide</button>
              <button v-else class="button is-small is-success is-light" :disabled="saving" @click="review([photo.name], { status: 'active' })">{{ photo.status === 'deleted' ? 'Restore' : 'Show' }}</button>
              <button v-if="photo.status !== 'deleted'" class="button is-small is-danger is-light" :disabled="saving" @click="review([photo.name], { status: 'deleted' })">Delete</button>
              <a v-if="photo.source" :href="photo.source" target="_blank" rel="noopener noreferrer" class="photo-source">Source</a>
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
import { factBackgroundThemes } from '../utils/factBackgrounds.mjs';
import { showAlert, showConfirm } from '../composables/dialog';

const photos = ref([]);
const loading = ref(false);
const failed = ref(false);
const saving = ref(false);
const uploading = ref(false);
const uploadTheme = ref('general');
const status = ref('active');
const theme = ref('');
const search = ref('');
const page = ref(1);
const selected = ref([]);
const pageSize = 18;
const statuses = [
  { value: 'active', label: 'Shown' },
  { value: 'hidden', label: 'Hidden' },
  { value: 'deleted', label: 'Deleted' },
  { value: 'all', label: 'All' },
];

const filtered = computed(() => {
  const query = search.value.toLowerCase();
  return photos.value.filter(photo => (
    (status.value === 'all' || photo.status === status.value) &&
    (!theme.value || photo.theme === theme.value) &&
    (!query || `${photoLabel(photo.name)} ${factBackgroundThemes[photo.theme]}`.toLowerCase().includes(query))
  ));
});
const pages = computed(() => Math.max(1, Math.ceil(filtered.value.length / pageSize)));
const pagePhotos = computed(() => filtered.value.slice((page.value - 1) * pageSize, page.value * pageSize));
const pageSelected = computed(() => pagePhotos.value.length > 0 && pagePhotos.value.every(photo => selected.value.includes(photo.name)));

watch([status, theme, search], () => { page.value = 1; selected.value = []; });
watch(pages, value => { page.value = Math.min(page.value, value); });
watch(page, () => { selected.value = []; });

function photoLabel(name) {
  return name.replace(/\.[^.]+$/, '').replace(/-pexels-\d+$/, '').replace(/-/g, ' ');
}

function statusCount(value) {
  return value === 'all' ? photos.value.length : photos.value.filter(photo => photo.status === value).length;
}

function themeCount(value) {
  return photos.value.filter(photo => photo.theme === value && (status.value === 'all' || photo.status === status.value)).length;
}

function selectPage(checked) {
  selected.value = checked ? pagePhotos.value.map(photo => photo.name) : [];
}

async function loadPhotos() {
  loading.value = true;
  failed.value = false;
  try {
    const { data } = await api.get('/homepage-fact-backgrounds/manage');
    photos.value = data;
  } catch {
    failed.value = true;
  } finally {
    loading.value = false;
  }
}

async function uploadPhotos(event) {
  const files = [...(event.target.files || [])];
  event.target.value = '';
  if (!files.length) return;
  const selectedTheme = uploadTheme.value;
  uploading.value = true;
  let failures = 0;
  try {
    for (const file of files) {
      const body = new FormData();
      body.append('image', file);
      body.append('theme', selectedTheme);
      try {
        const { data } = await api.post('/homepage-fact-backgrounds', body);
        photos.value = [...photos.value, data].sort((a, b) => a.name.localeCompare(b.name));
      } catch {
        failures++;
      }
    }
    if (failures) await showAlert({ title: 'Some photos could not be uploaded', message: `${failures} of ${files.length} photos failed. Use JPG, PNG or WebP under 8 MB.` });
  } finally {
    uploading.value = false;
  }
}

async function review(names, changes) {
  if (changes.status === 'deleted' && !await showConfirm({ title: 'Delete backgrounds', message: `Remove ${names.length} photo${names.length === 1 ? '' : 's'} from the background pool?`, confirmText: 'Delete', cancelText: 'Cancel' })) return false;
  saving.value = true;
  try {
    const { data } = await api.put('/homepage-fact-backgrounds/review', { names: [...names], ...changes });
    const updated = new Map(data.map(photo => [photo.name, photo]));
    photos.value = photos.value.map(photo => updated.get(photo.name) || photo);
    selected.value = [];
    return true;
  } catch {
    await showAlert({ title: 'Update failed', message: 'Could not save the background changes.' });
    return false;
  } finally {
    saving.value = false;
  }
}

async function changeTheme(photo, event) {
  if (!await review([photo.name], { theme: event.target.value })) event.target.value = photo.theme;
}

onMounted(loadPhotos);
</script>

<style scoped>
.manager-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
.upload-controls { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
.manager-tabs { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .8rem; }
.status-button { border: 1px solid #52627e80; background: #172235; color: #cbd5e1; padding: .45rem .65rem; border-radius: 8px; cursor: pointer; font-size: .75rem; }
.status-button.is-current { color: white; background: #334766; border-color: #7893bc; }
.background-filters { display: grid; grid-template-columns: minmax(130px, 1.4fr) minmax(130px, 1fr); gap: .5rem; margin-bottom: .8rem; }
.background-filters .select, .background-filters select, .theme-select, .theme-select select { width: 100%; }
.selection-bar { display: flex; align-items: center; flex-wrap: wrap; gap: .6rem; margin: .75rem 0; font-size: .75rem; color: #cbd5e1; }
.selection-bar label { display: flex; align-items: center; gap: .35rem; cursor: pointer; }
.background-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: .75rem; }
.background-card { border: 1px solid #47556999; background: var(--app-glass); border-radius: 12px; overflow: hidden; min-width: 0; }
.background-picture { position: relative; aspect-ratio: 2 / 1; overflow: hidden; background: #1e293b; }
.background-picture img { display: block; width: 100%; height: 100%; object-fit: cover; }
.photo-select { position: absolute; top: .65rem; right: .65rem; width: 18px; height: 18px; cursor: pointer; }
.background-card-body { display: flex; flex-direction: column; gap: .5rem; padding: .65rem; }
.photo-name { color: #dbeafe; font-size: .75rem; text-transform: capitalize; overflow-wrap: anywhere; }
.background-actions { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; }
.photo-source { margin-left: auto; color: #a6bde0; font-size: .7rem; }
.empty-state { padding: 1.5rem; text-align: center; color: #bac8da; }
.pagination-row { display: flex; align-items: center; justify-content: center; gap: .75rem; margin-top: 1rem; color: #cbd5e1; font-size: .75rem; }
@media (max-width: 480px) {
  .background-filters { grid-template-columns: minmax(0, 1fr); }
  .upload-controls { display: grid; grid-template-columns: minmax(0, 1fr) auto; width: 100%; }
  .upload-controls .select, .upload-controls select { width: 100%; }
  .background-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
  .background-card-body { padding: .45rem; gap: .35rem; }
  .photo-name { font-size: .7rem; }
}
</style>
