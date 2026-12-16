<template>
    <button type="button" class="classroom-visibility" :class="{ 'is-visible': visible }"
        :aria-label="`${action} ${topic} for classroom students`" :title="description" :aria-describedby="hintId"
        :disabled="busy || !course?.classroom_topic || course.classroom_topic.first" @click.stop="$emit('change')">
        {{ action }}
        <span :id="hintId" class="is-sr-only">{{ description }}</span>
    </button>
</template>

<script setup>
import { computed, useId } from 'vue'

const props = defineProps({
    topic: { type: String, required: true },
    course: { type: Object, default: null },
    busy: Boolean,
})
defineEmits(['change'])

const hintId = useId()
const visible = computed(() => Boolean(props.course?.classroom_topic?.visible))
const action = computed(() => visible.value ? 'Hide' : 'Show')
const description = computed(() => {
    if (!props.course) return 'Choose a grade and subject to manage classroom visibility.'
    const course = [props.course.grade?.name, props.course.subject?.name].filter(Boolean).join(' · ')
    const caption = props.course.classroom_topic?.first ? 'The first topic is always visible to classroom students.'
        : !props.course.classroom_topic ? 'This topic has no active lessons.'
        : `${action.value} ${props.topic} for classroom students`
    return course ? `${caption} (${course})` : caption
})
</script>

<style scoped>
.classroom-visibility {
    display: inline-grid;
    place-items: center;
    flex: 0 0 52px;
    width: 52px;
    height: 30px;
    padding: 0;
    border: 1px solid #526080;
    border-radius: 999px;
    background: #28344e;
    color: #d6e1f4;
    font: inherit;
    font-size: .75rem;
    font-weight: 650;
    cursor: pointer;
    transition: background .18s ease, transform .18s ease;
}
.classroom-visibility.is-visible { background: #15594e; border-color: #419181; color: #ccfbf1; }
.classroom-visibility:hover:not(:disabled) { transform: translateY(-1px); filter: brightness(1.18); }
.classroom-visibility:focus-visible { outline: 2px solid #a5f3df; outline-offset: 3px; }
.classroom-visibility:disabled { opacity: .65; cursor: default; }

@media (max-width: 767px) {
    .classroom-visibility { flex-basis: 56px; width: 56px; height: 40px; }
}

@media (prefers-reduced-motion: reduce) {
    .classroom-visibility { transition: none; }
}
</style>
