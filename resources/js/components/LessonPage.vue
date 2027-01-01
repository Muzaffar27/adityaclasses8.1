<template>
    <Layout title="Lessons" :loading="loading">
        <div v-if="!loading && lessons.length > 0">
            <div class="lesson-finder glass-card mb-4">
                <div class="finder-main">
                    <div class="search-control">
                        <MagnifyingGlassIcon class="search-icon" />
                        <input class="input finder-input" v-model="searchQuery"
                            placeholder="Search topics or subtopics">
                    </div>
                    <button v-if="hasActiveFilters" class="button is-small is-dark-accent" @click="clearFilters">Clear</button>
                </div>
            </div>

            <div v-if="filteredLessons.length === 0" class="empty-results glass-card p-4 has-text-centered">
                <p class="has-text-white has-text-weight-semibold mb-1">No lessons found</p>
                <p class="has-text-grey-light is-size-7">Try a different topic or subtopic.</p>
            </div>

            <button v-if="practiceFailed" class="button is-small mb-2" @click="loadPractice">Retry loading practice tests</button>
            <div v-for="group in paginatedTopics" :key="group.topic">

                <div class="topic-header mb-3">
                    <div class="topic-header-row">
                        <div class="topic-main clickable-card" role="button" tabindex="0"
                            :title="group.topic" :aria-label="group.topic + (group.isCompleted ? ', completed' : '')"
                            :aria-expanded="isTopicOpen(group.topic)" @click.stop="toggleTopic(group.topic)"
                            @keydown.enter.prevent="toggleTopic(group.topic)" @keydown.space.prevent="toggleTopic(group.topic)">
                            <h2 class="topic-name">{{ group.topic }}</h2>
                        </div>
                        <span v-if="group.isCompleted" class="topic-completed-tick" aria-hidden="true"><CheckIcon /></span>
                        <div class="topic-practice-zone"
                            :data-practice-state="group.practice ? (group.practice.resume ? 'resume' : group.practice.completed ? 'again' : 'start') : undefined"
                            @click.stop>
                            <router-link v-if="group.practice" class="topic-practice"
                                :to="{ name: 'topicPractice', query: { pool: group.practice.id } }">
                                <PencilSquareIcon aria-hidden="true" />
                                <span>{{ group.practice.resume ? 'Resume practice' : group.practice.completed ? 'Practice again' : 'Start practice' }}</span>
                            </router-link>
                            <button v-else type="button" class="topic-practice" disabled :title="practiceUnavailable">
                                <PencilSquareIcon aria-hidden="true" />
                                <span>Practice unavailable</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="accordion-wrapper" :class="{ open: isTopicOpen(group.topic) }">
                    <div class="accordion-inner">
                        <div class="expanded-topic-heading" v-if="isTopicOpen(group.topic)">
                            <h3 class="expanded-topic-name">{{ group.topic }}</h3>
                            <template v-if="group.paperStatus">
                                <router-link v-if="group.paperStatus.paper_id" class="topic-paper-chip"
                                    :to="{ name: 'testPaper', params: { paper: group.paperStatus.paper_id } }">
                                    <DocumentTextIcon aria-hidden="true" /> {{ paperStatusLabel(group.paperStatus) }}
                                    <ArrowRightIcon aria-hidden="true" />
                                </router-link>
                                <span v-else class="topic-paper-chip" :data-status="group.paperStatus.status">
                                    <DocumentTextIcon aria-hidden="true" /> {{ paperStatusLabel(group.paperStatus) }}
                                </span>
                            </template>
                        </div>
                        <div v-if="group.hasSubTopics" class="subtopic-list px-2 py-3">
                            <div v-for="subtopic in group.subtopics" :key="subtopic.key" class="subtopic-block">
                                <div class="glass-card subtopic-header clickable-card"
                                    @click.stop="toggleSubTopic(group.topic, subtopic.name)">
                                    <div class="subtopic-header-row">
                                        <div class="subtopic-marker"></div>
                                        <h3 class="subtopic-title mb-0 header-list-title">{{ subtopic.name }}</h3>
                                        <span class="tag is-dark-accent lesson-count-tag">
                                            {{ subtopic.lessons.length }} lessons
                                        </span>

                                        <div class="header-arrow">
                                            <ChevronRightIcon class="hero-icon-sm arrow-icon"
                                                :class="{ 'is-open': isSubTopicOpen(group.topic, subtopic.name) }" />
                                        </div>
                                    </div>
                                </div>

                                <div class="accordion-wrapper"
                                    :class="{ open: isSubTopicOpen(group.topic, subtopic.name) }">
                                    <div class="accordion-inner">
                                        <div class="columns is-mobile is-multiline px-2 py-3">
                                            <div class="column is-12-mobile is-6-tablet is-4-desktop"
                                                v-for="lesson in subtopic.lessons" :key="lesson.id">
                                                <div v-if="isSelectedLesson(lesson)"
                                                    class="card glass-card inline-video-card"
                                                    :data-lesson-player="lesson.id">
                                                    <div class="video-header p-4 is-flex is-align-items-center">
                                                        <div class="header-content">
                                                            <h3
                                                                class="has-text-white is-size-6-mobile is-size-5-tablet line-clamp-1">
                                                                {{ lesson.title }}
                                                            </h3>
                                                            <span v-if="videoMode === 'answer'" class="answer-video-badge">Answer video</span>
                                                            <p v-if="getSubTopic(lesson)"
                                                                class="modal-sub-topic line-clamp-1">
                                                                {{ getSubTopic(lesson) }}
                                                            </p>
                                                        </div>
                                                        <button class="close-btn ml-auto" @click.stop="closeLesson">
                                                            <XMarkIcon class="hero-icon-sm" />
                                                        </button>
                                                    </div>

                                                    <div class="video-container">
                                                        <iframe :key="`${lesson.id}-${videoMode}`"
                                                            :src="getVideoUrl(lesson)" frameborder="0"
                                                            allow="autoplay; fullscreen; picture-in-picture"
                                                            allowfullscreen webkitallowfullscreen mozallowfullscreen
                                                            class="video-frame" @load="onVideoLoaded" />

                                                        <div v-if="isVideoLoading" class="video-loading">
                                                            <div class="loader"></div>
                                                            <p class="mt-2">Buffering...</p>
                                                        </div>
                                                    </div>
                                                    <LessonCompletionCheckbox v-if="hasAccess && (videoMode === 'answer' ? lesson.answer_vimeo_url : lesson.vimeo_url)" :lesson="lesson" :video-type="videoMode" @completed="applyLessonProgress(lesson.id, $event)" />
                                                    <LessonPdfResources :lesson="lesson"
                                                        :showing-answer-video="videoMode === 'answer'"
                                                        @play-answer-video="playAnswerVideo(lesson)"
                                                        @play-lesson-video="playLessonVideo" />
                                                </div>

                                                <div v-else
                                                    class="card glass-card clickable-card fixed-card lesson-card"
                                                    :class="{ 'pdf-only-card': isPdfOnlyLesson(lesson) }"
                                                    @click="hasAccess && openPrimaryLesson(lesson)">

                                                    <div v-if="!hasAccess" class="locked-overlay">
                                                        <LockClosedIcon class="hero-icon-sm mr-2" />
                                                        <span>Locked</span>
                                                    </div>

                                                    <div class="card-content lesson-card-content">
                                                        <div class="lesson-copy">
                                                            <div class="lesson-heading">
                                                                <p class="lesson-title">{{ lesson.title }}</p>
                                                                <span v-if="lesson.part_number" class="part-badge">
                                                                    Part {{ lesson.part_number }}
                                                                </span>
                                                            </div>
                                                            <p v-if="lesson.description" class="lesson-description">
                                                                {{ lesson.description }}
                                                            </p>
                                                        </div>

                                                        <div class="lesson-meta">
                                                            <template v-if="isPdfOnlyLesson(lesson)">
                                                                <DocumentTextIcon class="lesson-format-icon" />
                                                                <span class="pdf-lesson-format">{{ lesson.has_lesson_pdf ? 'Notes' : 'Questions' }}</span>
                                                            </template>
                                                            <template v-else>
                                                                <span class="duration-label">Duration:</span>
                                                                <span
                                                                :class="{ 'duration-missing': !hasDuration(lesson.duration) }">
                                                                    {{ formatDuration(lesson.duration) }}
                                                                </span>
                                                            </template>
                                                        </div>

                                                        <div v-if="isPdfOnlyLesson(lesson)"
                                                            class="icon-circle pdf-icon-circle">
                                                            <DocumentTextIcon class="hero-icon-sm" />
                                                        </div>
                                                        <div v-else-if="lesson.vimeo_url" class="icon-circle">
                                                            <PlayIcon class="hero-icon-sm has-text-primary" />
                                                        </div>

                                                    </div>

                                                    <LessonProgressStatus v-if="hasAccess && lesson.vimeo_url" :progress="lesson.progress" />

                                                    <LessonCompletionCheckbox v-if="hasAccess && lesson.vimeo_url" :lesson="lesson" video-type="lesson" @completed="applyLessonProgress(lesson.id, $event)" />

                                                    <LessonCompletionCheckbox v-if="hasAccess && lesson.answer_vimeo_url" :lesson="lesson" video-type="answer" @completed="applyLessonProgress(lesson.id, $event)" />

                                                    <div v-if="hasAccess" class="lesson-card-actions" @click.stop>
                                                        <button v-if="lesson.vimeo_url" type="button" class="lesson-play-action"
                                                            @click="openLesson(lesson)">
                                                            <PlayIcon />
                                                            <span>{{ lessonAction(lesson) }}</span>
                                                        </button>
                                                        <LessonPdfResources :ref="el => setResourceRef(lesson.id, el)"
                                                            :lesson="lesson" compact return-label="lessons"
                                                            @play-answer-video="openLesson(lesson, 'answer')"
                                                            @play-lesson-video="openLesson(lesson)" />
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="columns is-mobile is-multiline px-2 py-3">
                            <div class="column is-12-mobile is-6-tablet is-4-desktop" v-for="lesson in group.lessons"
                                :key="lesson.id">
                                <div v-if="isSelectedLesson(lesson)" class="card glass-card inline-video-card"
                                    :data-lesson-player="lesson.id">
                                    <div class="video-header p-4 is-flex is-align-items-center">
                                        <div class="header-content">
                                            <h3 class="has-text-white is-size-6-mobile is-size-5-tablet line-clamp-1">
                                                {{ lesson.title }}
                                            </h3>
                                            <span v-if="videoMode === 'answer'" class="answer-video-badge">Answer video</span>
                                        </div>
                                        <button class="close-btn ml-auto" @click.stop="closeLesson">
                                            <XMarkIcon class="hero-icon-sm" />
                                        </button>
                                    </div>

                                    <div class="video-container">
                                        <iframe :key="`${lesson.id}-${videoMode}`"
                                            :src="getVideoUrl(lesson)" frameborder="0"
                                            allow="autoplay; fullscreen; picture-in-picture" allowfullscreen
                                            webkitallowfullscreen mozallowfullscreen class="video-frame"
                                            @load="onVideoLoaded" />

                                        <div v-if="isVideoLoading" class="video-loading">
                                            <div class="loader"></div>
                                            <p class="mt-2">Buffering...</p>
                                        </div>
                                    </div>
                                    <LessonCompletionCheckbox v-if="hasAccess && (videoMode === 'answer' ? lesson.answer_vimeo_url : lesson.vimeo_url)" :lesson="lesson" :video-type="videoMode" @completed="applyLessonProgress(lesson.id, $event)" />
                                    <LessonPdfResources :lesson="lesson"
                                        :showing-answer-video="videoMode === 'answer'"
                                        @play-answer-video="playAnswerVideo(lesson)"
                                        @play-lesson-video="playLessonVideo" />
                                </div>

                                <div v-else class="card glass-card clickable-card fixed-card lesson-card"
                                    :class="{ 'pdf-only-card': isPdfOnlyLesson(lesson) }"
                                    @click="hasAccess && openPrimaryLesson(lesson)">

                                    <div v-if="!hasAccess" class="locked-overlay">
                                        <LockClosedIcon class="hero-icon-sm mr-2" />
                                        <span>Locked</span>
                                    </div>

                                    <div class="card-content lesson-card-content">
                                        <div class="lesson-copy">
                                            <div class="lesson-heading">
                                                <p class="lesson-title">{{ lesson.title }}</p>
                                                <span v-if="lesson.part_number" class="part-badge">
                                                    Part {{ lesson.part_number }}
                                                </span>
                                            </div>
                                            <p v-if="lesson.description" class="lesson-description">
                                                {{ lesson.description }}
                                            </p>
                                        </div>

                                        <div class="lesson-meta">
                                            <template v-if="isPdfOnlyLesson(lesson)">
                                                <DocumentTextIcon class="lesson-format-icon" />
                                                <span class="pdf-lesson-format">{{ lesson.has_lesson_pdf ? 'Notes' : 'Questions' }}</span>
                                            </template>
                                            <template v-else>
                                                <span class="duration-label">Duration:</span>
                                                <span :class="{ 'duration-missing': !hasDuration(lesson.duration) }">
                                                    {{ formatDuration(lesson.duration) }}
                                                </span>
                                            </template>
                                        </div>

                                        <div v-if="isPdfOnlyLesson(lesson)"
                                            class="icon-circle pdf-icon-circle">
                                            <DocumentTextIcon class="hero-icon-sm" />
                                        </div>
                                        <div v-else-if="lesson.vimeo_url" class="icon-circle">
                                            <PlayIcon class="hero-icon-sm has-text-primary" />
                                        </div>

                                    </div>

                                    <LessonProgressStatus v-if="hasAccess && lesson.vimeo_url" :progress="lesson.progress" />

                                    <LessonCompletionCheckbox v-if="hasAccess && lesson.vimeo_url" :lesson="lesson" video-type="lesson" @completed="applyLessonProgress(lesson.id, $event)" />

                                    <LessonCompletionCheckbox v-if="hasAccess && lesson.answer_vimeo_url" :lesson="lesson" video-type="answer" @completed="applyLessonProgress(lesson.id, $event)" />

                                    <div v-if="hasAccess" class="lesson-card-actions" @click.stop>
                                        <button v-if="lesson.vimeo_url" type="button" class="lesson-play-action"
                                            @click="openLesson(lesson)">
                                            <PlayIcon />
                                            <span>{{ lessonAction(lesson) }}</span>
                                        </button>
                                        <LessonPdfResources :ref="el => setResourceRef(lesson.id, el)"
                                            :lesson="lesson" compact return-label="lessons"
                                            @play-answer-video="openLesson(lesson, 'answer')"
                                            @play-lesson-video="openLesson(lesson)" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>



            </div>
        </div>
    </Layout>
</template>

<script setup>
import { computed, ref, onMounted, onBeforeUnmount, nextTick, watch } from "vue";
import api from "../api";
import { useRoute } from "vue-router";
import { useAuthStore } from "../stores/auth";
import { PencilSquareIcon, ArrowRightIcon, CheckIcon } from '@heroicons/vue/24/outline';
import Layout from "./common/Layout.vue";
import LessonPdfResources from "./LessonPdfResources.vue";
import LessonProgressStatus from "./Lesson/LessonProgressStatus.vue";
import LessonCompletionCheckbox from "./Lesson/LessonCompletionCheckbox.vue";
import { showAlert } from '../composables/dialog';
import { getVimeoPlayerUrl } from "../utils/vimeo";
import { createPlaybackDiagnostics } from "../utils/playbackDiagnostics";
import { PlayIcon, LockClosedIcon, ChevronRightIcon, XMarkIcon, MagnifyingGlassIcon, DocumentTextIcon } from '@heroicons/vue/24/outline';

const route = useRoute();
const subjectId = route.params.subjectId;
const gradeId = route.params.gradeId;
const auth = useAuthStore();
const canPractise = computed(() => hasAccess.value || ['tutor', 'admin'].includes(auth.user?.role));
const practiceTopics = ref(null);
const practiceFailed = ref(false);
const practiceUnavailable = computed(() => {
    if (!canPractise.value) return 'Locked';
    if (practiceFailed.value) return 'Unavailable';
    return practiceTopics.value ? 'Not enough questions' : 'Practice availability unavailable';
});

async function loadPractice() {
    if (!canPractise.value) return;
    practiceFailed.value = false;
    try {
        const { data } = await api.get('/test-papers/practice/topics', { params: { grade_id: gradeId, subject_id: subjectId }, timeout: 60000 });
        practiceTopics.value = new Map(data.topics
            .filter(item => String(item.grade_id) === gradeId && String(item.subject_id) === subjectId)
            .map(item => [item.topic, item]));
    } catch {
        practiceFailed.value = true;
    }
}

const lessons = ref([]);
const assessmentStatus = ref(null);
let assessmentRequest = 0;
const loading = ref(false);
const isVideoLoading = ref(false);
const requestLoading = ref(false);
const hasAccess = ref(false);
const requestStatus = ref(null);
const selectedLesson = ref(null);
const resourceRefs = new Map();
const videoMode = ref('lesson');
const openTopics = ref({});
const openSubTopics = ref({});
const isPlaying = ref(false);
const videoHistoryEntryOpen = ref(false);
const searchQuery = ref('');
let videoDiagnostics = { record() {}, dispose() {} };
let diagnosticTimer, playerReadySeen = false, playbackSeen = false;
let activeVimeoFrame = null;
let resumeApplied = false;
let progressLoadPromise = Promise.resolve(0);
let latestPlayback = { seconds: 0, duration: 0 };
let lastSavedSecond = -30;
let progressSaveInFlight = false;
let pendingProgressSave = null;
let activitySessionId = null;
let activityHeartbeat = null;
let assessmentHeartbeat = null;

const paginatedTopics = computed(() => {
    const statuses = assessmentStatus.value?.topics ?? {};
    const completedTopics = filteredLessons.value.length === lessons.value.length ? null
        : new Set(groupLessons(lessons.value).filter(group => group.isCompleted).map(group => group.topic));
    return groupLessons(filteredLessons.value).map(group => ({
        ...group,
        isCompleted: completedTopics ? completedTopics.has(group.topic) : group.isCompleted,
        paperStatus: Object.hasOwn(statuses, group.topic) ? statuses[group.topic] : null,
        practice: practiceTopics.value?.get(group.topic),
    }));
});

function paperStatusLabel({ status, sequence }) {
    if (status === 'issued') return `Open Paper ${sequence}`;
    if (status === 'done') return `Review Paper ${sequence}`;
    return status === 'counted' ? 'Counted' : 'Testable';
}

async function refreshAssessmentStatus() {
    if (!hasAccess.value) return;
    const request = ++assessmentRequest;
    try {
        const { data } = await api.get('/test-papers/topic-status', {
            params: { subject_id: subjectId, grade_id: gradeId },
        });
        if (request === assessmentRequest) assessmentStatus.value = data;
    } catch {
        // Lessons remain usable and the status can be refreshed on return.
    }
}

const hasActiveFilters = computed(() => {
    return Boolean(searchQuery.value.trim());
});

const filteredLessons = computed(() => {
    const query = normalizeSearchText(searchQuery.value);

    return lessons.value.filter((lesson) => {
        if (!query) return true;

        return normalizeSearchText([
            lesson.topic,
            getSubTopic(lesson),
        ].filter(Boolean).join(' ')).includes(query);
    });
});

watch(searchQuery, () => {
    if (selectedLesson.value) {
        clearSelectedLesson();
    }

    openTopics.value = {};
    openSubTopics.value = {};
});

onMounted(() => {
    fetchLessons();
    activityHeartbeat = window.setInterval(() => {
        if (isPlaying.value) void saveCurrentProgress(true);
    }, 20000);
    assessmentHeartbeat = window.setInterval(() => {
        if (assessmentStatus.value?.counted === 3 && !document.hidden) void refreshAssessmentStatus();
    }, 60000);
    window.addEventListener('popstate', handleHistoryBack);
    window.addEventListener('message', handleVimeoMessage);
    window.addEventListener('focus', refreshAssessmentStatus);
    document.addEventListener('fullscreenchange', handleVideoFullscreenChange);
    document.addEventListener('webkitfullscreenchange', handleVideoFullscreenChange);
});

onBeforeUnmount(() => {
    isPlaying.value = false;
    void saveCurrentProgress(true);
    window.clearInterval(activityHeartbeat);
    window.clearInterval(assessmentHeartbeat);
    detachVimeoPlayer();
    window.removeEventListener('popstate', handleHistoryBack);
    window.removeEventListener('message', handleVimeoMessage);
    window.removeEventListener('focus', refreshAssessmentStatus);
    assessmentRequest++;
    document.removeEventListener('fullscreenchange', handleVideoFullscreenChange);
    document.removeEventListener('webkitfullscreenchange', handleVideoFullscreenChange);
    releaseVideoOrientation();
    clearTimeout(diagnosticTimer);
    videoDiagnostics.dispose();
});

async function fetchLessons() {
    loading.value = true;
    try {
        const { data } = await api.get("/lessons", {
            params: { subject_id: subjectId, grade_id: gradeId },
        });

        let rawLessons = data.lessons || [];

        // ✅ SORT HERE
        rawLessons.sort((a, b) => {
            const getNum = (topic) => {
                const match = topic?.match(/^(\d+)/);
                return match ? parseInt(match[1]) : null;
            };

            const numA = getNum(a.topic);
            const numB = getNum(b.topic);

            // 1. no-number topics come first
            if (numA === null && numB !== null) return -1;
            if (numA !== null && numB === null) return 1;

            // 2. both no-number → keep original order
            if (numA === null && numB === null) return 0;

            // 3. both numbered → sort ascending
            return numA - numB;
        });

        lessons.value = rawLessons;

        hasAccess.value = data.access?.has_access || false;
        requestStatus.value = data.access?.status || null;
        assessmentRequest++;
        assessmentStatus.value = { topics: data.paper_links ?? {} };
        if (hasAccess.value) void refreshAssessmentStatus();
        practiceFailed.value = false;
        if (canPractise.value) {
            if (Array.isArray(data.practice_links)) {
                practiceTopics.value = new Map(data.practice_links.map(item => [item.topic, item]));
            } else {
                practiceTopics.value = null;
                void loadPractice();
            }
        } else practiceTopics.value = null;

        const resumeLessonId = Number(route.query.resume);
        const resumeLesson = rawLessons.find(lesson => lesson.id === resumeLessonId);

        if (route.query.resume) {
            const pdfFields = { lesson: 'has_lesson_pdf', question: 'has_question_pdf', question2: 'has_question_pdf_2', answer: 'has_answer_pdf' };
            const pdf = route.query.pdf;
            const mode = route.query.video || 'lesson';
            const available = hasAccess.value && resumeLesson && (pdf
                ? pdfFields[pdf] && resumeLesson[pdfFields[pdf]]
                : ['lesson', 'answer'].includes(mode) && resumeLesson[mode === 'answer' ? 'answer_vimeo_url' : 'vimeo_url']);
            if (!available) {
                loading.value = false;
                await showAlert({ title: 'Resource unavailable', message: 'This resource is no longer available. You can choose another lesson from this course.' });
                return;
            }
            openTopics.value[resumeLesson.topic || 'General'] = true;
            openSubTopics.value[getSubTopicKey(
                resumeLesson.topic || 'General',
                getSubTopicLabel(resumeLesson)
            )] = true;
            loading.value = false;
            await nextTick();
            if (pdf) {
                const resource = resourceRefs.get(resumeLesson.id);
                if (resource) await resource.openPdf(pdf);
                else await showAlert({ title: 'Resource unavailable', message: 'This resource could not be opened. Please select it from the lesson materials.' });
            } else {
                await openLesson(resumeLesson, mode);
            }
        }

    } catch (e) {
        console.error(e);
    } finally {
        loading.value = false;
    }
}

function toggleTopic(topic) {
    openTopics.value[topic] = !openTopics.value[topic];
}

function getSubTopicKey(topic, subtopic) {
    return `${topic}::${subtopic}`;
}

function toggleSubTopic(topic, subtopic) {
    const key = getSubTopicKey(topic, subtopic);
    openSubTopics.value[key] = !openSubTopics.value[key];
}

// watch(lessons, () => {
//     currentPage.value = 1;
// });

const isTopicOpen = (topic) => openTopics.value[topic] === true;
const isSubTopicOpen = (topic, subtopic) => openSubTopics.value[getSubTopicKey(topic, subtopic)] === true;

function onVideoLoaded(event) {
    detachVimeoPlayer();
    isVideoLoading.value = false;

    if (!event?.target || !selectedLesson.value) return;

    videoDiagnostics.record('iframe-loaded');
    activeVimeoFrame = event.target;
    subscribeToVimeoEvents();
}

function postToVimeo(message) {
    if (['ping', 'setCurrentTime', 'getCurrentTime', 'getPaused', 'getDuration'].includes(message.method)) videoDiagnostics.record('player-command', { method: message.method, value: message.value });
    activeVimeoFrame?.contentWindow?.postMessage(message, 'https://player.vimeo.com');
}

function subscribeToVimeoEvents() {
    ['play', 'timeupdate', 'pause', 'ended', 'error', 'bufferstart', 'bufferend'].forEach((eventName) => {
        postToVimeo({ method: 'addEventListener', value: eventName });
    });
    postToVimeo({ method: 'ping' });
}

async function handleVimeoMessage(event) {
    if (!activeVimeoFrame || event.source !== activeVimeoFrame.contentWindow) return;
    if (event.origin !== 'https://player.vimeo.com') return;

    let message = event.data;

    if (typeof message === 'string') {
        try {
            message = JSON.parse(message);
        } catch {
            return;
        }
    }

    if (!message || typeof message !== 'object') return;

    if (message.event === 'error') videoDiagnostics.record('player-error', { name: message.data?.name, message: message.data?.message, method: message.data?.method });
    if (['bufferstart', 'bufferend'].includes(message.event)) videoDiagnostics.record(message.event);
    if (['setCurrentTime', 'getCurrentTime', 'getPaused', 'getDuration'].includes(message.method)) videoDiagnostics.record('player-reply', { method: message.method, value: message.value });
    if (message.event === 'ready' || message.method === 'ping') {
        if (!playerReadySeen) { playerReadySeen = true; videoDiagnostics.record('player-ready'); }
        isVideoLoading.value = false;
        ['play', 'timeupdate', 'pause', 'ended', 'error', 'bufferstart', 'bufferend'].forEach((eventName) => {
            postToVimeo({ method: 'addEventListener', value: eventName });
        });

        if (!resumeApplied) {
            resumeApplied = true;
            const frame = activeVimeoFrame;
            const resumeSeconds = await progressLoadPromise;
            if (frame !== activeVimeoFrame) return;

            if (resumeSeconds >= 5) {
                postToVimeo({ method: 'setCurrentTime', value: resumeSeconds });
            }
        }
    }

    if (message.event === 'play') {
        videoDiagnostics.record('player-play', { seconds: message.data?.seconds, duration: message.data?.duration });
        isPlaying.value = true;
        latestPlayback = { seconds: Number(message.data?.seconds) || latestPlayback.seconds, duration: Number(message.data?.duration) || latestPlayback.duration };
        void saveCurrentProgress(true);
    }
    if (message.event === 'timeupdate') {
        if (!playbackSeen) { playbackSeen = true; videoDiagnostics.record('first-playback', { seconds: message.data?.seconds, duration: message.data?.duration }); }
        handlePlaybackUpdate(message.data || {});
    }
    if (['pause', 'ended'].includes(message.event)) videoDiagnostics.record(`player-${message.event}`, { seconds: message.data?.seconds, duration: message.data?.duration });
    if (message.event === 'pause') handlePlaybackPause(message.data || latestPlayback);
    if (message.event === 'ended') handlePlaybackEnded(message.data || latestPlayback);
}

function getFullscreenElement() {
    return document.fullscreenElement || document.webkitFullscreenElement || null;
}

function isLessonVideoFullscreen(element) {
    if (!element) return false;

    return element.classList?.contains('video-frame')
        || Boolean(element.closest?.('[data-lesson-player]'))
        || Boolean(element.querySelector?.('.video-frame'));
}

async function requestVideoOrientation(orientation) {
    if (typeof window.screen?.orientation?.lock !== 'function') return;

    try {
        await window.screen.orientation.lock(orientation);
    } catch {
        // Some browsers only allow orientation locking while fullscreen.
    }
}

function releaseVideoOrientation() {
    if (typeof window.screen?.orientation?.unlock !== 'function') return;

    try {
        window.screen.orientation.unlock();
    } catch {
        // Ignore browsers that expose the API but do not permit it here.
    }
}

function handleVideoFullscreenChange() {
    const fullscreenElement = getFullscreenElement();

    if (isLessonVideoFullscreen(fullscreenElement)) {
        void requestVideoOrientation('landscape');
        return;
    }

    if (selectedLesson.value) {
        void requestVideoOrientation('any');
        return;
    }

    releaseVideoOrientation();
}

function setResourceRef(lessonId, component) {
    if (component) resourceRefs.set(lessonId, component);
    else resourceRefs.delete(lessonId);
}

function isPdfOnlyLesson(lesson) {
    return Boolean(!lesson?.vimeo_url && (lesson?.has_lesson_pdf || lesson?.has_question_pdf || lesson?.has_question_pdf_2));
}

function openPrimaryLesson(lesson) {
    if (lesson?.vimeo_url) {
        openLesson(lesson);
        return;
    }

    if (lesson?.has_lesson_pdf) resourceRefs.get(lesson.id)?.openPdf('lesson');
    else if (lesson?.has_question_pdf) resourceRefs.get(lesson.id)?.openPdf('question');
    else if (lesson?.has_question_pdf_2) resourceRefs.get(lesson.id)?.openPdf('question2');
}

async function openLesson(lesson, mode = 'lesson') {
    if (selectedLesson.value) {
        isPlaying.value = false;
        void saveCurrentProgress(true);
        detachVimeoPlayer();
    }

    isVideoLoading.value = true;
    videoMode.value = mode;
    selectedLesson.value = lesson;
    isPlaying.value = false;
    activitySessionId = crypto.randomUUID();
    latestPlayback = { seconds: 0, duration: 0 };
    lastSavedSecond = -30;
    progressLoadPromise = loadSavedProgress(lesson.id, mode);
    void markVideoViewed(lesson.id, mode);
    void requestVideoOrientation('any');

    if (!videoHistoryEntryOpen.value) {
        window.history.pushState(
            { ...(window.history.state || {}), lessonVideoOpen: true },
            '',
            window.location.href
        );
        videoHistoryEntryOpen.value = true;
    }

    const img = new Image();
    img.src = lesson.thumbnail || '';

    await nextTick();
    document.querySelector(`[data-lesson-player="${lesson.id}"]`)?.scrollIntoView({
        behavior: 'smooth',
        block: 'center',
    });
}

function isSelectedLesson(lesson) {
    return selectedLesson.value?.id === lesson.id;
}

function handleHistoryBack() {
    if (!selectedLesson.value) return;

    videoHistoryEntryOpen.value = false;
    clearSelectedLesson();
}

function getVideoUrl(lesson) {
    const value = videoMode.value === 'answer' ? lesson?.answer_vimeo_url : lesson?.vimeo_url;
    return getVimeoPlayerUrl(value);
}

function playAnswerVideo(lesson) {
    if (!lesson?.answer_vimeo_url) return;
    isPlaying.value = false;
    void saveCurrentProgress(true);
    activitySessionId = crypto.randomUUID();
    detachVimeoPlayer();
    isVideoLoading.value = true;
    videoMode.value = 'answer';
    latestPlayback = { seconds: 0, duration: 0 };
    lastSavedSecond = -30;
    progressLoadPromise = loadSavedProgress(lesson.id, 'answer');
    void markVideoViewed(lesson.id, 'answer');
}

function playLessonVideo() {
    isPlaying.value = false;
    void saveCurrentProgress(true);
    activitySessionId = crypto.randomUUID();
    detachVimeoPlayer();
    isVideoLoading.value = true;
    videoMode.value = 'lesson';
    latestPlayback = { seconds: 0, duration: 0 };
    lastSavedSecond = -30;
    progressLoadPromise = loadSavedProgress(selectedLesson.value?.id, 'lesson');
    void markVideoViewed(selectedLesson.value?.id, 'lesson');
}

async function markVideoViewed(lessonId, mode) {
    if (!lessonId) return;

    try {
        const { data } = await api.put(`/lesson-progress/${lessonId}`, {
            video_type: mode,
            viewed_only: true,
        });
        applyLessonProgress(lessonId, data.progress);
    } catch (error) {
        if (![403, 503].includes(error.response?.status)) {
            console.warn('Could not mark video as viewed', error);
        }
    }
}

async function loadSavedProgress(lessonId, mode) {
    if (!lessonId) return 0;
    videoDiagnostics.dispose();
    clearTimeout(diagnosticTimer);
    videoDiagnostics = createPlaybackDiagnostics({ lessonId, videoType: mode });
    const debug = videoDiagnostics;
    playerReadySeen = false; playbackSeen = false;
    debug.record('resume-start', { navigationType: performance.getEntriesByType('navigation')[0]?.type, online: navigator.onLine, controlled: Boolean(navigator.serviceWorker?.controller), visibility: document.visibilityState });
    if (debug.enabled) diagnosticTimer = setTimeout(() => {
        debug.record('checkpoint', { playbackSeen, readySeen: playerReadySeen, online: navigator.onLine, visibility: document.visibilityState });
        if (activeVimeoFrame) ['getCurrentTime', 'getPaused', 'getDuration'].forEach(method => postToVimeo({ method }));
    }, 15000);
    debug.record('progress-load-start');

    try {
        const { data } = await api.get(`/lesson-progress/${lessonId}`, {
            params: { video_type: mode },
        });
        applyLessonProgress(lessonId, data.progress);
        debug.record('progress-loaded', { httpStatus: 200, seconds: Number(data.position_seconds) || 0, duration: data.duration_seconds, completed: Boolean(data.completed) });
        return data.completed ? 0 : Number(data.position_seconds) || 0;
    } catch (error) {
        debug.record('progress-load-failed', { httpStatus: error.response?.status || 0, name: error.code, message: error.response?.data?.message || error.message });
        if (![403, 503].includes(error.response?.status)) {
            console.warn('Could not load video progress', error);
        }
        return 0;
    }
}

function handlePlaybackUpdate(data) {
    latestPlayback = {
        seconds: Number(data.seconds) || 0,
        duration: Number(data.duration) || 0,
    };

    const progress = selectedLesson.value?.progress?.[`${videoMode.value}_video`];
    const reachedCompletion = latestPlayback.duration > 0
        && latestPlayback.seconds / latestPlayback.duration >= 0.95
        && progress?.status !== 'completed';
    if (reachedCompletion || Math.abs(latestPlayback.seconds - lastSavedSecond) >= 30) {
        void saveCurrentProgress(reachedCompletion);
    }
}

function handlePlaybackPause(data) {
    isPlaying.value = false;
    handlePlaybackUpdate(data);
    void saveCurrentProgress(true);
}

function handlePlaybackEnded(data) {
    isPlaying.value = false;
    latestPlayback = {
        seconds: Number(data.seconds || data.duration) || 0,
        duration: Number(data.duration) || 0,
    };
    void saveCurrentProgress(true);
}

async function saveCurrentProgress(force = false) {
    const lessonId = selectedLesson.value?.id;
    const { seconds, duration } = latestPlayback;

    if (!lessonId || (!force && seconds < 1)) return;
    if (!force && Math.abs(seconds - lastSavedSecond) < 30) return;

    const snapshot = { lessonId, mode: videoMode.value, seconds, duration, session: activitySessionId, active: isPlaying.value };
    if (progressSaveInFlight) {
        if (force) pendingProgressSave = snapshot;
        return;
    }
    return persistProgress(snapshot);
}

async function persistProgress({ lessonId, mode, seconds, duration, session, active }) {

    const debug = videoDiagnostics;
    progressSaveInFlight = true;
    lastSavedSecond = seconds;

    try {
        const { data } = await api.put(`/lesson-progress/${lessonId}`, {
            video_type: mode,
            position_seconds: seconds,
            duration_seconds: duration || null,
            activity_session_id: session,
            activity_active: active,
        });
        debug.record('progress-saved', { seconds, duration, completed: Boolean(data.completed), method: `${mode}:${lessonId}` });
        applyLessonProgress(lessonId, data.progress);
    } catch (error) {
        debug.record('progress-save-failed', { httpStatus: error.response?.status || 0, seconds, duration, name: error.code, message: error.response?.data?.message || error.message, method: `${mode}:${lessonId}` });
        if (![403, 503].includes(error.response?.status)) {
            console.warn('Could not save video progress', error);
        }
    } finally {
        progressSaveInFlight = false;
        if (pendingProgressSave) {
            const next = pendingProgressSave;
            pendingProgressSave = null;
            void persistProgress(next);
        }
    }
}

function applyLessonProgress(lessonId, progress) {
    const lesson = lessons.value.find(item => item.id === lessonId);
    if (!lesson || !progress) return;
    const newlyCompleted = lesson.progress?.lesson_video?.status !== 'completed'
        && progress.lesson_video?.status === 'completed';
    // Ignore older responses that arrive after a completion response.
    for (const key of ['lesson_video', 'answer_video']) {
        if (lesson.progress?.[key]?.status === 'completed') progress[key] = lesson.progress[key];
    }
    progress.pdfs = { ...progress.pdfs };
    for (const [type, status] of Object.entries(lesson.progress?.pdfs || {})) {
        if (status === 'viewed') progress.pdfs[type] = status;
    }
    progress.status = lesson.vimeo_url ? progress.lesson_video.status : progress.pdfs.lesson;
    progress.percent = lesson.vimeo_url ? progress.lesson_video.percent : null;
    lesson.progress = progress;
    if (newlyCompleted) void refreshAssessmentStatus();
}

function lessonAction(lesson) {
    if (lesson.progress?.status === 'completed') return 'Watch again';
    if (lesson.progress?.status === 'in_progress') return 'Resume';
    return 'Watch lesson';
}

function detachVimeoPlayer() {
    activeVimeoFrame = null;
    resumeApplied = false;
}

function getSubTopic(lesson) {
    return lesson?.sub_topic || lesson?.subTopic || '';
}

function getSubTopicLabel(lesson) {
    return getSubTopic(lesson)?.trim() || 'General';
}

function groupLessons(list) {
    const map = {};

    list.forEach((lesson) => {
        const topic = lesson.topic || 'General';
        const subtopic = getSubTopicLabel(lesson);

        if (!map[topic]) {
            map[topic] = {
                lessons: [],
                subtopics: {},
            };
        }

        if (!map[topic].subtopics[subtopic]) {
            map[topic].subtopics[subtopic] = [];
        }

        map[topic].lessons.push(lesson);
        map[topic].subtopics[subtopic].push(lesson);
    });

    return Object.keys(map).map(topic => {
        const sortedLessons = sortLessonsByPart(map[topic].lessons);

        return {
            topic,
            lessons: sortedLessons,
            isCompleted: sortedLessons.some(lesson => Boolean(lesson.vimeo_url))
                && sortedLessons.filter(lesson => lesson.vimeo_url)
                    .every(lesson => lesson.progress?.status === 'completed'),
            hasSubTopics: sortedLessons.some(lesson => Boolean(getSubTopic(lesson)?.trim())),
            subtopics: Object.keys(map[topic].subtopics).map(subtopic => ({
                key: getSubTopicKey(topic, subtopic),
                name: subtopic,
                lessons: sortLessonsByPart(map[topic].subtopics[subtopic]),
            })),
        };
    });
}

function sortLessonsByPart(list) {
    return [...list].sort((a, b) => {
        const partA = getLessonOrderNumber(a);
        const partB = getLessonOrderNumber(b);

        if (partA !== partB) return partA - partB;

        return (a.id || 0) - (b.id || 0);
    });
}

function getLessonOrderNumber(lesson) {
    const partNumber = Number(lesson.part_number);

    if (Number.isFinite(partNumber) && partNumber > 0) {
        return partNumber;
    }

    const titleNumber = String(lesson.title || '').trim().match(/^(\d+)/);

    if (titleNumber) {
        return Number(titleNumber[1]);
    }

    return Number.MAX_SAFE_INTEGER;
}

function normalizeSearchText(value) {
    return String(value || '').toLowerCase().trim();
}

function clearFilters() {
    searchQuery.value = '';
}

function closeLesson() {
    if (videoHistoryEntryOpen.value) {
        window.history.back();
        return;
    }

    clearSelectedLesson();
}

function clearSelectedLesson() {
    isPlaying.value = false;
    void saveCurrentProgress(true);
    detachVimeoPlayer();
    videoDiagnostics.record('player-closed');
    clearTimeout(diagnosticTimer);
    videoDiagnostics.dispose();
    selectedLesson.value = null;
    videoMode.value = 'lesson';
    isVideoLoading.value = false;
    isPlaying.value = false;
    releaseVideoOrientation();
}

function formatDuration(value) {
    if (!value) return 'Not available';

    const text = String(value).trim();
    let hours = 0;
    let minutes = 0;
    let seconds = 0;

    if (text.includes(':')) {
        const parts = text.split(':').map(part => Number(part) || 0);

        if (parts.length === 3) {
            [hours, minutes, seconds] = parts;
        } else if (parts.length === 2) {
            [minutes, seconds] = parts;
        }
    } else {
        hours = Number(text.match(/(\d+)\s*h/i)?.[1] || 0);
        minutes = Number(text.match(/(\d+)\s*m/i)?.[1] || 0);
        seconds = Number(text.match(/(\d+)\s*s/i)?.[1] || 0);

        if (!hours && !minutes && !seconds) {
            minutes = Number(text) || 0;
        }
    }

    const totalSeconds = Math.max(hours, 0) * 3600 + Math.max(minutes, 0) * 60 + Math.max(seconds, 0);

    if (!totalSeconds) return 'Not available';

    hours = Math.floor(totalSeconds / 3600);
    minutes = Math.floor((totalSeconds % 3600) / 60);
    seconds = totalSeconds % 60;

    return [
        hours ? `${hours} hr${hours > 1 ? 's' : ''}` : '',
        minutes ? `${minutes} min` : '',
        seconds ? `${seconds} sec` : '',
    ].filter(Boolean).join(' ');
}

function hasDuration(value) {
    return formatDuration(value) !== 'Not available';
}

async function requestAccess() {
    requestLoading.value = true;
    try {
        await api.post("/lesson-access/request", { subject_id: subjectId, grade_id: gradeId });
        requestStatus.value = "pending";
        await fetchLessons();
    } catch (e) { console.error(e); }
    finally { requestLoading.value = false; }
}

function getVimeoThumbnail(url) {
    if (!url) return "https://via.placeholder.com/800x450?text=Video";

    const match = url.match(/video\/(\d+)|vimeo\.com\/(\d+)/);
    const id = match ? (match[1] || match[2]) : null;

    if (!id) return "https://via.placeholder.com/800x450?text=Video";

    return `https://vumbnail.com/${id}.jpg`;
}

</script>

<style scoped>
/* ── MOBILE OPTIMIZED MODAL ── */
.inline-video-card {
    background: var(--app-panel) !important;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 18px 38px rgba(0, 0, 0, 0.35);
    min-height: 184px;
}

.video-container {
    position: relative;
    width: 100%;
    /* This maintains the 16:9 shape strictly */
    aspect-ratio: 16 / 9;
    background: var(--app-panel);
}

.video-frame {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
}

.header-content {
    min-width: 0;
}

.modal-sub-topic {
    color: #99f6e4;
    font-size: 0.78rem;
    font-weight: 700;
    margin-top: 0.2rem;
}

.answer-video-badge {
    background: rgba(20, 184, 166, 0.16);
    border: 1px solid rgba(45, 212, 191, 0.32);
    border-radius: 999px;
    color: #99f6e4;
    display: inline-block;
    font-size: 0.68rem;
    font-weight: 800;
    margin-top: 0.3rem;
    padding: 0.2rem 0.5rem;
}

.close-btn {
    background: var(--app-border);
    border: none;
    color: #fff;
    padding: 8px;
    border-radius: 50%;
    display: flex;
    cursor: pointer;
}

.line-clamp-1 {
    display: -webkit-box;
    -webkit-line-clamp: 1;

    line-clamp: 1;
    /* ✅ ADD THIS */

    -webkit-box-orient: vertical;
    overflow: hidden;
}

/* ── MOBILE BREAKPOINTS ── */
@media (max-width: 768px) {
    .video-container {
        width: 100%;
        aspect-ratio: 16 / 9;
        flex-shrink: 0;
    }
}

@media (max-width: 920px) and (orientation: landscape) {
    .inline-video-card {
        position: fixed;
        inset: env(safe-area-inset-top) env(safe-area-inset-right) env(safe-area-inset-bottom) env(safe-area-inset-left);
        z-index: 500;
        border-radius: 0;
        display: flex;
        flex-direction: column;
        min-height: 100vh;
        min-height: 100dvh;
    }

    .inline-video-card .video-header {
        flex: 0 0 auto;
        padding: 0.55rem 0.75rem !important;
    }

    .inline-video-card .video-container {
        aspect-ratio: auto;
        flex: 1 1 auto;
        min-height: 0;
    }
}

/* ── ANIMATIONS ── */
/* ── ACCORDION ── */
.lesson-finder {
    background: var(--app-glass) !important;
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 12px;
    padding: .6rem .75rem;
}

.finder-main {
    display: flex;
    gap: .5rem;
    align-items: center;
}

.search-control {
    position: relative;
    flex: 1;
    min-width: 0;
}

.search-icon {
    position: absolute;
    left: 0.8rem;
    top: 50%;
    width: 18px;
    height: 18px;
    color: var(--app-muted);
    transform: translateY(-50%);
    pointer-events: none;
}

.finder-input {
    padding-left: 2.25rem;
}

.finder-input {
    background: rgba(15, 23, 42, 0.72);
    border-color: rgba(148, 163, 184, 0.25);
    color: #fff;
}

.finder-input::placeholder {
    color: rgba(203, 213, 225, 0.62);
}

.empty-results {
    background: rgba(255, 255, 255, 0.035) !important;
    border-radius: 12px;
}

.accordion-wrapper {
    max-height: 0;
    overflow: hidden;
    opacity: 0;
    transition: max-height 0.4s ease, opacity 0.3s ease;
}

.accordion-wrapper.open {
    max-height: 3000px;
    opacity: 1;
}

.topic-header {
    --topic-height: 56px;
    --diagonal: var(--topic-height);
    --topic-outline: #6b819f;
    --practice-outline: #64748b;
    --topic-surface: linear-gradient(115deg, #8297b82b, #5874a00a 85%);
    --practice-surface: linear-gradient(135deg, #64748b24, #64748b0a);
    --topic-ink: #e4edf8;
    --practice-ink: #a2acc1;
}

.topic-header-row,
.subtopic-header-row {
    align-items: center;
    column-gap: 0.75rem;
    display: grid;
}

.topic-header-row {
    position: relative;
    grid-template-columns: minmax(0, 1fr) minmax(8.5rem, 19%);
    grid-template-rows: minmax(0, 1fr);
    column-gap: 7px;
    height: var(--topic-height);
    align-items: stretch;
}
.topic-main { position: relative; display: flex; align-items: center; min-width: 0; min-height: 0; padding: 4px calc(var(--diagonal) + 3px) 4px 23px; clip-path: polygon(0 0, 100% 0, calc(100% - var(--diagonal)) 100%, 0 100%); border-radius: 10px 0 0 10px; overflow: hidden; background: var(--topic-surface); box-shadow: inset 0 1px 0 #ffffff08; }
.topic-main::before { content: ''; position: absolute; pointer-events: none; inset: 0; border: 1.5px solid var(--topic-outline); border-right: 0; border-radius: 10px 0 0 10px; }
.topic-main::after { content: ''; position: absolute; pointer-events: none; right: 0; top: 0; bottom: 0; width: 1.5px; background: var(--topic-outline); transform: skewX(-45deg); transform-origin: top right; }
.topic-main:hover, .topic-main:focus-visible { filter: brightness(1.12); }
.topic-main:focus-visible { --topic-outline: #b9c9f7; }
.topic-name { color: var(--topic-ink); font-size: .95rem; font-weight: 700; line-height: 1.3; margin: 0; min-width: 0; max-height: 100%; overflow-wrap: anywhere; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow: hidden; text-overflow: ellipsis; }
.topic-completed-tick { position: absolute; z-index: 3; top: 0; left: 0; transform: translate(-50%, -50%); width: 20px; height: 20px; display: grid; place-items: center; border-radius: 50%; border: 2px solid #142031; background: linear-gradient(145deg, #6cddb0, #36ac82); color: #08382c; box-shadow: 0 1px 5px #02061788; pointer-events: none; }
.topic-completed-tick svg { width: 13px; height: 13px; stroke-width: 3; }
.expanded-topic-heading { display: flex; gap: 6px 12px; align-items: center; flex-wrap: wrap; padding: 5px 8px; }
.expanded-topic-name { min-width: 0; flex: 1 1 16rem; font-size: .875rem; color: var(--app-text); font-weight: 600; overflow-wrap: anywhere; }

.topic-paper-chip {
    align-items: center;
    background: #312e81;
    border-radius: 999px;
    color: #eef2ff;
    display: inline-flex;
    font-size: 0.7rem;
    font-weight: 700;
    gap: 0.25rem;
    padding: 0.15rem 0.5rem;
}

.topic-paper-chip[data-status="counted"] { background: #1e3a5f; }
a.topic-paper-chip {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: .4rem;
    min-height: 26px;
    padding: .2rem .5rem;
    border: 1px solid #a5b4fc66;
    border-radius: .75rem;
    background: #373578;
    color: #f5f3ff;
    text-decoration: none;
    font-size: .78rem;
    font-weight: 700;
}
.topic-practice-zone { position: relative; display: flex; min-width: 0; min-height: 0; margin-left: calc(-1 * var(--diagonal)); clip-path: polygon(var(--diagonal) 0, 100% 0, 100% 100%, 0 100%); border-radius: 0 10px 10px 0; overflow: hidden; background: var(--practice-surface); box-shadow: inset 0 1px 0 #ffffff08; }
.topic-practice-zone::before { content: ''; pointer-events: none; position: absolute; inset: 0; z-index: 1; border: 1.5px solid var(--practice-outline); border-left: 0; border-radius: 0 10px 10px 0; }
.topic-practice-zone::after { content: ''; pointer-events: none; position: absolute; z-index: 1; top: 0; bottom: 0; left: var(--diagonal); width: 1.5px; background: var(--practice-outline); transform: skewX(-45deg); transform-origin: top left; }
.topic-practice { display: flex; flex: 1; align-items: center; justify-content: center; gap: 6px; min-width: 0; padding: 5px 7px 5px calc(var(--diagonal) / 2 + 7px); background: transparent; color: var(--practice-ink); border: 0; font-family: inherit; font-size: .85rem; font-weight: 700; line-height: 1.25; text-align: center; text-decoration: none; transition: background .2s, color .2s; }
.topic-practice span { min-width: 0; overflow-wrap: normal; }
.topic-practice svg { width: 1.15rem; height: 1.15rem; flex: none; }
.topic-practice:disabled { background: transparent; color: #a2acc1; cursor: default; opacity: 1; }
a.topic-practice:hover, a.topic-practice:focus-visible { background: rgba(129, 153, 214, .08); color: white; }
.topic-practice-zone:has(a:focus-visible) { --practice-outline: #b9c9f7; }
@media (max-width: 600px) {
    .topic-name { font-size: .8rem; line-height: 1.2; -webkit-line-clamp: 3; }
    .topic-main { padding: 4px calc(var(--diagonal) - 2px) 4px 21px; }
    .topic-practice { font-size: .75rem; padding-right: 6px; gap: 4px; }
    .topic-practice svg { width: 1rem; height: 1rem; }
    .expanded-topic-name { flex-basis: 100%; }
}
a.topic-paper-chip:hover, a.topic-paper-chip:focus-visible { color: white; background: #4338ca; }
.topic-paper-chip svg { width: 0.85rem; height: 0.85rem; }

.subtopic-header-row {
    grid-template-columns: 3px minmax(0, 18rem) auto minmax(0, 1fr) auto;
}

.header-list-title {
    min-width: 0;
    overflow-wrap: anywhere;
}

.lesson-count-tag {
    justify-self: start;
    margin: 0;
    white-space: nowrap;
}

.header-arrow {
    display: flex;
    justify-self: end;
}

.subtopic-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.subtopic-block {
    margin-left: 1.5rem;
}

.subtopic-header {
    background: rgba(255, 255, 255, 0.032) !important;
    border: 1px solid rgba(148, 163, 184, 0.18);
    border-radius: 10px;
    padding: 0.85rem 1rem;
}

.subtopic-title {
    color: #e2e8f0;
    font-size: 0.95rem;
    font-weight: 700;
    line-height: 1.25;
    overflow-wrap: anywhere;
}

.subtopic-marker {
    width: 3px;
    height: 26px;
    margin-right: 0.75rem;
    border-radius: 999px;
    background: var(--primary, #4f46e5);
    box-shadow: 0 0 16px rgba(79, 70, 229, 0.38);
}

.arrow-icon {
    transition: transform 0.3s ease;
}

.arrow-icon.is-open {
    transform: rotate(90deg);
}

.fixed-card {
    min-height: 220px;
    height: 100%;
}

.lesson-card {
    position: relative;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border-radius: 16px;
    background:
        linear-gradient(145deg, rgba(255, 255, 255, 0.07), rgba(255, 255, 255, 0.025)),
        rgba(15, 23, 42, 0.28) !important;
    border-color: rgba(255, 255, 255, 0.12);
    transition: transform 0.24s ease, border-color 0.24s ease, box-shadow 0.24s ease, background 0.24s ease;
}

.lesson-card:hover {
    transform: translateY(-5px);
    border-color: rgba(129, 140, 248, 0.46);
    box-shadow: 0 16px 34px rgba(0, 0, 0, 0.32);
}

.lesson-card.pdf-only-card {
    background:
        linear-gradient(145deg, rgba(59, 130, 246, 0.12), rgba(14, 116, 144, 0.055)),
        rgba(15, 23, 42, 0.34) !important;
    border-color: rgba(96, 165, 250, 0.28);
}

.lesson-card.pdf-only-card:hover {
    border-color: rgba(125, 211, 252, 0.5);
    box-shadow: 0 16px 34px rgba(2, 132, 199, 0.12), 0 16px 34px rgba(0, 0, 0, 0.28);
}

.lesson-card .card-content {
    flex: 1 1 auto;
    width: 100%;
}

.lesson-card-content {
    display: grid;
    grid-template-columns: 1fr;
    align-items: start;
    position: relative;
    row-gap: 10px;
    padding: 1.15rem;
    text-align: left;
    min-height: 150px;
}

.lesson-sub-topic {
    min-width: 0;
    max-width: 100%;
    color: #ccfbf1;
    background: rgba(20, 184, 166, 0.13);
    border: 1px solid rgba(45, 212, 191, 0.28);
    border-radius: 999px;
    padding: 0.28rem 0.65rem;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.2;
    overflow-wrap: anywhere;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.lesson-copy {
    min-width: 0;
}

.lesson-heading {
    display: flex;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 8px;
    min-width: 0;
}

.part-badge {
    color: #c7d2fe;
    background: rgba(79, 70, 229, 0.18);
    border: 1px solid rgba(129, 140, 248, 0.28);
    border-radius: 999px;
    flex: 0 0 auto;
    font-size: 0.68rem;
    font-weight: 800;
    line-height: 1.1;
    padding: 0.28rem 0.5rem;
    transform: translateY(-3px);
    white-space: nowrap;
}

.lesson-title {
    color: #fff;
    display: -webkit-box;
    font-size: 0.98rem;
    font-weight: 700;
    line-height: 1.3;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    overflow-wrap: anywhere;
}

.lesson-description {
    color: rgba(226, 232, 240, 0.72);
    display: -webkit-box;
    font-size: 0.8rem;
    line-height: 1.35;
    margin-top: 0.5rem;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
    overflow-wrap: anywhere;
}

.lesson-meta {
    grid-column: 1;
    align-self: end;
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 5px;
    color: rgba(203, 213, 225, 0.78);
    font-size: 0.78rem;
    font-weight: 600;
    margin-top: auto;
}

.duration-label {
    color: rgba(226, 232, 240, 0.92);
    font-weight: 800;
}

.duration-missing {
    color: rgba(248, 250, 252, 0.52);
    font-style: italic;
}

.lesson-format-icon {
    color: #7dd3fc;
    height: 18px;
    width: 18px;
}

.pdf-lesson-format {
    color: #bae6fd;
    font-size: 0.72rem;
    font-weight: 800;
    letter-spacing: 0.035em;
    text-transform: uppercase;
}

.meta-dot {
    width: 4px;
    height: 4px;
    border-radius: 50%;
    background: rgba(148, 163, 184, 0.72);
}

.icon-circle {
    position: absolute;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    width: 44px;
    height: 44px;
    min-width: 44px;
    background: rgba(79, 70, 229, 0.14);
    border: 1px solid rgba(129, 140, 248, 0.25);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
    transition: transform 0.22s ease, background 0.22s ease, border-color 0.22s ease, box-shadow 0.22s ease;
    z-index: 2;
}

.icon-circle:hover {
    background: rgba(79, 70, 229, 0.28);
    border-color: rgba(129, 140, 248, 0.58);
    box-shadow:
        0 0 0 8px rgba(79, 70, 229, 0.1),
        0 14px 28px rgba(79, 70, 229, 0.24),
        inset 0 1px 0 rgba(255, 255, 255, 0.12);
    transform: translate(-50%, -50%) scale(1.08);
}

.pdf-icon-circle {
    color: #bae6fd;
    background: rgba(14, 165, 233, 0.14);
    border-color: rgba(125, 211, 252, 0.3);
}

.pdf-icon-circle:hover {
    background: rgba(14, 165, 233, 0.26);
    border-color: rgba(125, 211, 252, 0.58);
    box-shadow:
        0 0 0 8px rgba(14, 165, 233, 0.09),
        0 14px 28px rgba(14, 165, 233, 0.2),
        inset 0 1px 0 rgba(255, 255, 255, 0.12);
}

.lesson-card-actions {
    align-items: stretch;
    background: rgba(2, 6, 23, 0.28);
    border-top: 1px solid rgba(148, 163, 184, 0.14);
    display: flex;
    flex-wrap: wrap;
    gap: 0.45rem;
    padding: 0.65rem 0.75rem;
}

.lesson-play-action {
    align-items: center;
    background: rgba(79, 70, 229, 0.2);
    border: 1px solid rgba(129, 140, 248, 0.42);
    border-radius: 9px;
    color: #e0e7ff;
    cursor: pointer;
    display: inline-flex;
    flex: 1 1 112px;
    font-size: 0.7rem;
    font-weight: 800;
    gap: 0.4rem;
    justify-content: center;
    min-height: 38px;
    padding: 0.45rem 0.65rem;
    transition: 0.2s ease;
}

.lesson-play-action:hover {
    background: rgba(79, 70, 229, 0.34);
    border-color: rgba(165, 180, 252, 0.62);
    transform: translateY(-1px);
}

.lesson-play-action:focus-visible {
    box-shadow: 0 0 0 3px rgba(165, 180, 252, 0.42);
    outline: none;
}

.lesson-play-action svg {
    height: 17px;
    width: 17px;
}

.locked-overlay {
    position: absolute;
    inset: 0;
    background: var(--app-overlay);
    backdrop-filter: blur(2px);
    z-index: 10;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    border-radius: inherit;
}

@media (max-width: 768px) {
    .lesson-finder {
        padding: .5rem;
        position: sticky;
        top: 0.5rem;
        z-index: 15;
        backdrop-filter: blur(14px);
    }

    .subtopic-block {
        margin-left: 0;
    }

    .subtopic-header {
        padding: 0.8rem 0.9rem;
    }

    .subtopic-title {
        font-size: 0.88rem;
    }

    .topic-header-row,
    .subtopic-header-row {
        column-gap: 0.5rem;
    }

    .topic-header-row {
        grid-template-columns: minmax(0, 1fr) minmax(6.3rem, 30%);
        column-gap: 6px;
    }

    .subtopic-header-row {
        grid-template-columns: 3px minmax(0, 1fr) auto auto;
    }

    .subtopic-header-row .header-arrow {
        grid-column: -2;
    }

    .fixed-card {
        min-height: 210px;
    }

    .lesson-card-content {
        grid-template-columns: 1fr;
        padding: 1rem;
    }

    .lesson-card-actions {
        padding: 0.6rem;
    }

    .icon-circle {
        width: 40px;
        height: 40px;
        min-width: 40px;
    }

    .lesson-play-action {
        flex-basis: 100%;
    }

    .lesson-heading {
        align-items: flex-start;
        flex-direction: row;
        gap: 7px;
    }

    .part-badge {
        font-size: 0.64rem;
        padding: 0.24rem 0.45rem;
    }

    .lesson-title {
        font-size: 0.92rem;
    }
}

.video-loading {
    /* 1. Take up the full space of the container */
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;

    /* 2. Create the dark background */
    background: var(--app-panel);
    z-index: 10;
    /* Stay above the iframe while loading */

    /* 3. Center the content (The Magic) */
    display: flex;
    flex-direction: column;
    /* Stack loader and text vertically */
    align-items: center;
    /* Center horizontally */
    justify-content: center;
    /* Center vertically */

    color: #fff;
}

/* Optional: Make the Bulma loader look better */
.video-loading .loader {
    width: 40px;
    height: 40px;
    border: 3px solid var(--app-border);
    border-top-color: #4f46e5;
    /* Use your primary purple/blue */
    border-radius: 50%;
    margin-bottom: 1rem;
    /* Space between loader and text */
}

.video-thumbnail {
    position: absolute;
    /* 🔥 important */
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    cursor: pointer;
    transition: opacity 0.3s ease;

}

.video-thumbnail img {

    width: 100%;
    height: 100%;
    object-fit: cover;
    /* 🔥 prevents 3/4 weird sizing */
}

/* Center the play button */
.play-overlay {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);

    font-size: 50px;
    color: white;

    background: var(--app-overlay);
    border-radius: 50%;
    padding: 10px 20px;

    display: flex;
    align-items: center;
    justify-content: center;
}

.video-frame {
    transition: opacity 0.3s ease;
}
</style>
flex: 1 1 auto;
min-width: 0;
