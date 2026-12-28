import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useAuthStore } from '../stores/auth';
import api from '../api';
import { syncDelay } from './classroomSocket';
import { isPaired, onClassEvent, sendClassPreview, useClassChannel } from './classroomRealtime';

export function useTestPresence(type, attemptId, questionNumber, answerBoxes) {
    const auth = useAuthStore();
    const classroom = ref(null);
    const connected = useClassChannel(() => auth.isStudent && classroom.value?.grouped && {});
    // Send box transitions, not keystrokes. Coalesce rapid edits but send the first change immediately.
    let lastSent = 0, lastMove = 0, lastQuestion;
    watch([attemptId, questionNumber, () => connected?.value && answerBoxes()], ([attempt, question, boxes], _, cleanup) => {
        if (!attempt || !boxes) return;
        const send = () => {
            lastSent = Date.now();
            if (lastQuestion !== question) lastMove = lastSent;
            lastQuestion = question;
            sendClassPreview({kind:'position', attempt, question, boxes});
        };
        // A move straight after an answer should not wait for the edit debounce.
        const delay = (question === lastQuestion ? lastSent : lastMove) + 160 - Date.now();
        if (delay <= 0) send();
        else {
            const timer = setTimeout(send, delay);
            cleanup(() => clearTimeout(timer));
        }
    });
    const pause = () => {
        if (!auth.isStudent || !attemptId() || !classroom.value?.grouped) return;
        api.post('/test-papers/presence', { type, id: attemptId(), question: questionNumber(), paused: true },
            { background: true, timeout: 4000 }).catch(() => {});
    };
    let timer, sending = false, stopped = false, pending = false;
    onClassEvent('state', ({invite}) => {
        if (invite && invite.attempt === attemptId() && classroom.value?.grouped) {
            const items = classroom.value.items;
            if (!items.some(item => item.id === invite.id)) {
                items.push({id:invite.id, number:invite.number, state:'invited', requested:false});
            }
        }
        if (sending) pending = true;
        else schedule(0);
    });
    function schedule(delay = 250) {
        clearTimeout(timer);
        if (stopped || !auth.isStudent || !attemptId() || document.hidden || sending) return;
        timer = setTimeout(report, Math.max(delay, syncDelay()));
    }
    async function report() {
        if (!auth.isStudent || !attemptId() || document.hidden) return;
        const id = attemptId(), question = questionNumber();
        sending = true;
        try {
            const { data } = await api.post('/test-papers/presence', { type, id, question, classroom: true }, { background: true, timeout: 6000 });
            if (id === attemptId()) classroom.value = data;
        } catch (e) {
            syncDelay(e);
            // A missed update must never block navigating or saving the student's work.
        } finally {
            sending = false;
            schedule(pending ? 0 : id === attemptId() && question === questionNumber() ? (classroom.value?.grouped && !isPaired() ? 6000 : 12000) : 250);
            pending = false;
        }
    }
    const changed = () => { if (document.hidden) pause(); schedule(isPaired() ? 25 : 250); };
    watch(attemptId, () => { classroom.value = null; });
    watch([attemptId, questionNumber, () => auth.isStudent], changed);
    onMounted(() => {
        document.addEventListener('visibilitychange', changed);
        schedule();
    });
    onBeforeUnmount(() => {
        stopped = true;
        pause();
        clearTimeout(timer);
        document.removeEventListener('visibilitychange', changed);
    });
    return classroom;
}
