<template>
    <Loader v-if="loading" />
    <div v-else-if="loadFailed" role="alert">
        Could not load the announcement.
        <button class="button is-small" @click="load">Retry</button>
    </div>
    <form v-else class="announcement-panel" @input="feedback = ''" @submit.prevent="save">
        <header>
            <h2>Announcement</h2>
            <label class="visibility-control">
                <input v-model="form.enabled" :disabled="saving" type="checkbox" />
                Show on Home and Dashboard
            </label>
        </header>
        <fieldset :disabled="saving">
            <label>Title
                <input class="input custom-input" v-model.trim="form.title" maxlength="200" :required="form.enabled" />
            </label>
            <label>Message
                <textarea class="textarea custom-input" v-model="form.body" maxlength="5000" rows="3" :required="form.enabled"></textarea>
            </label>
            <div class="duration-box">
                <h3><ClockIcon aria-hidden="true" /> Show for</h3>
                <div class="duration-controls">
                    <input v-if="form.unit !== 'none'" aria-label="Duration" class="input custom-input"
                        type="number" inputmode="numeric" min="1" max="999" required v-model.number="form.duration" />
                    <div class="unit-options" role="radiogroup" aria-label="Duration unit">
                        <label v-for="(label, unit) in units" :key="unit">
                            <input type="radio" name="unit" v-model="form.unit" :value="unit" />
                            <span>{{ label }}</span>
                        </label>
                    </div>
                </div>
                <p v-if="!form.enabled">Hidden after saving.</p>
                <p v-else-if="form.unit === 'none'">Visible until you switch it off.</p>
                <p v-else>Saving starts a new timer.</p>
                <p v-if="expiry" class="expiry">{{ expired ? 'Expired' : 'Current expiry' }} &middot; {{ expiry }} (Mauritius)</p>
            </div>
        </fieldset>
        <div v-if="form.title || form.body">
            <h3>Preview</h3>
            <AnnouncementBanner :preview="form" />
        </div>
        <footer>
            <span role="status" :class="{ failure: failed }">{{ feedback }}</span>
            <button type="submit" class="button save-announcement" :disabled="saving">{{ saving ? 'Saving...' : 'Save announcement' }}</button>
        </footer>
    </form>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import { ClockIcon } from '@heroicons/vue/24/outline';
import api from '../api';
import Loader from './common/Loader.vue';
import AnnouncementBanner from './common/AnnouncementBanner.vue';

const units = { hours: 'Hours', days: 'Days', months: 'Months', none: 'No expiry' };
const loading = ref(true), loadFailed = ref(false), saving = ref(false);
const form = ref({}), feedback = ref(''), failed = ref(false);
const expiry = ref(''), expired = ref(false);

function populate(data) {
    form.value = {
        enabled: Boolean(data.enabled), title: data.title ?? '', body: data.body ?? '',
        type: data.type || 'warning', unit: data.unit || 'none', duration: data.duration ?? 1,
    };
    expired.value = !data.enabled && Boolean(data.expires_at);
    expiry.value = data.expires_at ? new Date(data.expires_at).toLocaleString('en-GB', {
        timeZone: 'Indian/Mauritius', dateStyle: 'medium', timeStyle: 'short',
    }) : '';
}

async function load() {
    loading.value = true;
    loadFailed.value = false;
    try {
        populate((await api.get('/admin/announcement')).data);
    } catch {
        loadFailed.value = true;
    } finally {
        loading.value = false;
    }
}

async function save() {
    if (saving.value) return;
    saving.value = true;
    feedback.value = '';
    failed.value = false;
    try {
        const { data } = await api.post('/announcement/save', form.value);
        populate(data);
        feedback.value = data.enabled ? 'Announcement published.' : 'Announcement hidden.';
    } catch (error) {
        failed.value = true;
        feedback.value = error.response?.data?.message || 'Could not save. Please try again.';
    } finally {
        saving.value = false;
    }
}
onMounted(load);
</script>

<style scoped>
.announcement-panel {
    display: grid;
    gap: 1rem;
    width: 100%;
    box-sizing: border-box;
    padding: clamp(.75rem, 2vw, 1.4rem);
    border: 1px solid #ffffff1f;
    border-radius: 18px;
    background: var(--app-glass);
    color: var(--app-text, white);
    font-size: .88rem;
}
.announcement-panel > *, fieldset { min-width: 0; }
header, footer, .visibility-control, h3, .duration-controls {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: .6rem;
}
header, footer { justify-content: space-between; }
h2 { font-size: 1.1rem; font-weight: 700; }
h3, fieldset > label { display: flex; font-weight: 650; }
h3 { margin-bottom: .6rem; }
h3 svg { width: 1.15rem; height: 1.15rem; color: #a5b4fc; }
.visibility-control { cursor: pointer; }
.visibility-control input { width: 1.1rem; height: 1.1rem; accent-color: #818cf8; }
fieldset { display: grid; gap: .9rem; padding: 0; border: 0; }
fieldset > label { flex-direction: column; gap: .35rem; min-width: 0; }
.duration-box { background: #818cf810; padding: .85rem; border-radius: 14px; min-width: 0; }
.duration-controls .input { width: 5rem; height: 44px; text-align: center; }
.unit-options { display: flex; flex: 1 1 19rem; gap: .3rem; flex-wrap: wrap; }
.unit-options label { cursor: pointer; flex: 1 0 auto; position: relative; }
.unit-options input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.unit-options span {
    display: grid;
    place-items: center;
    min-height: 44px;
    padding: .35rem .5rem;
    border-radius: 10px;
    border: 1px solid #ffffff24;
    font-size: .8rem;
    font-weight: 600;
}
.unit-options input:checked + span { background: #28385e; border-color: #7489bd; color: white; }
.button.save-announcement { color: #fff; background: #30549b; border-color: #466cb6; font-weight: 650; }
.button.save-announcement:hover { background: #395fa8; }
.button.save-announcement:focus-visible { outline: 2px solid #b5cbff; outline-offset: 3px; }
.unit-options input:focus-visible + span { outline: 2px solid white; outline-offset: 2px; }
.duration-box p { font-size: .8rem; color: #cbd5e1; margin-top: .55rem; }
.duration-box .expiry { color: #99f6e4; }
footer span { flex: 1; color: #99f6e4; overflow-wrap: anywhere; }
footer .failure { color: #fda4af; }
@media (max-width: 520px) {
    .unit-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .duration-controls .input, footer button { width: 100%; }
}
</style>
