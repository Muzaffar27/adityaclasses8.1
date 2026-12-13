<template>
    <div class="structured-question">
        <p v-if="content.instructions" class="instructions">{{ content.instructions }}</p>
        <p v-if="content.text" class="question-text">{{ content.text }}</p>
        <div v-else-if="markup" ref="mathBox" class="question-maths" :class="{ 'fit-maths': fitMaths }"
            :style="fitMaths ? { '--math-scale': scale } : undefined" v-html="markup"></div>
        <p v-else role="alert">This mathematical expression cannot be displayed. Compare the original PDF and request reprocessing.</p>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { mathMarkup } from '../../../../scripts/questions/structured-maths.mjs';
const props = defineProps({ content: { type: Object, required: true }, fitMaths: Boolean });
const mathBox = ref(null);
const scale = ref(1);
let observer;
// Only the whitelisted MathML renderer builds markup; all node values are XML-escaped.
const markup = computed(() => {
    try { return props.content.math ? `<math xmlns="http://www.w3.org/1998/Math/MathML" display="block">${mathMarkup(props.content.math)}</math>` : ''; }
    catch { return ''; }
});

watch([mathBox, markup, () => props.fitMaths], ([box, , fit]) => {
    observer?.disconnect();
    if (!box || !fit) return;
    const equation = box.firstElementChild;
    if (!equation) return;
    const measure = () => {
        const appliedScale = Number(getComputedStyle(equation).zoom) || 1;
        const naturalWidth = equation.getBoundingClientRect().width / appliedScale;
        if (!box.clientWidth || !naturalWidth) return;
        const fitted = Math.min(1, Math.floor((box.clientWidth - 1) / naturalWidth * 1000) / 1000);
        if (fitted > 0 && Math.abs(fitted - scale.value) > .002) scale.value = fitted;
    };
    observer = new ResizeObserver(measure);
    observer.observe(box);
    observer.observe(equation);
    measure();
}, { flush: 'post' });
onBeforeUnmount(() => observer?.disconnect());
</script>

<style scoped>
.structured-question { min-width: 0; }
.instructions,.question-text { white-space: pre-line; overflow-wrap: anywhere; line-height: 1.65; margin: 0 0 20px; }
.question-text { font-size: 1.15rem; }
.question-maths { max-width: 100%; overflow-x: auto; padding: 18px 4px; }
.question-maths :deep(math) { font-size: 1.8rem; }
.fit-maths { overflow:visible; }
.fit-maths :deep(math) { width:max-content; margin-inline:auto; zoom:var(--math-scale); }
</style>
