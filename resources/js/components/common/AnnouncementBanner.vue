<template>
    <aside v-if="message" class="announcement-banner" :class="{ 'announcement-short': canCollapse && !expanded, 'is-preview': preview }" aria-label="Announcement" role="status">
        <span class="ann-icon" aria-hidden="true">📢</span>
        <div class="announcement-copy">
            <strong v-if="message.title">{{ message.title }}</strong>
            <p v-if="message.body">{{ message.body }}</p>
        </div>
        <button v-if="canCollapse" class="announcement-toggle" type="button" :aria-expanded="expanded" @click="expanded = !expanded">{{ expanded ? 'Less' : 'More' }}</button>
    </aside>
</template>

<script setup>
import { computed, onMounted, onBeforeUnmount, ref, watch } from 'vue';
import api from '../../api';

const props = defineProps({ preview: Object });
const current = ref(null);
const message = computed(() => props.preview ?? current.value);
const expanded = ref(false);
const canCollapse = computed(() => !props.preview && !!message.value?.body && (message.value.body.length > 90 || message.value.body.includes('\n')));
watch(() => message.value?.body, () => { expanded.value = false; });
let timer, deadline, request;

function checkExpiry() {
    clearTimeout(timer);
    if (!deadline) return;
    const remaining = deadline - Date.now();
    if (remaining <= 0) current.value = null;
    else timer = setTimeout(checkExpiry, Math.min(remaining, 86400000));
}

async function refresh() {
    checkExpiry();
    if (document.hidden || request) return;
    request = new AbortController();
    const started = Date.now();
    try {
        const { data } = await api.get('/announcement', { signal: request.signal });
        if (request.signal.aborted) return;
        current.value = data.enabled ? data : null;
        deadline = data.expires_at ? started + (Date.parse(data.expires_at) - Date.parse(data.server_time)) : null;
        checkExpiry();
    } catch {
        // A failed refresh must not extend an existing deadline.
    } finally {
        request = null;
    }
}

onMounted(() => {
    if (props.preview) return;
    refresh();
    document.addEventListener('visibilitychange', refresh);
    window.addEventListener('online', refresh);
});
onBeforeUnmount(() => {
    request?.abort();
    clearTimeout(timer);
    document.removeEventListener('visibilitychange', refresh);
    window.removeEventListener('online', refresh);
});
</script>

<style scoped>
.announcement-banner {
    display: flex;
    align-items: flex-start;
    width: 100%;
    box-sizing: border-box;
    gap: 10px;
    margin-bottom: 1rem;
    padding: 12px 14px;
    border: 1px solid rgba(245, 158, 11, .2);
    border-radius: 14px;
    background: rgba(245, 158, 11, .08);
    color: #fcd34d;
    font-size: .8rem;
    line-height: 1.45;
    overflow-wrap: anywhere;
}
.ann-icon { flex: none; font-size: 18px; margin-top: 2px; }
.announcement-copy { flex: 1; min-width: 0; }
.announcement-banner strong { color: inherit; font-weight: 600; }
.announcement-banner p { margin: 2px 0 0; white-space: pre-wrap; color: #d97706; font-size: .73rem; }
.announcement-toggle { display: none; flex: none; min-height: 44px; border: 0; border-radius: 8px; padding: 4px 8px; background: #f59e0b1a; color: #fcd34d; font: inherit; font-weight: 700; cursor: pointer; }
@media (max-width: 600px) {
    .announcement-banner:not(.is-preview) { align-items: center; gap: 7px; margin-bottom: 8px; padding: 5px 8px; border-radius: 10px; }
    .announcement-banner:not(.is-preview) .ann-icon { font-size: 15px; }
    .announcement-toggle { display: inline-flex; align-items: center; }
    .announcement-short .announcement-copy p { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; }
}
</style>
