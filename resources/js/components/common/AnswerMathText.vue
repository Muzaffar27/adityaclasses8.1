<template>
    <span class="math-text" v-html="markup"></span>
</template>

<script setup>
import { computed } from 'vue';
import { formatMathText } from '../../utils/mathPresentation.mjs';

const props = defineProps({ text: { type: String, required: true } });
// formatMathText escapes prose and builds MathML exclusively with known elements.
const markup = computed(() => formatMathText(props.text));
</script>

<style scoped>
.math-text :deep(.inline-math) {
    display: inline-block;
    max-width: 100%;
    overflow-x: auto;
    vertical-align: middle;
    padding-block: .12em;
}
.math-text :deep(math) { font-size: 1.1em; line-height: 1.3; }
</style>
