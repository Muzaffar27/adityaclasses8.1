import { onBeforeUnmount, onMounted } from 'vue';

// Tap immediately and repeat while the same pointer is held down.
export function usePressRepeat(interval = 65) {
    let timer;
    let generation = 0;
    let pointerId = null;

    function stop(event) {
        if (event?.pointerId != null && event.pointerId !== pointerId) return;
        generation++;
        pointerId = null;
        clearTimeout(timer);
    }

    function start(event, action, repeat = action) {
        if (!event.isPrimary || event.button !== 0) return;
        event.preventDefault();
        stop();
        pointerId = event.pointerId;
        event.currentTarget.setPointerCapture(pointerId);
        const current = generation;
        async function run(callback, delay) {
            if (current !== generation) return;
            await callback();
            if (current === generation) timer = setTimeout(() => run(repeat, interval), delay);
        }
        run(action, 300);
    }

    function click(event, action) {
        // Pointer taps already ran on pointerdown. Keep keyboard activation accessible.
        if (event.detail === 0) action();
    }

    onMounted(() => window.addEventListener('blur', stop));
    onBeforeUnmount(() => {
        stop();
        window.removeEventListener('blur', stop);
    });
    return { start, stop, click };
}
