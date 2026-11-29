<template>
    <!-- HEADER WITH FILTERS -->
    <div class="admin-header">
        <div>
            <p class="has-text-grey">Create, edit, and delete lessons</p>
        </div>
        <div class="subject-actions mb-4">
            <button class="button" @click="openSubjectManager">Manage Subjects</button>
            <button class="button is-primary has-text-white" @click="showCreateSubject = true">
                <span class="icon">
                    <PlusIcon />
                </span>
                <span>New Subject</span>
            </button>
        </div>
    </div>

    <!-- FILTER SECTION -->
    <div class="filter-section mb-5">
        <div class="columns is-mobile is-multiline is-variable is-3">
            <div class="column is-6-mobile is-3-tablet">
                <label class="label has-text-grey-light is-size-7">Select Grade</label>
                <div class="select is-fullwidth">
                    <select v-model="selectedGradeId" @change="onGradeChange">
                        <option :value="null">All Grades</option>
                        <option v-for="grade in cacheStore.grades" :key="grade.id" :value="grade.id">
                            {{ grade.name }}
                        </option>
                    </select>
                </div>
            </div>

            <div class="column is-6-mobile is-3-tablet">
                <label class="label has-text-grey-light is-size-7">Select Subject</label>
                <div class="select is-fullwidth">
                    <select v-model="selectedSubjectId" @change="onSubjectChange"
                        :disabled="!selectedGradeId && availableSubjects.length === 0">
                        <option :value="null">All Subjects</option>
                        <option v-for="subject in availableSubjects" :key="subject.id" :value="subject.id">
                            {{ subject.name }}
                        </option>
                    </select>
                </div>
            </div>

            <div class="column is-12-mobile is-3-tablet">
                <label class="label has-text-grey-light is-size-7">Search Topic/Sub Topic</label>
                <input class="input" v-model="searchDraft" placeholder="Topic or sub topic"
                    @keyup.enter="searchFilters" />
            </div>

            <div class="column is-12-mobile is-3-tablet">
                <label class="label has-text-grey-light is-size-7">&nbsp;</label>
                <div class="filter-actions">
                    <button class="button is-primary has-text-white" @click="searchFilters">
                        <span class="icon">
                            <MagnifyingGlassIcon />
                        </span>
                        <span>Search</span>
                    </button>
                    <button class="button is-dark-accent" @click="resetFilters">
                        Reset Filters
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- INFO SECTION WITH TOPIC COUNT -->
    <div v-if="!loading && filteredLessons.length > 0" class="lesson-summary-row mb-3 has-text-grey is-size-7">
        <div class="info-stats">
            <span>📚 <strong>{{ filteredLessons.length }}</strong> lessons</span>
            <span class="mx-2">•</span>
            <span>📑 <strong>{{ totalTopics }}</strong> topics</span>
            <span class="mx-2">•</span>
            <span>
                <strong v-if="selectedGradeName">{{ selectedGradeName }}</strong>
                <span v-if="selectedGradeName && selectedSubjectName"> + </span>
                <strong v-if="selectedSubjectName">{{ selectedSubjectName }}</strong>
                <span v-if="!selectedGradeName && !selectedSubjectName">All grades & subjects</span>
            </span>
        </div>
        <button class="button is-primary has-text-white is-small mr-5" @click="createTopic">
            <span class="icon">
                <PlusIcon />
            </span>
            <span>{{ creating && createMode === 'topic' ? 'Close Form' : 'New Topic' }}</span>
        </button>
    </div>

    <div v-else-if="!loading && filteredLessons.length === 0" class="mb-3 has-text-grey is-size-7">
        No lessons found for this selection.
    </div>

    <!-- LOADING STATE -->
    <div v-if="loading" class="has-text-centered py-5">
        <Loader />
    </div>

    <!-- CONTENT - DESKTOP & MOBILE -->
    <template v-else>
        <!-- DESKTOP TABLE VIEW -->
        <div class="table-wrapper is-hidden-mobile">
            <table class="table is-fullwidth is-hoverable">
                <thead>
                    <tr>
                        <th>Title</th>
                        <th>Topic</th>
                        <th>Part</th>
                        <th>Active</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <!-- GROUPED TOPICS -->
                    <template v-for="group in groupedTopics" :key="group.topic">
                        <!-- TOPIC ROW -->
                        <tr class="topic-row">
                            <td colspan="5">
                                <div class="glass-card topic-card is-flex is-align-items-center is-justify-content-space-between"
                                    @click="toggleTopic(group.topic)">
                                    <div class="topic-title-area">
                                        <template v-if="editingTopic === group.topic">
                                            <div class="field has-addons mb-1" @click.stop>
                                                <div class="control">
                                                    <input class="input is-small topic-edit-input" v-model="topicDraft"
                                                        @keyup.enter="saveTopicEdit(group)"
                                                        @keyup.esc="cancelTopicEdit" />
                                                </div>
                                                <div class="control">
                                                    <button class="button is-small is-primary has-text-white topic-inline-button"
                                                        :class="{ 'is-loading': topicSaving }"
                                                        :disabled="topicSaving || !topicDraft.trim()"
                                                        @click="saveTopicEdit(group)">
                                                        Save
                                                    </button>
                                                </div>
                                                <div class="control">
                                                    <button class="button is-small topic-inline-button is-dark-accent"
                                                        :disabled="topicSaving" @click="cancelTopicEdit">
                                                        Cancel
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                        <template v-else-if="copyingTopic === group.topic">
                                            <div class="topic-move-controls" @click.stop>
                                                <div class="select is-small">
                                                    <select v-model="copyGradeId">
                                                        <option :value="null" disabled>Grade</option>
                                                        <option v-for="grade in cacheStore.grades" :key="grade.id"
                                                            :value="grade.id">
                                                            {{ grade.name }}
                                                        </option>
                                                    </select>
                                                </div>
                                                <div class="select is-small">
                                                    <select v-model="copySubjectId">
                                                        <option :value="null" disabled>Subject</option>
                                                        <option v-for="subject in cacheStore.subjects" :key="subject.id"
                                                            :value="subject.id">
                                                            {{ subject.name }}
                                                        </option>
                                                    </select>
                                                </div>
                                                <input class="input is-small topic-copy-input" v-model="copyTopicName"
                                                    placeholder="Topic name" @keyup.enter="saveTopicCopy(group)" />
                                                <button class="button is-small is-primary has-text-white"
                                                    :class="{ 'is-loading': topicCopying }"
                                                    :disabled="topicCopying || !copyGradeId || !copySubjectId || !copyTopicName.trim()"
                                                    @click="saveTopicCopy(group)">
                                                    Copy
                                                </button>
                                                <button class="button is-small" :disabled="topicCopying"
                                                    @click="cancelTopicCopy">
                                                    Cancel
                                                </button>
                                            </div>
                                        </template>
                                        <template v-else>
                                            <button class="topic-add-button" title="Add lesson to this topic"
                                                @click.stop="createLessonForTopic(group)">
                                                <PlusIcon />
                                            </button>
                                            <strong class="has-text-white">{{ group.topic }}</strong>
                                        </template>
                                        <p class="is-size-7 has-text-grey">
                                            {{ group.lessons.length }} lessons
                                        </p>
                                    </div>
                                    <div class="topic-actions" @click.stop>
                                        <button v-if="editingTopic !== group.topic"
                                            class="button is-small is-primary has-text-white topic-action-button"
                                            :disabled="copyingTopic === group.topic" @click="startTopicEdit(group)">
                                            Edit Topic
                                        </button>
                                        <button v-if="copyingTopic !== group.topic"
                                            class="button is-small topic-action-button is-amber-action"
                                            :disabled="editingTopic === group.topic" @click="startTopicCopy(group)">
                                            Copy
                                        </button>
                                        <button class="button is-small is-danger topic-action-button"
                                            :class="{ 'is-loading': deletingTopic === group.topic }"
                                            :disabled="editingTopic === group.topic || copyingTopic === group.topic || deletingTopic === group.topic"
                                            @click="deleteTopic(group)">
                                            Delete
                                        </button>
                                        <button class="button is-small is-dark-accent topic-action-button"
                                            @click="toggleTopic(group.topic)">
                                            {{ isTopicOpen(group.topic) ? 'Hide' : 'Show' }}
                                        </button>
                                    </div>
                                </div>
                            </td>
                        </tr>

                        <!-- LESSONS + EDIT ROWS (SINGLE LOOP) -->
                        <template v-if="isTopicOpen(group.topic)">
                            <template v-for="lesson in group.lessons" :key="lesson.id">
                                <!-- LESSON ROW -->
                                <tr>
                                    <td>
                                        <strong class="ml-6">{{ lesson.title }}</strong>
                                        <p v-if="lesson.sub_topic" class="ml-6 is-size-7 has-text-grey">
                                            {{ lesson.sub_topic }}
                                        </p>
                                    </td>
                                    <td>{{ lesson.topic }}</td>
                                    <td :class="{ 'has-text-grey-light is-italic': !lesson.part_number }">
                                        {{ lesson.part_number ?? 'N/A' }}
                                    </td>
                                    <td>{{ lesson.is_active ? 'Yes' : 'No' }}</td>
                                    <td>
                                        <div class="lesson-actions">
                                            <button class="button is-small is-primary has-text-white"
                                                @click.stop="openLessonEditor(lesson.id)">
                                                Edit
                                            </button>
                                            <button class="button is-small is-danger"
                                                :class="{ 'is-loading': deletingLessonId === lesson.id }"
                                                :disabled="deletingLessonId === lesson.id"
                                                @click.stop="deleteLesson(lesson)">
                                                Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </template>
                    </template>
                </tbody>
            </table>
        </div>

        <!-- MOBILE CARD VIEW (unchanged – already safe) -->
        <div class="is-hidden-tablet">
            <div v-for="group in groupedTopics" :key="group.topic">
                <div class="topic-header" @click="toggleTopic(group.topic)">
                    <div v-if="editingTopic === group.topic" class="topic-mobile-edit" @click.stop>
                        <input class="input is-small mb-2" v-model="topicDraft" @keyup.enter="saveTopicEdit(group)"
                            @keyup.esc="cancelTopicEdit" />
                        <div class="buttons are-small mb-0">
                            <button class="button is-primary has-text-white topic-inline-button"
                                :class="{ 'is-loading': topicSaving }" :disabled="topicSaving || !topicDraft.trim()"
                                @click="saveTopicEdit(group)">
                                Save
                            </button>
                            <button class="button topic-inline-button is-dark-accent" :disabled="topicSaving"
                                @click="cancelTopicEdit">
                                Cancel
                            </button>
                        </div>
                    </div>
                    <div v-else-if="copyingTopic === group.topic" class="topic-mobile-edit" @click.stop>
                        <div class="select is-small is-fullwidth mb-2">
                            <select v-model="copyGradeId">
                                <option :value="null" disabled>Grade</option>
                                <option v-for="grade in cacheStore.grades" :key="grade.id" :value="grade.id">
                                    {{ grade.name }}
                                </option>
                            </select>
                        </div>
                        <div class="select is-small is-fullwidth mb-2">
                            <select v-model="copySubjectId">
                                <option :value="null" disabled>Subject</option>
                                <option v-for="subject in cacheStore.subjects" :key="subject.id" :value="subject.id">
                                    {{ subject.name }}
                                </option>
                            </select>
                        </div>
                        <input class="input is-small mb-2" v-model="copyTopicName" placeholder="Topic name"
                            @keyup.enter="saveTopicCopy(group)" />
                        <div class="buttons are-small mb-0">
                            <button class="button is-primary has-text-white" :class="{ 'is-loading': topicCopying }"
                                :disabled="topicCopying || !copyGradeId || !copySubjectId || !copyTopicName.trim()"
                                @click="saveTopicCopy(group)">
                                Copy
                            </button>
                            <button class="button" :disabled="topicCopying" @click="cancelTopicCopy">
                                Cancel
                            </button>
                        </div>
                    </div>
                    <template v-else>
                        <button class="topic-add-button" title="Add lesson to this topic"
                            @click.stop="createLessonForTopic(group)">
                            <PlusIcon />
                        </button>
                        <strong>{{ group.topic }}</strong>
                        <span class="ml-2 has-text-grey">({{ group.lessons.length }})</span>
                        <button class="button is-small is-primary has-text-white is-pulled-right"
                            @click.stop="startTopicEdit(group)">
                            Edit
                        </button>
                        <button class="button is-small is-pulled-right mr-2 is-amber-action"
                            @click.stop="startTopicCopy(group)">
                            Copy
                        </button>
                        <button class="button is-small is-danger is-pulled-right mr-2"
                            :class="{ 'is-loading': deletingTopic === group.topic }"
                            :disabled="deletingTopic === group.topic" @click.stop="deleteTopic(group)">
                            Delete
                        </button>
                    </template>
                </div>

                <div v-if="isTopicOpen(group.topic)">
                    <!-- LESSON CARDS -->
                    <div v-for="lesson in group.lessons" :key="lesson.id" class="mobile-card">
                        <div class="card-content">
                            <strong>{{ lesson.title }}</strong>
                            <p v-if="lesson.sub_topic" class="is-size-7 has-text-grey mt-1">
                                {{ lesson.sub_topic }}
                            </p>
                            <div class="mt-1">
                                <span class="tag is-info is-light">Topic: {{ lesson.topic }}</span>
                            </div>
                            <div class="mt-2">
                                <span class="tag is-warning is-light">Part: {{ lesson.part_number ?? 'N/A' }}</span>
                                <span class="tag ml-1" :class="lesson.is_active ? 'is-success' : 'is-danger'">
                                    {{ lesson.is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </div>
                            <button class="button is-small is-primary has-text-white mt-2"
                                @click="openLessonEditor(lesson.id)">
                                Edit
                            </button>
                            <button class="button is-small is-danger mt-2 ml-2"
                                :class="{ 'is-loading': deletingLessonId === lesson.id }"
                                :disabled="deletingLessonId === lesson.id" @click="deleteLesson(lesson)">
                                Delete
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <createModal v-model="showCreateSubject" title="Create Subject">
            <input class="input" v-model="newSubjectName" placeholder="Subject name" :disabled="creatingSubject"
                @keyup.enter="createSubject" />

            <template #actions>
                <button class="button mr-2" :disabled="creatingSubject" @click="showCreateSubject = false">
                    Cancel
                </button>
                <button class="button is-primary has-text-white" :class="{ 'is-loading': creatingSubject }"
                    :disabled="creatingSubject || !newSubjectName.trim()" @click="createSubject">
                    Save
                </button>
            </template>
        </createModal>

        <createModal :model-value="showSubjectManager" title="Manage Subjects" @update:model-value="closeSubjectManager">
            <div class="field">
                <label class="label" for="managed-subject">Subject</label>
                <div class="select is-fullwidth">
                    <select id="managed-subject" v-model="managedSubjectId" :disabled="subjectBusy" @change="loadSubjectName">
                        <option :value="null" disabled>Choose a subject</option>
                        <option v-for="subject in cacheStore.subjects" :key="subject.id" :value="subject.id">
                            {{ subject.name }}
                        </option>
                    </select>
                </div>
            </div>
            <form v-if="managedSubject" @submit.prevent="renameSubject">
                <div class="field">
                    <label class="label" for="managed-subject-name">Subject name</label>
                    <input id="managed-subject-name" v-model.trim="managedSubjectName" class="input" required
                        maxlength="255" :disabled="subjectBusy" />
                </div>
                <div class="subject-actions">
                    <button type="submit" class="button is-primary has-text-white"
                        :disabled="subjectBusy || !managedSubjectName || managedSubjectName === managedSubject.name">
                        Save name
                    </button>
                    <button type="button" class="button is-danger is-light" :disabled="subjectBusy || confirmingSubjectDelete" @click="confirmingSubjectDelete = true">
                        Delete subject
                    </button>
                </div>
                <div v-if="confirmingSubjectDelete" class="mt-3">
                    <p class="mb-2">Delete {{ managedSubject.name }}? This cannot be undone.</p>
                    <div class="subject-actions">
                        <button type="button" class="button" @click="confirmingSubjectDelete = false">Cancel</button>
                        <button type="button" class="button is-danger" @click="deleteSubject">Confirm delete</button>
                    </div>
                </div>
            </form>
            <p v-if="subjectError" role="alert" class="has-text-danger mt-3">{{ subjectError }}</p>
            <p v-if="subjectStatus" role="status" class="mt-3">{{ subjectStatus }}</p>
        </createModal>

        <createModal v-model="editModalOpen" :title="editModalTitle" :subtitle="editModalSubtitle" wide form-tone>
            <LessonEditForm v-if="editingLesson" inline hide-heading :lesson="editingLesson"
                :topic-options="topicOptionsForLesson(editingLesson)"
                :sub-topic-options="subTopicOptionsForLesson(editingLesson)"
                @resource-changed="onLessonResourceChanged"
                @saved="onLessonSaved" @cancel="closeLessonEditor" />
        </createModal>

        <createModal v-model="lessonCreateModalOpen" :title="lessonCreateModalTitle"
            :subtitle="lessonCreateMessage" wide form-tone>
            <LessonEditForm v-if="creating" inline :lesson="createDraft"
                :grade_id="selectedGradeId" :subject_id="selectedSubjectId"
                :topic-options="topicOptionsForLesson(createDraft)"
                :sub-topic-options="subTopicOptionsForLesson(createDraft)"
                @saved="onCreated" @cancel="cancelCreate" />
        </createModal>

    </template>
</template>

<script setup>
import { ref, computed, nextTick, onMounted } from 'vue';
import api from '../../api';
import LessonEditForm from './LessonEditForm.vue';
import { MagnifyingGlassIcon, PlusIcon } from '@heroicons/vue/24/outline';
import { useCacheStore } from '@/stores/cache';
import Loader from '../common/Loader.vue';
import createModal from '../common/CreateModal.vue';
import { showAlert, showConfirm } from '../../composables/dialog';
/* PROPS */
const props = defineProps({
    grade_id: [String, Number],
    subject_id: [String, Number]
});

/* STORES */
const cacheStore = useCacheStore();

/* STATE */
const allLessons = ref([]);
const loading = ref(false);
const openTopics = ref({});
const editingId = ref(null);
const editingTopic = ref(null);
const topicDraft = ref('');
const topicSaving = ref(false);
const copyingTopic = ref(null);
const copyGradeId = ref(null);
const copySubjectId = ref(null);
const copyTopicName = ref('');
const topicCopying = ref(false);
const deletingTopic = ref(null);
const deletingLessonId = ref(null);
const creating = ref(false);
const createMode = ref('lesson');
const creatingTopicName = ref(null);
const createDraft = ref(null);
const showCreateSubject = ref(false);
const newSubjectName = ref('');
const creatingSubject = ref(false);
const showSubjectManager = ref(false);
const managedSubjectId = ref(null);
const managedSubjectName = ref('');
const subjectBusy = ref(false);
const confirmingSubjectDelete = ref(false);
const subjectError = ref('');
const subjectStatus = ref('');
const managedSubject = computed(() => cacheStore.subjects.find(subject => subject.id === managedSubjectId.value));
const emit = defineEmits(['navigate']);

const lessonCreateModalOpen = computed({
    get: () => creating.value,
    set: value => {
        if (!value) cancelCreate();
    },
});
const lessonCreateModalTitle = computed(() => 'Adding a new lesson');
const lessonCreateMessage = computed(() => {
    if (creatingTopicName.value) {
        return `This lesson will be added to ${creatingTopicName.value}.`;
    }
    if (createMode.value === 'topic') {
        return 'Create the first lesson for the new topic.';
    }
    return 'Enter the lesson details below.';
});

/* FILTER STATE */
const selectedGradeId = ref(null);
const selectedSubjectId = ref(null);
const searchDraft = ref('');
const appliedSearch = ref('');
const pendingResourceUpdate = ref(null);
const editingLesson = computed(() => allLessons.value.find(lesson => lesson.id === editingId.value) || null);
const editModalOpen = computed({
    get: () => Boolean(editingLesson.value),
    set: value => {
        if (!value) closeLessonEditor();
    },
});
const editModalTitle = computed(() => 'Editing lesson');
const editModalSubtitle = computed(() => editingLesson.value
    ? `Update ${editingLesson.value.title}.`
    : 'Update the lesson details and materials.');

/* COMPUTED: Filtered lessons */
const filteredLessons = computed(() => {
    let result = allLessons.value;
    if (selectedGradeId.value) {
        result = result.filter(lesson => lesson.grade_id === selectedGradeId.value);
    }
    if (selectedSubjectId.value) {
        result = result.filter(lesson => lesson.subject_id === selectedSubjectId.value);
    }
    const searchText = appliedSearch.value.trim().toLowerCase();
    if (searchText) {
        result = result.filter(lesson => [
            lesson.topic,
            lesson.sub_topic,
            lesson.title,
        ].some(value => String(value || '').toLowerCase().includes(searchText)));
    }
    return result;
});

/* COMPUTED: Total unique topics */
const totalTopics = computed(() => {
    const uniqueTopics = new Set();
    filteredLessons.value.forEach(lesson => {
        if (lesson.topic) uniqueTopics.add(lesson.topic);
    });
    return uniqueTopics.size;
});

/* COMPUTED: Group lessons by topic (with safety filter) */
const groupedTopics = computed(() => {
    const grouped = {};
    filteredLessons.value.forEach(lesson => {
        // Skip invalid lessons
        if (!lesson.topic || !lesson.id) return;
        if (!grouped[lesson.topic]) grouped[lesson.topic] = [];
        grouped[lesson.topic].push(lesson);
    });

    function extractTopicNumber(topic) {
        const match = topic.match(/^(\d+)/);
        return match ? parseInt(match[1], 10) : null;
    }

    const sortedGroups = Object.entries(grouped).sort((a, b) => {
        const aNum = extractTopicNumber(a[0]);
        const bNum = extractTopicNumber(b[0]);
        if (aNum === null && bNum !== null) return -1;
        if (aNum !== null && bNum === null) return 1;
        if (aNum === null && bNum === null) return a[0].localeCompare(b[0]);
        return aNum - bNum;
    });

    return sortedGroups.map(([topic, lessons]) => ({
        topic,
        lessons: lessons
            .filter(l => l && l.id) // extra safety
            .sort((a, b) => (a.part_number || 0) - (b.part_number || 0))
    }));
});

/* COMPUTED: Filter names */
const selectedGradeName = computed(() => {
    if (!selectedGradeId.value) return null;
    const grade = cacheStore.grades.find(g => g.id === selectedGradeId.value);
    return grade?.name;
});

const selectedSubjectName = computed(() => {
    if (!selectedSubjectId.value) return null;
    const subject = cacheStore.subjects.find(s => s.id === selectedSubjectId.value);
    return subject?.name;
});

/* COMPUTED: Available subjects for selected grade */
const availableSubjects = computed(() => {
    if (!selectedGradeId.value) return cacheStore.subjects;
    const subjectsWithLessons = new Set(
        allLessons.value
            .filter(lesson => lesson.grade_id === selectedGradeId.value)
            .map(lesson => lesson.subject_id)
    );
    return cacheStore.subjects.filter(subject => subjectsWithLessons.has(subject.id));
});

function lessonsForOptionScope(lesson = null) {
    const gradeId = lesson?.grade_id ?? selectedGradeId.value ?? props.grade_id;
    const subjectId = lesson?.subject_id ?? selectedSubjectId.value ?? props.subject_id;

    return allLessons.value.filter(item => {
        const matchesGrade = !gradeId || item.grade_id == gradeId;
        const matchesSubject = !subjectId || item.subject_id == subjectId;
        return matchesGrade && matchesSubject;
    });
}

function uniqueSorted(values) {
    return [...new Set(
        values
            .map(value => String(value || '').trim())
            .filter(Boolean)
    )].sort((a, b) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' }));
}

function topicOptionsForLesson(lesson = null) {
    return uniqueSorted(lessonsForOptionScope(lesson).map(item => item.topic));
}

function subTopicOptionsForLesson(lesson = null) {
    return lessonsForOptionScope(lesson)
        .filter(item => item.sub_topic)
        .map(item => ({
            topic: item.topic,
            name: item.sub_topic,
        }));
}

/* METHODS */
function toggleTopic(topic) {
    openTopics.value[topic] = !openTopics.value[topic];
}

const isTopicOpen = (topic) => openTopics.value[topic] === true;

function startTopicEdit(group) {
    editingId.value = null;
    cancelTopicCopy();
    editingTopic.value = group.topic;
    topicDraft.value = group.topic;
}

function cancelTopicEdit() {
    editingTopic.value = null;
    topicDraft.value = '';
}

function startTopicCopy(group) {
    editingId.value = null;
    cancelTopicEdit();
    copyingTopic.value = group.topic;
    copyGradeId.value = group.lessons[0]?.grade_id ?? selectedGradeId.value;
    copySubjectId.value = group.lessons[0]?.subject_id ?? selectedSubjectId.value;
    copyTopicName.value = group.topic;
}

function cancelTopicCopy() {
    copyingTopic.value = null;
    copyGradeId.value = null;
    copySubjectId.value = null;
    copyTopicName.value = '';
}

async function saveTopicEdit(group) {
    const newTopic = topicDraft.value.trim();

    if (!newTopic || newTopic === group.topic || topicSaving.value) {
        cancelTopicEdit();
        return;
    }

    topicSaving.value = true;

    try {
        await api.post('/admin/lessons/rename-topic', {
            lesson_ids: group.lessons.map(lesson => lesson.id),
            old_topic: group.topic,
            new_topic: newTopic,
        });

        openTopics.value[newTopic] = openTopics.value[group.topic] ?? true;
        delete openTopics.value[group.topic];
        cancelTopicEdit();
        await fetchAllLessons();
    } catch (e) {
        console.error('Error renaming topic:', e);
        alert('Failed to rename topic. Please try again.');
    } finally {
        topicSaving.value = false;
    }
}

async function saveTopicCopy(group) {
    const newTopic = copyTopicName.value.trim();

    if (!copyGradeId.value || !copySubjectId.value || !newTopic || topicCopying.value) return;

    topicCopying.value = true;

    try {
        await api.post('/admin/lessons/copy-topic', {
            lesson_ids: group.lessons.map(lesson => lesson.id),
            grade_id: copyGradeId.value,
            subject_id: copySubjectId.value,
            new_topic: newTopic,
        });

        cancelTopicCopy();
        await fetchAllLessons();
    } catch (e) {
        console.error('Error copying topic:', e);
        alert('Failed to copy topic. Please try again.');
    } finally {
        topicCopying.value = false;
    }
}

async function deleteTopic(group) {
    if (deletingTopic.value) return;

    const confirmed = await showConfirm({
        title: 'Delete Topic',
        message: `Delete "${group.topic}" and all ${group.lessons.length} lesson${group.lessons.length === 1 ? '' : 's'} in it?`,
        confirmText: 'Delete',
        cancelText: 'Cancel',
    });

    if (!confirmed) return;

    deletingTopic.value = group.topic;

    try {
        await api.post('/admin/lessons/delete-topic', {
            lesson_ids: group.lessons.map(lesson => lesson.id),
        });

        if (editingTopic.value === group.topic) cancelTopicEdit();
        if (copyingTopic.value === group.topic) cancelTopicCopy();
        delete openTopics.value[group.topic];
        await fetchAllLessons();
    } catch (e) {
        console.error('Error deleting topic:', e);
        await showAlert({
            title: 'Delete Failed',
            message: 'Failed to delete topic. Please try again.',
        });
    } finally {
        deletingTopic.value = null;
    }
}

async function deleteLesson(lesson) {
    if (deletingLessonId.value) return;

    const confirmed = await showConfirm({
        title: 'Delete Lesson',
        message: `Delete "${lesson.title}"?`,
        confirmText: 'Delete',
        cancelText: 'Cancel',
    });

    if (!confirmed) return;

    deletingLessonId.value = lesson.id;

    try {
        await api.delete(`/admin/lessons/${lesson.id}`);
        if (editingId.value === lesson.id) editingId.value = null;
        await fetchAllLessons();
    } catch (e) {
        console.error('Error deleting lesson:', e);
        await showAlert({
            title: 'Delete Failed',
            message: 'Failed to delete lesson. Please try again.',
        });
    } finally {
        deletingLessonId.value = null;
    }
}

const openLessonEditor = (id) => {
    pendingResourceUpdate.value = null;
    editingId.value = id;
};

const closeLessonEditor = () => {
    const resourceUpdate = pendingResourceUpdate.value;
    const lessonId = editingId.value;
    pendingResourceUpdate.value = null;
    editingId.value = null;

    if (resourceUpdate && lessonId) {
        nextTick(() => mergeLessonUpdate({ id: lessonId, ...resourceUpdate }));
    }
};

const onLessonSaved = (updatedLesson) => {
    mergeLessonUpdate(updatedLesson);
    pendingResourceUpdate.value = null;
    closeLessonEditor();
};

const onLessonResourceChanged = (resourceState) => {
    pendingResourceUpdate.value = resourceState;
};

function mergeLessonUpdate(updatedLesson) {
    if (!updatedLesson?.id) return;
    const index = allLessons.value.findIndex(lesson => lesson.id === updatedLesson.id);
    if (index !== -1) {
        allLessons.value[index] = { ...allLessons.value[index], ...updatedLesson };
    }
}

const onCreated = (createdLesson) => {
    if (createdLesson?.id) {
        const grade = cacheStore.grades.find(item => item.id == createdLesson.grade_id);
        const subject = cacheStore.subjects.find(item => item.id == createdLesson.subject_id);
        allLessons.value.push({ ...createdLesson, grade, subject });
        if (createdLesson.topic) openTopics.value[createdLesson.topic] = true;
    }
    cancelCreate();
};

/* FETCH ALL LESSONS */
async function fetchAllLessons() {
    loading.value = true;
    try {
        const res = await api.get("/lessons/all");
        console.log("All Lessons = ", res.data);
        allLessons.value = res.data || [];
    } catch (e) {
        console.error("Error fetching lessons:", e);
        allLessons.value = [];
    } finally {
        loading.value = false;
    }
}

/* FILTER HANDLERS */
function onGradeChange() {
    selectedSubjectId.value = null;
}

function onSubjectChange() { }

function searchFilters() {
    appliedSearch.value = searchDraft.value.trim();
    creating.value = false;
    creatingTopicName.value = null;
    createDraft.value = null;
    editingId.value = null;
    cancelTopicEdit();
    cancelTopicCopy();
}

function resetFilters() {
    selectedGradeId.value = null;
    selectedSubjectId.value = null;
    searchDraft.value = '';
    appliedSearch.value = '';
}

function createLesson() {
    creatingTopicName.value = null;
    createDraft.value = null;
    toggleCreateForm('lesson');
}

function createTopic() {
    creatingTopicName.value = null;
    createDraft.value = null;
    toggleCreateForm('topic');
}

function createLessonForTopic(group) {
    if (creating.value && creatingTopicName.value === group.topic) {
        cancelCreate();
        return;
    }

    const firstLesson = group.lessons[0] || {};
    const maxPart = Math.max(
        0,
        ...group.lessons.map(lesson => Number(lesson.part_number) || 0)
    );

    createMode.value = 'lesson';
    creating.value = true;
    creatingTopicName.value = group.topic;
    editingId.value = null;
    openTopics.value[group.topic] = true;
    createDraft.value = {
        title: '',
        topic: group.topic,
        sub_topic: '',
        part_number: maxPart + 1,
        vimeo_url: '',
        is_active: 1,
        description: '',
        duration: '',
        grade_id: selectedGradeId.value || firstLesson.grade_id || props.grade_id || '',
        subject_id: selectedSubjectId.value || firstLesson.subject_id || props.subject_id || '',
    };

}

function toggleCreateForm(mode) {
    const shouldClose = creating.value && createMode.value === mode;
    createMode.value = mode;
    editingId.value = null;
    creating.value = !shouldClose;

}

function cancelCreate() {
    creating.value = false;
    creatingTopicName.value = null;
    createDraft.value = null;
}

const createSubject = async () => {
    const subjectName = newSubjectName.value.trim();
    if (!subjectName || creatingSubject.value) return;

    creatingSubject.value = true;

    try {
        const res = await api.post('/addSubject', {
            name: subjectName
        });

        cacheStore.subjects.push(res.data);
        selectedSubjectId.value = res.data.id;

        showCreateSubject.value = false;
        newSubjectName.value = '';
    } finally {
        creatingSubject.value = false;
    }
};

function loadSubjectName() {
    confirmingSubjectDelete.value = false;
    managedSubjectName.value = managedSubject.value?.name ?? '';
    subjectError.value = '';
    subjectStatus.value = '';
}

async function openSubjectManager() {
    managedSubjectId.value = selectedSubjectId.value;
    loadSubjectName();
    showSubjectManager.value = true;
    try {
        await cacheStore.fetchSubjects();
        loadSubjectName();
    } catch {
        subjectError.value = 'Could not load subjects. Close and reopen to retry.';
    }
}

function closeSubjectManager() {
    if (!subjectBusy.value) showSubjectManager.value = false;
}

async function renameSubject() {
    if (!managedSubject.value || !managedSubjectName.value || subjectBusy.value) return;
    subjectError.value = '';
    subjectStatus.value = '';
    subjectBusy.value = true;
    try {
        const { data } = await api.put('/subjects/' + managedSubjectId.value, { name: managedSubjectName.value });
        cacheStore.subjects = cacheStore.subjects
            .map(subject => subject.id === data.id ? data : subject)
            .sort((first, second) => first.name.localeCompare(second.name));
        loadSubjectName();
        subjectStatus.value = 'Subject name saved.';
    } catch (error) {
        subjectError.value = error.response?.data?.errors?.name?.[0] ?? 'Could not save the subject name.';
    } finally {
        subjectBusy.value = false;
    }
}

async function deleteSubject() {
    if (!managedSubject.value || subjectBusy.value) return;
    const { id } = managedSubject.value;
    confirmingSubjectDelete.value = false;
    subjectError.value = '';
    subjectStatus.value = '';
    subjectBusy.value = true;

    try {
        await api.delete('/subjects/' + id);
        cacheStore.subjects = cacheStore.subjects.filter(subject => subject.id !== id);
        if (selectedSubjectId.value === id) selectedSubjectId.value = null;
        managedSubjectId.value = null;
        loadSubjectName();
        subjectStatus.value = 'Subject deleted.';
    } catch (error) {
        subjectError.value = error.response?.status === 409
            ? error.response.data.message
            : 'Could not delete the subject.';
    } finally {
        subjectBusy.value = false;
    }
}

/* LIFECYCLE */
onMounted(async () => {
    await cacheStore.fetchAllMetadata();
    await fetchAllLessons();
});
</script>

<style scoped>
.admin-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    flex-wrap: wrap;
    gap: 15px;
}

.subject-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.filter-section {
    background: rgba(255, 255, 255, 0.05);
    padding: 1rem;
    border-radius: 12px;
    backdrop-filter: blur(8px);
}

.filter-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.filter-actions .button {
    width: 100%;
    font-weight: 600;
}

.table-wrapper {
    background: white;
    border-radius: 12px;
    overflow-x: auto;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
}

.table {
    min-width: 800px;
}

.mobile-card {
    background: white;
    border-radius: 14px;
    padding: 14px;
    margin-bottom: 12px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.06);
}

.topic-card {
    padding: 12px 16px;
    border-radius: 12px;
    cursor: pointer;
    transition: all 0.2s;
    gap: 12px;
}

.topic-card:hover {
    background: rgba(255, 255, 255, 0.05);
    transform: translateX(5px);
}

.topic-header {
    padding: 12px;
    background: #f5f5f5;
    border-radius: 10px;
    margin-bottom: 10px;
    cursor: pointer;
    font-weight: bold;
    min-height: 48px;
}

.topic-header .topic-add-button {
    margin-right: 8px;
}

.topic-title-area {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    flex: 1;
    min-width: 0;
    align-self: stretch;
}

.topic-title-area:has(.topic-add-button) {
    display: grid;
    grid-template-columns: 30px minmax(0, 1fr);
    grid-template-rows: auto auto;
    column-gap: 16px;
    row-gap: 2px;
    align-items: center;
}

.topic-title-area:has(.topic-add-button) .topic-add-button {
    grid-column: 1;
    grid-row: 1 / 3;
    align-self: center;
}

.topic-title-area:has(.topic-add-button) strong,
.topic-title-area:has(.topic-add-button) p {
    grid-column: 2;
}

.topic-title-area p {
    flex-basis: 100%;
    margin-left: 38px;
}

.topic-title-area:has(.topic-add-button) p {
    margin-left: 0;
}

.topic-add-button {
    align-self: center;
    width: 30px;
    height: 30px;
    min-width: 30px;
    border: 0;
    border-radius: 50%;
    background: #4f46e5;
    color: #fff;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0;
    box-shadow: 0 8px 18px rgba(79, 70, 229, 0.28);
    transition: transform 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
    vertical-align: middle;
}

.topic-add-button:hover,
.topic-add-button:focus {
    background: #4338ca;
    box-shadow: 0 10px 22px rgba(79, 70, 229, 0.36);
    transform: translateY(-1px);
}

.topic-add-button svg {
    width: 18px;
    height: 18px;
    stroke-width: 2.5;
}

.topic-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
}

.topic-action-button {
    min-width: 82px;
    justify-content: center;
}

.topic-inline-button {
    min-width: 76px;
    justify-content: center;
    font-weight: 600;
}

.topic-title-area .field.has-addons {
    gap: 8px;
}

.topic-title-area .field.has-addons .control:not(:first-child) .button,
.topic-title-area .field.has-addons .control:not(:first-child) .input {
    border-radius: 4px;
}

.is-amber-action {
    background: #f59e0b !important;
    border-color: #f59e0b !important;
    color: #451a03 !important;
    font-weight: 600;
}

.is-amber-action:hover,
.is-amber-action:focus {
    background: #d97706 !important;
    border-color: #d97706 !important;
    color: #2f1202 !important;
}

.topic-edit-input {
    min-width: 220px;
}

.topic-copy-input {
    max-width: 220px;
}

.topic-move-controls {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
}

.topic-mobile-edit {
    cursor: default;
}

.lesson-actions {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.info-stats {
    background: rgba(255, 255, 255, 0.05);
    padding: 8px 12px;
    border-radius: 8px;
    display: inline-block;
    backdrop-filter: blur(4px);
}

.lesson-summary-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

@media (max-width: 768px) {
    .admin-header {
        flex-direction: column;
        align-items: stretch;
    }

    .filter-section {
        margin-top: 10px;
    }

    .info-stats {
        display: block;
        text-align: center;
    }

    .lesson-summary-row {
        align-items: stretch;
    }

    .lesson-summary-row .button {
        width: 100%;
    }

    .info-stats .mx-2 {
        margin: 0 4px;
    }
}

.topic-row {
    background-color: rgba(0, 0, 0, 0.02);
}

.glass-card {
    background: rgba(255, 255, 255, 0.03);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.1);
}
</style>
