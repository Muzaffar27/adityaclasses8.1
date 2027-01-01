<template>
    <div class="home-image-manager">
        <div class="home-image-tabs" aria-label="Homepage content views">
            <button type="button" class="button is-small" :class="{ 'is-primary': view === 'facts' }" @click="view = 'facts'">Daily fact library</button>
            <button type="button" class="button is-small" :class="{ 'is-primary': view === 'backgrounds' }" @click="view = 'backgrounds'">Fact backgrounds</button>
            <button type="button" class="button is-small" :class="{ 'is-primary': view === 'images' }" @click="view = 'images'">Homepage photos</button>
        </div>
        <HomeFactLibrary v-if="view === 'facts'" />
        <HomeFactBackgroundManager v-else-if="view === 'backgrounds'" />
        <template v-else>
        <div class="manager-header mb-4">
            <div>
                <h1 class="title is-5 has-text-white mb-1">Homepage Images</h1>
                <p class="has-text-grey-light is-size-7">
                    Rotating photos appear on the sides. The centre fact changes at 6 am, noon and 6 pm Mauritius time.
                </p>
            </div>

            <div class="upload-controls">
                <div class="select is-small">
                    <select v-model="uploadRole" aria-label="New image type" :disabled="uploading">
                        <option value="rotating">Rotating photo</option>
                        <option value="daily_fact">Daily fact</option>
                    </select>
                </div>
                <label class="button is-primary has-text-white" :class="{ 'is-loading': uploading }">
                    <input type="file" accept="image/*" hidden :disabled="uploading" @change="uploadImage">
                    Add Image
                </label>
            </div>
        </div>

        <div v-if="loading">
            <Loader />
        </div>

        <div v-else>
            <p v-if="!images.length" class="empty-state">
                No homepage images found.
            </p>

            <div v-else class="image-grid">
                <div v-for="image in images" :key="image.name" class="image-card">
                    <div class="image-preview">
                        <img :src="image.url" :alt="image.name">
                        <HomeFactCaption v-if="image.role === 'daily_fact' && image.fact_text" :text="image.fact_text" />
                    </div>

                    <div class="image-meta">
                        <div>
                            <p class="image-name">{{ image.name }}</p>
                            <p class="is-size-7 has-text-grey-light">
                                {{ formatSize(image.size) }}
                            </p>
                        </div>

                        <div class="image-actions">
                            <div class="select is-small">
                                <select :value="image.role || 'rotating'" :disabled="savingName === image.name"
                                    :aria-label="`Image type for ${image.name}`" @change="updateRole(image, $event)">
                                    <option value="rotating">Rotating photo</option>
                                    <option value="daily_fact">Daily fact</option>
                                </select>
                            </div>
                            <label class="active-toggle">
                                <input type="checkbox" :checked="image.active" :disabled="savingName === image.name"
                                    @change="toggleImage(image, $event)">
                                <span>{{ image.active ? 'Shown' : 'Hidden' }}</span>
                            </label>

                            <button class="button is-small is-danger"
                                :class="{ 'is-loading': deletingName === image.name }"
                                :disabled="deletingName === image.name" @click="deleteImage(image)">
                                Delete
                            </button>
                        </div>
                        <label v-if="image.role === 'daily_fact'" class="fact-editor">
                            <span class="is-size-7">Fact text (optional, heading on first line)</span>
                            <textarea class="textarea is-small" rows="2" maxlength="140" :value="image.fact_text || ''"
                                :disabled="savingName === image.name" @change="updateFactText(image, $event)" />
                        </label>
                    </div>
                </div>
            </div>
        </div>
        </template>
    </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import api from '../api';
import Loader from './common/Loader.vue';
import HomeFactCaption from './HomeFactCaption.vue';
import HomeFactLibrary from './HomeFactLibrary.vue';
import HomeFactBackgroundManager from './HomeFactBackgroundManager.vue';
import { showAlert, showConfirm } from '../composables/dialog';

const images = ref([]);
const view = ref('facts');
const loading = ref(false);
const uploading = ref(false);
const uploadRole = ref('rotating');
const deletingName = ref(null);
const savingName = ref(null);

async function fetchImages() {
    loading.value = true;

    try {
        const { data } = await api.get('/homepage-images');
        images.value = data;
    } catch (error) {
        console.error('Failed to load homepage images:', error);
        await showAlert({
            title: 'Images Failed',
            message: 'Could not load homepage images.',
        });
    } finally {
        loading.value = false;
    }
}

async function uploadImage(event) {
    const file = event.target.files?.[0];
    event.target.value = '';

    if (!file) return;

    const formData = new FormData();
    formData.append('image', file);
    formData.append('role', uploadRole.value);
    uploading.value = true;

    try {
        await api.post('/homepage-images', formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        await fetchImages();
    } catch (error) {
        console.error('Failed to upload homepage image:', error);
        await showAlert({
            title: 'Upload Failed',
            message: 'Could not upload this image. Use JPG, PNG, or WebP under 8 MB.',
        });
    } finally {
        uploading.value = false;
    }
}

async function deleteImage(image) {
    const confirmed = await showConfirm({
        title: 'Delete Image',
        message: `Delete "${image.name}" from the homepage slider?`,
        confirmText: 'Delete',
        cancelText: 'Keep it',
    });

    if (!confirmed) return;

    deletingName.value = image.name;

    try {
        await api.delete(`/homepage-images/${encodeURIComponent(image.name)}`);
        images.value = images.value.filter(item => item.name !== image.name);
    } catch (error) {
        console.error('Failed to delete homepage image:', error);
        await showAlert({
            title: 'Delete Failed',
            message: 'Could not delete this image.',
        });
    } finally {
        deletingName.value = null;
    }
}

async function toggleImage(image, event) {
    const active = event.target.checked;
    savingName.value = image.name;

    try {
        await api.put(`/homepage-images/${encodeURIComponent(image.name)}`, { active });
        image.active = active;
    } catch (error) {
        console.error('Failed to update homepage image:', error);
        event.target.checked = image.active;
        await showAlert({
            title: 'Update Failed',
            message: 'Could not update this image.',
        });
    } finally {
        savingName.value = null;
    }
}

async function updateRole(image, event) {
    const role = event.target.value;
    savingName.value = image.name;

    try {
        await api.put(`/homepage-images/${encodeURIComponent(image.name)}`, { active: image.active, role });
        image.role = role;
    } catch (error) {
        console.error('Failed to update homepage image type:', error);
        event.target.value = image.role || 'rotating';
        await showAlert({ title: 'Update Failed', message: 'Could not change this image type.' });
    } finally {
        savingName.value = null;
    }
}

async function updateFactText(image, event) {
    const factText = event.target.value.trim();
    savingName.value = image.name;

    try {
        await api.put(`/homepage-images/${encodeURIComponent(image.name)}`, { active: image.active, fact_text: factText });
        image.fact_text = factText;
    } catch (error) {
        console.error('Failed to update daily fact:', error);
        event.target.value = image.fact_text || '';
        await showAlert({ title: 'Update Failed', message: 'Could not save this daily fact.' });
    } finally {
        savingName.value = null;
    }
}

function formatSize(bytes) {
    if (!bytes) return '0 KB';

    const mb = bytes / 1024 / 1024;

    if (mb >= 1) {
        return `${mb.toFixed(1)} MB`;
    }

    return `${Math.round(bytes / 1024)} KB`;
}

onMounted(fetchImages);
</script>

<style scoped>
.home-image-manager {
    color: #fff;
}

.home-image-tabs {
    display: flex;
    gap: .5rem;
    flex-wrap: wrap;
    margin-bottom: 1rem;
}

.manager-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.upload-controls {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: .5rem;
}

.image-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 1rem;
}

.image-card {
    background: var(--app-glass);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 12px;
    overflow: hidden;
}

.image-preview {
    position: relative;
    container-type: inline-size;
    aspect-ratio: 16 / 9;
    background: var(--app-glass);
}

.fact-editor {
    width: 100%;
}

.image-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.image-meta {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.8rem;
}

.image-name {
    color: #fff;
    font-size: 0.8rem;
    font-weight: 700;
    max-width: 130px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.image-actions {
    width: 100%;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.active-toggle {
    align-items: center;
    color: rgba(255, 255, 255, 0.72);
    cursor: pointer;
    display: inline-flex;
    font-size: 0.75rem;
    gap: 0.35rem;
    white-space: nowrap;
}


.empty-state {
    color: rgba(255, 255, 255, 0.6);
    padding: 2rem;
    text-align: center;
}

@media (max-width: 768px) {
    .manager-header {
        align-items: stretch;
        flex-direction: column;
    }
}
</style>
