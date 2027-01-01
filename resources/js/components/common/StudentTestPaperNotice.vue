<template>
    <aside v-if="visible" class="paper-notice card-click-surface" role="status" aria-label="Test paper reminder">
        <span class="notice-icon"><ClipboardDocumentCheckIcon aria-hidden="true" /></span>
        <div class="notice-copy">
            <strong>{{ attention.next.status === 'started' ? 'Resume your test' : 'Test paper ready' }}</strong>
            <p>{{ attention.next.subject }}<template v-if="attention.total > 1"> · {{ attention.total }} to do</template></p>
        </div>
        <router-link class="card-primary-action" :aria-label="`${attention.next.status === 'started' ? 'Resume' : 'Open'} ${attention.next.subject} test paper`" :to="{ name: 'testPaper', params: { paper: attention.next.id } }">
            {{ attention.next.status === 'started' ? 'Resume' : 'Open' }}<ArrowUpRightIcon aria-hidden="true" />
        </router-link>
    </aside>
</template>

<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import { ArrowUpRightIcon, ClipboardDocumentCheckIcon } from '@heroicons/vue/24/outline';
import { useAuthStore } from '../../stores/auth';
import { useTestPaperAttentionStore } from '../../stores/testPaperAttention';

const auth = useAuthStore();
const route = useRoute();
const attention = useTestPaperAttentionStore();
const visible = computed(() => auth.isLoggedIn && attention.next
    && !['dashboard', 'testPapers', 'testPaper', 'testPaperDemo', 'topicPractice'].includes(route.name));
let interval;
function refresh() {
    if (auth.isLoggedIn && !document.hidden && navigator.onLine) attention.refresh();
}
watch(() => auth.user?.id, refresh);
onMounted(() => {
    refresh();
    interval = setInterval(refresh, 30000);
    window.addEventListener('focus', refresh);
    window.addEventListener('online', refresh);
    document.addEventListener('visibilitychange', refresh);
});
onUnmounted(() => {
    clearInterval(interval);
    window.removeEventListener('focus', refresh);
    window.removeEventListener('online', refresh);
    document.removeEventListener('visibilitychange', refresh);
});
</script>

<style scoped>
.paper-notice {
    display: grid;
    grid-template-columns: 20px minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px;
    box-sizing: border-box;
    width: 100%;
    margin: 0 auto 10px;
    padding: 5px 10px;
    border: 1px solid #f472b64d;
    border-radius: 10px;
    background: linear-gradient(110deg, #3b192d, #25131f);
    color: #fce7f3;
}
.notice-icon {
    display: grid;
    place-items: center;
    width: 22px;
    color: #f9a8d4;
}
.notice-icon svg { width: 21px; height: 21px; }
.notice-copy { min-width: 0; overflow-wrap: anywhere; }
.notice-copy strong { display: block; color: #f9a8d4; font-size: .82rem; font-weight: 700; line-height: 1.3; }
.notice-copy p { margin: 1px 0 0; color: #d7b6c8; font-size: .72rem; line-height: 1.35; }
.paper-notice a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    box-sizing: border-box;
    min-height: 44px;
    padding: 5px 10px;
    border: 1px solid #f472b64d;
    border-radius: 10px;
    background: #ec48991f;
    color: #fce7f3;
    font-size: 12px;
    font-weight: 750;
    line-height: 1.4;
    text-decoration: none;
    white-space: nowrap;
    transition: background .15s;
}
.paper-notice a svg { width: 15px; height: 15px; }
.paper-notice a:hover { background: #ec489938; }
.paper-notice a:focus-visible { outline: 3px solid #f9a8d4; outline-offset: 4px; }
@media (max-width: 600px) {
    .paper-notice { gap: 6px; padding: 4px 7px; }
    .notice-icon svg { width: 18px; height: 18px; }
    .paper-notice a { padding-inline: 8px; }
}
</style>
