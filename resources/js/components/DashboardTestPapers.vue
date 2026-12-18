<template>
    <article class="test-card dashboard-papers" :class="{ 'papers-expanded': expanded, 'card-click-surface': !expanded || error }" aria-labelledby="dashboard-papers-heading">
        <header class="quick-card-heading">
            <span class="quick-card-icon"><ClipboardDocumentCheckIcon aria-hidden="true" /></span>
            <h3 id="dashboard-papers-heading">Test papers</h3>
            <router-link v-if="papers.length && !error" class="quick-card-link card-secondary-action" :to="{ name: 'testPapers' }">All papers <ArrowUpRightIcon aria-hidden="true" /></router-link>
        </header>
        <p v-if="error" class="papers-message" role="status">Could not load your papers. <button type="button" class="card-secondary-action" @click="load(currentPage)">Try again</button></p>
        <p v-else-if="loading && !papers.length" class="papers-message" role="status">Loading your papers…</p>
        <p v-else-if="!papers.length" class="papers-message">You’re all caught up.</p>
        <ol v-else class="papers-list" :aria-busy="loading">
            <li v-for="item in visiblePapers" :key="item.id" :class="{ 'card-click-surface': expanded, 'is-next': item.id === attention.next?.id }">
                <div class="paper-details">
                    <span v-if="item.id === attention.next?.id" class="next-label">Up next</span>
                    <strong>{{ item.subject }}</strong>
                    <small v-if="expanded">{{ item.grade }}<template v-if="item.available_at"> · {{ paperDate(item.available_at) }}</template></small>
                </div>
                <router-link v-if="expanded" class="card-primary-action" :to="{ name: 'testPaper', params: { paper: item.id } }" :aria-label="`${actionLabel(item.status)} ${item.subject} test paper`">{{ actionLabel(item.status) }}<ArrowUpRightIcon aria-hidden="true" /></router-link>
            </li>
        </ol>
        <footer class="quick-card-actions">
            <button v-if="!error && (expanded || papers.length > 1 || lastPage > 1)" type="button" class="paper-disclosure card-secondary-action" :aria-expanded="expanded" @click="togglePapers">{{ expanded ? 'Show fewer papers' : 'More papers' }}</button>
            <small v-if="expanded && !error && attention.total" class="paper-count">{{ attention.total }} to do</small>
            <nav v-if="expanded && !error && lastPage > 1" aria-label="Dashboard test paper pages">
                <button type="button" :disabled="loading || currentPage === 1" @click="load(currentPage - 1)">Previous</button>
                <span>{{ currentPage }} / {{ lastPage }}</span>
                <button type="button" :disabled="loading || currentPage === lastPage" @click="load(currentPage + 1)">Next</button>
            </nav>
            <router-link v-if="!expanded && !error && firstPaper" class="quick-card-button card-primary-action" :to="{ name: 'testPaper', params: { paper: firstPaper.id } }" :aria-label="`${actionLabel(firstPaper.status)} ${firstPaper.subject} test paper`">{{ actionLabel(firstPaper.status) }}</router-link>
            <router-link v-else-if="error || (!expanded && !loading && !firstPaper)" class="quick-card-button card-primary-action" :to="{ name: 'testPapers' }" aria-label="Browse test papers">Browse</router-link>
        </footer>
    </article>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { ArrowUpRightIcon, ClipboardDocumentCheckIcon } from '@heroicons/vue/24/outline';
import api from '../api';
import { useAuthStore } from '../stores/auth';
import { useTestPaperAttentionStore } from '../stores/testPaperAttention';

const auth = useAuthStore();
const attention = useTestPaperAttentionStore();
const papers = ref([]), loading = ref(false), error = ref(false), currentPage = ref(1), lastPage = ref(1);
const expanded = ref(false);
const firstPaper = computed(() => papers.value[0]);
const visiblePapers = computed(() => expanded.value ? papers.value : papers.value.slice(0, 1));
let requestNumber = 0, controller;
const actionLabel = status => status === 'available' ? 'Start' : 'Resume';
const paperDate = value => {
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '' : new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Indian/Mauritius' }).format(date);
};

function togglePapers() {
    expanded.value = !expanded.value;
    if (!expanded.value && currentPage.value !== 1) {
        papers.value = [];
        load();
    }
}

async function load(page = 1) {
    controller?.abort();
    const request = ++requestNumber;
    if (!auth.user?.id) { papers.value = []; loading.value = error.value = false; return; }
    controller = new AbortController();
    loading.value = true; error.value = false;
    try {
        const { data } = await api.get('/test-papers', { params: { page, per_page: 5, pending_only: 1 }, signal: controller.signal });
        if (request !== requestNumber) return;
        if (page > (data.last_page || 1)) return load(data.last_page || 1);
        papers.value = data.data || [];
        currentPage.value = data.current_page || page;
        lastPage.value = data.last_page || 1;
    } catch (e) {
        if (request === requestNumber && e.code !== 'ERR_CANCELED') error.value = true;
    } finally { if (request === requestNumber) loading.value = false; }
}
watch(() => auth.user?.id, () => { expanded.value = false; papers.value = []; currentPage.value = lastPage.value = 1; load(); }, { immediate: true, flush: 'sync' });
watch(() => [attention.total, attention.next?.id, attention.next?.status], () => load());
onBeforeUnmount(() => { requestNumber++; controller?.abort(); });
</script>

<style scoped>
.dashboard-papers {
    display: flex;
    flex-direction: column;
    min-width: 0;
    min-height: 98px;
    padding: .65rem .85rem;
    border: 1px solid #f472b64a;
    border-radius: var(--quick-radius, 16px);
    background: radial-gradient(ellipse at top left, #ec489926, transparent 80%), var(--app-panel);
    color: var(--app-text);
}
.dashboard-papers { --quick-accent: #f9a8d4; --quick-icon-bg: #ec489924; --quick-button-text: #4a1631; }
.dashboard-papers:not(.papers-expanded) {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    grid-template-rows: auto 1fr;
    align-items: end;
    column-gap: .5rem;
}
.dashboard-papers:not(.papers-expanded) .quick-card-heading { grid-column: 1 / -1; align-self: start; }
.dashboard-papers:not(.papers-expanded) .quick-card-actions { grid-column: 2; }
.papers-list { list-style: none; margin: 0; padding: 0; }
.papers-list li { display: flex; align-items: center; gap: .5rem; padding: .15rem 0; }
.papers-list li + li { border-top: 1px solid var(--app-border); }
.paper-details { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.paper-details strong, .paper-details small, .next-label { display: block; }
.paper-details strong { color: var(--app-text); font-size: .85rem; font-weight: 650; }
.paper-details small { color: var(--app-muted); font-size: .74rem; }
.next-label { color: #f9a8d4; font-size: .7rem; font-weight: 650; }
.papers-list a { display: inline-flex; align-items: center; gap: .3rem; flex-shrink: 0; min-height: 44px; padding: .35rem .6rem; border: 1px solid #f472b64d; border-radius: 8px; color: #fce7f3; background: #ec48991a; font-size: .77rem; font-weight: 700; }
.papers-list .is-next a { background: #f9a8d4; border-color: #f9a8d4; color: #4a1631; }
.dashboard-papers a:hover { opacity: .9; }
.dashboard-papers a:focus-visible, .dashboard-papers button:focus-visible { outline: 2px solid #f9a8d4; outline-offset: 2px; }
.dashboard-papers a svg { width: 14px; height: 14px; }
.papers-message { margin: .25rem 0; color: var(--app-muted); font-size: .8rem; }
.paper-count { color: var(--app-muted); font-size: .74rem; }
.dashboard-papers nav { display: flex; align-items: center; gap: .4rem; font-size: .75rem; }
.dashboard-papers button { min-height: 44px; border: 1px solid #f472b64d; border-radius: 8px; padding: .3rem .5rem; background: #ec48991a; color: #fce7f3; font: inherit; font-size: .76rem; cursor: pointer; }
.dashboard-papers .paper-disclosure { margin-right: auto; padding-inline: 0 .4rem; border-color: transparent; background: transparent; color: #f9a8d4; }
.dashboard-papers.papers-expanded .quick-card-actions { flex-wrap: wrap; }
.dashboard-papers button:disabled { opacity: .45; cursor: default; }
</style>
