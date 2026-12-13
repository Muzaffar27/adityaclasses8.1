<template>
    <template v-for="(part, index) in parts" :key="index">
        <span v-if="Array.isArray(part)" class="fraction" role="math" :aria-label="`${part[0]} over ${part[1]}`">
            <span aria-hidden="true">{{ part[0] }}</span><span aria-hidden="true">{{ part[1] }}</span>
        </span><template v-else>{{ part }}</template>
    </template>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({ text: { type: String, required: true } });
const parts = computed(() => props.text
    .split(/((?<![\w/])-?\d+\s*\/\s*-?\d+(?![\w/]))/g)
    .map((part, index) => index % 2 ? part.split('/').map(number => number.trim()) : part));
</script>

<style scoped>
.fraction {
    display: inline-grid;
    text-align: center;
    vertical-align: middle;
    line-height: 1.05;
    margin-inline: .12em;
    font-variant-numeric: tabular-nums;
}
.fraction > span { padding: .1em .19em; }
.fraction > span:first-child { border-bottom: .07em solid currentColor; }
</style>
