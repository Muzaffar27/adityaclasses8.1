<template>
    <span v-if="loading" class="review-count muted" aria-label="Loading pending lesson count">…</span>
    <span v-else-if="error" class="review-count muted" aria-label="Pending lesson count unavailable">!</span>
    <span v-else-if="count > 0" class="review-count pending" :aria-label="label" :title="label">{{ count }}</span>
</template>
<script setup>
import { computed } from 'vue';
const props = defineProps({ count: Number, loading: Boolean, error: Boolean });
const label = computed(() => `${props.count} ${props.count === 1 ? 'lesson' : 'lessons'} pending approval`);
</script>
<style scoped>
.review-count { display:inline-flex; justify-content:center; align-items:center; flex-shrink:0; min-width:23px; min-height:23px; padding:2px 6px; border-radius:999px; font-size:.7rem; font-weight:750; line-height:1; box-sizing:border-box; }
.pending { color:#422006; background:#facc15; border:1px solid #fde047; }
.muted { color:#cbd5e1; background:rgba(148,163,184,.15); }
</style>
