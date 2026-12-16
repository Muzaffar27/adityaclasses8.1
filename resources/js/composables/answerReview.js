import { computed, ref, watch } from 'vue';
import api from '../api';
import { useAuthStore } from '../stores/auth';

export const answerKeyPath = '/admin/question-answer-keys';
const background = { background: true };
const jobs = ref([]);
const lastSaved = ref(null);
let draining = false;

function warnAboutUnsavedApprovals(event) {
    event.preventDefault();
    event.returnValue = '';
}
watch(() => jobs.value.length > 0, pending => {
    if (pending) window.addEventListener('beforeunload', warnAboutUnsavedApprovals);
    else window.removeEventListener('beforeunload', warnAboutUnsavedApprovals);
});

export async function prefetchAnswer(questionId) {
    try {
        const path = `${answerKeyPath}/questions/${questionId}`;
        const { data } = await api.get(path, background);
        if (data.editable_draft || data.approved_key) return data;
        const { data: suggestion } = await api.post(`${path}/generate`, {}, background);
        return { ...data, suggestion };
    } catch {
        // The editor handles loading and retries once the tutor reaches the question.
        return null;
    }
}

export function useAnswerApprovalQueue() {
    const auth = useAuthStore();
    const currentJobs = computed(() => jobs.value.filter(job => job.actorId === auth.user?.id));

    async function drain() {
        if (draining) return;
        draining = true;
        try {
            let job;
            while ((job = currentJobs.value.find(item => item.status === 'queued'))) {
                job.status = 'saving';
                try {
                    if (job.draft) {
                        const { data } = await api.post(`${answerKeyPath}/questions/${job.questionId}`, job.draft, background);
                        job.keyId = data.id;
                        job.draft = null;
                    }
                    if (job.actorId !== auth.user?.id) throw new Error('Sign back in to retry this approval.');
                    await api.post(`${answerKeyPath}/${job.keyId}/approve`, { question_content_hash: job.questionHash }, background);
                    lastSaved.value = { actorId: job.actorId, questionId: job.questionId };
                    jobs.value = jobs.value.filter(item => item !== job);
                } catch (failure) {
                    const data = failure.response?.data;
                    job.error = Object.values(data?.errors ?? {}).flat().join(' ') || data?.message || 'Could not save the approval.';
                    job.status = 'failed';
                }
            }
        } finally {
            draining = false;
        }
    }

    function enqueue(approval) {
        const previous = currentJobs.value.find(job => job.questionId === approval.questionId);
        if (!auth.user?.id || (previous && previous.status !== 'failed')) return false;
        if (previous) jobs.value = jobs.value.filter(job => job !== previous);
        jobs.value.push({ ...approval, actorId: auth.user.id, status: 'queued' });
        drain();
        return true;
    }

    function retry(job) {
        if (job.status !== 'failed') return;
        job.status = 'queued';
        job.error = '';
        drain();
    }

    const acknowledgement = computed(() => lastSaved.value?.actorId === auth.user?.id ? lastSaved.value : null);
    return { jobs: currentJobs, enqueue, retry, acknowledgement };
}
