<template>
    <Layout title="Enrolled Courses" :loading="loading">

        <div v-if="loading" class="columns is-multiline is-mobile">
            <div v-for="i in 3" :key="i" class="column is-12-mobile is-4-tablet">
                <div class="skeleton-card"></div>
            </div>
        </div>

        <div v-else-if="loadError" class="has-text-centered py-6" role="alert">
            <h2 class="is-size-5 has-text-white mb-3">Could not load your courses</h2>
            <button type="button" class="button is-primary is-outlined is-rounded" @click="fetchMyCourses">
                Try again
            </button>
        </div>

        <div v-else class="columns is-multiline is-mobile">
            <div v-if="openGroup" class="column is-12">
                <router-link :to="allCoursesLocation" class="button is-small is-rounded is-dark mb-3">
                    All courses
                </router-link>
                <h2 class="title is-5 has-text-white">{{ openGroup.name }}</h2>
            </div>

            <div v-if="!openGroup && hasCourses" class="column is-12">
                <div class="course-controls">
                    <div v-if="hasBothTypes" class="course-filters" role="group" aria-label="Filter courses by type">
                        <button v-for="filter in courseFilters" :key="filter.value" type="button"
                            :aria-pressed="courseFilter === filter.value" @click="courseFilter = filter.value">
                            {{ filter.label }}
                        </button>
                    </div>
                    <label class="course-search">
                        <MagnifyingGlassIcon aria-hidden="true" />
                        <input v-model="search" type="search" aria-label="Find a course" placeholder="Find a course" />
                    </label>
                </div>
            </div>

            <div v-for="card in visibleCards" :key="card.key" class="column is-12-mobile is-4-tablet">
                <div class="card glass-card card-click-surface">
                    <div class="card-content">
                        <div>
                            <div class="course-card-top mb-4" :class="{ 'has-remove': card.course && canLeaveCourse }">
                                <span class="tag is-dark-accent course-grade">{{ card.grade }}</span>
                                <span v-if="card.group" class="tag is-dark-accent">
                                    {{ card.group.courses.length }} {{ card.group.courses.length === 1 ? 'subject' : 'subjects' }}
                                </span>
                                <span v-else class="expiry-badge" :title="expiryTitle(card.course.expires_at)">
                                    <CalendarDaysIcon class="expiry-icon" />
                                    <span>Exp:</span>
                                    <strong>{{ formatExpiryDate(card.course.expires_at) }}</strong>
                                </span>
                                <button v-if="card.course && canLeaveCourse" class="course-remove card-secondary-action" type="button"
                                    :aria-label="`Remove access to ${card.grade} ${card.name}`" title="Remove my access"
                                    :disabled="leavingCourse" @click="leaveCourse(card)">
                                    <XMarkIcon aria-hidden="true" />
                                </button>
                            </div>
                            <h3 class="title is-5 has-text-white mb-5">{{ card.name }}</h3>
                        </div>

                        <router-link v-if="card.group"
                            :to="{ ...allCoursesLocation, query: { ...allCoursesLocation.query, package: card.group.id } }"
                            class="button is-primary is-fullwidth is-rounded action-btn card-primary-action has-text-white">
                            <span>View subjects</span>
                            <span class="icon is-small ml-2">
                                <ArrowRightIcon class="hero-icon-sm" />
                            </span>
                        </router-link>
                        <button v-else class="button is-primary is-fullwidth is-rounded action-btn card-primary-action has-text-white"
                            @click="viewLessons(card.course.grade_id, card.course.subject_id)">
                            <span>View lessons</span>
                            <span class="icon is-small ml-2">
                                <ArrowRightIcon class="hero-icon-sm" />
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <div v-if="!openGroup && hasCourses && !visibleCards.length"
                class="column is-12 has-text-centered py-6" role="status">
                <h3 class="is-size-5 has-text-white mb-3">No matching courses</h3>
                <button type="button" class="button is-primary is-outlined is-rounded" @click="clearFilters">
                    Clear filters
                </button>
            </div>

            <div v-if="!hasCourses" class="column is-12 has-text-centered py-6">
                <div class="empty-container">
                    <div class="is-flex is-justify-content-center mb-3">
                        <FolderOpenIcon class="hero-icon-xl has-text-grey-dark" />
                    </div>
                    <h3 class="is-size-4 has-text-white mt-3">No courses yet</h3>
                    <p class="has-text-grey mb-5">Start your learning journey by browsing our subjects.</p>
                    <router-link to="/subjects" class="button is-primary is-outlined is-rounded">
                        Browse Catalog
                    </router-link>
                </div>
            </div>
        </div>
    </Layout>
</template>

<script setup>
import { computed, ref, onMounted, watch } from 'vue';
import api from '../api';
import { useRoute, useRouter } from 'vue-router';
import Layout from './common/Layout.vue';
import { useAuthStore } from '../stores/auth';
import { showAlert, showConfirm } from '../composables/dialog';

// IMPORT HEROICONS (Outline version is usually best for dark mode)
import {
    CalendarDaysIcon,
    ArrowRightIcon,
    FolderOpenIcon,
    MagnifyingGlassIcon,
    XMarkIcon,
} from '@heroicons/vue/24/outline';

const router = useRouter();
const route = useRoute();
const auth = useAuthStore();
const canLeaveCourse = computed(() => auth.isTutor || auth.isAdmin);
const leavingCourse = ref(false);
const enrolledCourses = ref([]);
const groups = ref([]);
const loading = ref(true);
const loadError = ref(false);
const courseFilter = ref('all');
const search = ref('');
const courseFilters = [
    { value: 'all', label: 'All' },
    { value: 'packages', label: 'Packages' },
    { value: 'subjects', label: 'Subjects' },
];
const hasCourses = computed(() => groups.value.length > 0 || enrolledCourses.value.length > 0);
const hasBothTypes = computed(() => groups.value.length > 0 && enrolledCourses.value.length > 0);
const searchTerm = computed(() => search.value.trim().toLocaleLowerCase());
const matchesSearch = (value) => (value || '').toLocaleLowerCase().includes(searchTerm.value);
const courseMatches = (course) => matchesSearch(course.subject?.name) || matchesSearch(course.grade?.name);

function clearFilters() {
    search.value = '';
    courseFilter.value = 'all';
}

const collator = new Intl.Collator(undefined, { numeric: true });
const openGroup = computed(() => groups.value.find(group => group.id === route.query.package));
const visibleCards = computed(() => {
    const packageCards = openGroup.value || (hasBothTypes.value && courseFilter.value === 'subjects')
        ? []
        : groups.value.filter(group =>
            matchesSearch(group.name) || matchesSearch(group.grade_name) || group.courses.some(courseMatches)
        ).map(group => ({ key: group.id, name: group.name, grade: group.grade_name || '', group }));

    const subjects = openGroup.value?.courses ?? enrolledCourses.value;
    const subjectCards = !openGroup.value && hasBothTypes.value && courseFilter.value === 'packages'
        ? []
        : subjects.filter(course => openGroup.value || courseMatches(course)).map(course => ({
            key: 'subject-' + course.id,
            name: course.subject?.name || '',
            grade: course.grade?.name || '',
            course,
        }));

    return [...packageCards, ...subjectCards].sort((first, second) =>
        Number(!first.grade) - Number(!second.grade)
        || collator.compare(first.grade, second.grade)
        || Number(Boolean(second.group)) - Number(Boolean(first.group))
        || collator.compare(first.name, second.name)
    );
});
const allCoursesLocation = computed(() => {
    const { package: _, ...query } = route.query;
    return { name: 'myCourses', query };
});

watch(() => route.query.package, () => window.scrollTo(0, 0), { flush: 'post' });

const fetchMyCourses = async () => {
    loading.value = true;
    loadError.value = false;
    try {
        const { data } = await api.get('/myCourses', { params: { grouped: 1 } });
        enrolledCourses.value = Array.isArray(data) ? data : data.courses;
        groups.value = data.groups || [];
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
};

const viewLessons = (gradeId, subjectId) => {
    router.push({
        name: "lesson",
        params: { gradeId, subjectId }
    });
};

async function leaveCourse(card) {
    leavingCourse.value = true;
    try {
        const confirmed = await showConfirm({
            title: 'Remove my access?',
            message: `${card.grade} ${card.name} will be removed from your courses.`,
            confirmText: 'Remove access',
        });
        if (!confirmed) return;

        await api.delete(`/myCourses/${card.course.grade_id}/${card.course.subject_id}`);
        await fetchMyCourses();
        if (route.query.package && !openGroup.value && !loadError.value) {
            await router.replace(allCoursesLocation.value);
        }
    } catch {
        await showAlert({ title: 'Could not remove access', message: 'Please try again.' });
    } finally {
        leavingCourse.value = false;
    }
}

function formatExpiryDate(value) {
    if (!value) return 'No expiry';

    return new Intl.DateTimeFormat('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(value));
}

function expiryTitle(value) {
    return value ? `Access expires on ${formatExpiryDate(value)}` : 'No expiry date';
}

onMounted(fetchMyCourses);
</script>

<style scoped>
.columns.is-mobile {
    padding: 0 10px;
}

.course-controls { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.course-filters {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 4px;
    width: min(100%, 320px);
    padding: 4px;
    border: 1px solid #343c57;
    border-radius: 12px;
    background: #1b2031;
}
.course-filters button {
    min-height: 44px;
    padding: 5px 8px;
    border: 1px solid transparent;
    border-radius: 8px;
    background: transparent;
    color: #c3cce3;
    font: inherit;
    font-size: .83rem;
    font-weight: 600;
    cursor: pointer;
}
.course-filters button[aria-pressed="true"] { border-color: #707bd9; background: #343b73; color: #fff; }
.course-filters button:hover { color: #fff; }
.course-search {
    display: flex;
    align-items: center;
    gap: 9px;
    width: min(100%, 300px);
    min-height: 46px;
    padding: 0 12px;
    border: 1px solid #343c57;
    border-radius: 10px;
    background: #191d29;
    color: #aeb9dc;
}
.course-search svg { width: 18px; height: 18px; flex-shrink: 0; }
.course-search input {
    flex: 1;
    min-width: 0;
    min-height: 44px;
    padding: 0;
    border: 0;
    outline: none;
    background: transparent;
    color: #f4f5ff;
    font: inherit;
    font-size: 1rem;
}
.course-search input::placeholder { color: #aeb9dc; }
.course-search:focus-within, .course-filters button:focus-visible { outline: 2px solid #a5b4fc; outline-offset: 2px; }

@media (max-width: 600px) {
    .course-controls { display: grid; grid-template-columns: minmax(0, 1fr); }
    .course-filters, .course-search { width: 100%; }
}

.course-card-top {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 10px;
}

.course-grade { margin-right: auto; }
.course-card-top.has-remove { position: relative; padding-right: 46px; min-height: 36px; }
.course-remove {
    position: absolute;
    top: -6px;
    right: -6px;
    display: grid;
    place-items: center;
    width: 44px;
    min-height: 44px;
    border: 1px solid #343c57;
    border-radius: 10px;
    background: #1b2031;
    color: #c3cce3;
    cursor: pointer;
}
.course-remove svg { width: 20px; height: 20px; }
.course-remove:hover { color: #fecaca; border-color: #fca5a5; }
.course-remove:focus-visible { outline: 2px solid #a5b4fc; outline-offset: 2px; }
.course-remove:disabled { opacity: .55; cursor: default; }

.expiry-badge {
    display: inline-flex;
    align-items: baseline;
    gap: 5px;
    padding: 4px 8px;
    border: 1px solid rgba(251, 113, 133, 0.42);
    border-radius: 999px;
    background: rgba(251, 113, 133, 0.12);
    color: #fca5a5;
    font-size: 0.68rem;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}

.expiry-badge strong {
    color: #fecaca;
    font-weight: 800;
}

.expiry-icon {
    width: 14px;
    height: 14px;
    flex: 0 0 auto;
    position: relative;
    top: 2px;
}
</style>
