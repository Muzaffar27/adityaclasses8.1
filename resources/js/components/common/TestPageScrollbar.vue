<template>
    <aside class="test-page-scroll"
        :style="{ bottom: 'max(env(safe-area-inset-bottom), ' + keyboardHeight + 'px)' }">
        <PadScrollbar vertical controls="test-reader" label="Scroll test page and working pad"
            :value="position" :max="maximum" :viewport="height" @scroll="scrollTarget" />
    </aside>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import PadScrollbar from './PadScrollbar.vue';

defineProps({ keyboardHeight: { type: Number, default: 0 } });
const height = ref(0);
const maximum = ref(0);
const position = ref(0);

function syncPosition() {
    position.value = Math.max(0, Math.min(window.scrollY, maximum.value));
}
function measure() {
    height.value = document.documentElement.clientHeight;
    maximum.value = Math.max(0, document.documentElement.scrollHeight - height.value);
    syncPosition();
}
function scrollTarget(top) {
    window.scrollTo({ top, behavior: 'instant' });
}

const observer = new ResizeObserver(measure);
onMounted(() => {
    observer.observe(document.body);
    window.addEventListener('resize', measure);
    window.addEventListener('scroll', syncPosition, { passive: true });
    measure();
});
onBeforeUnmount(() => {
    observer.disconnect();
    window.removeEventListener('resize', measure);
    window.removeEventListener('scroll', syncPosition);
});
</script>

<style>
/* Leave a dedicated lane outside the pen surface, including on overlay-scrollbar devices. */
html:has(.test-page-scroll) {
    --test-scroll-width: 44px;
    max-width: 100%;
    overflow-x: hidden;
    scrollbar-width: none;
}
html:has(.test-page-scroll)::-webkit-scrollbar { display: none; }
body:has(.test-page-scroll) {
    max-width: 100%;
    overflow-x: clip;
}
body:has(.test-page-scroll) .main-layout-wrapper {
    box-sizing: border-box;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    padding-right: calc(var(--test-scroll-width) + env(safe-area-inset-right));
}
#test-reader {
    box-sizing: border-box;
    width: 100%;
    min-width: 0;
}
#test-reader .response-sheet {
    min-width: 0;
    max-width: 100%;
    overflow-x: clip;
}
.test-page-scroll {
    position: fixed;
    z-index: 130;
    top: env(safe-area-inset-top);
    right: env(safe-area-inset-right);
    width: var(--test-scroll-width);
    display: flex;
    flex-direction: column;
    background: var(--app-base);
    --app-scroll-thumb: var(--app-accent);
    --app-scroll-active: #dbe2ff;
    --app-scroll-track: #2a3651;
}
.test-page-scroll > .pad-scrollbar { flex: 1; }
.test-page-scroll .scroll-thumb::after {
    content: '';
    position: absolute;
    inset: calc(50% - 4px) 2px auto;
    height: 8px;
    background: repeating-linear-gradient(#3c4b74 0 1.5px, transparent 1.5px 3px);
}
</style>
