<template>
  <div v-if="headline" class="home-fact-caption">
    <span class="fact-label">Daily fact</span>
    <p class="fact-headline" :class="{ 'fact-headline--single': !detail }">{{ headline }}</p>
    <p v-if="detail" class="fact-detail">{{ detail }}</p>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({ text: { type: String, default: '' } });
const lines = computed(() => props.text.split('\n').map(line => line.trim()).filter(Boolean));
const headline = computed(() => lines.value[0] || '');
const detail = computed(() => lines.value.slice(1).join(' '));
</script>

<style scoped>
@font-face {
  font-family: 'Space Grotesk';
  font-style: normal;
  font-weight: 400 500;
  font-display: swap;
  src: url('../../fonts/space-grotesk-latin.woff2') format('woff2');
}

.home-fact-caption {
  position: absolute;
  inset: auto 0 0;
  z-index: 3;
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 26px var(--fact-padding-end, 14px) 12px var(--fact-padding-start, 14px);
  color: #f8f7f3;
  background: linear-gradient(to top, #080f1eea 0%, #080f1eba 64%, transparent 100%);
  font-family: 'Space Grotesk', system-ui, sans-serif;
  overflow-wrap: anywhere;
  pointer-events: none;
}

.fact-label {
  color: #e8cda4;
  font-size: .65rem;
  font-weight: 500;
  line-height: 1.2;
  letter-spacing: .085em;
  text-transform: uppercase;
}

.fact-headline {
  margin: 0;
  font-size: clamp(1.15rem, 8cqi, 2.1rem);
  font-weight: 500;
  line-height: 1.08;
  letter-spacing: -.035em;
  text-shadow: 0 1px 6px #0008;
}

.fact-headline--single {
  font-size: clamp(.95rem, 5.5cqi, 1.4rem);
}

.fact-detail {
  margin: 0;
  color: #e6e8eb;
  font-size: clamp(.72rem, 3.4cqi, .94rem);
  font-weight: 400;
  line-height: 1.25;
  letter-spacing: -.01em;
}
</style>
