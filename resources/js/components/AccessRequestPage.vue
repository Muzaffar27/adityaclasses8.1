<template>

    <p v-if="packageError" role="alert" class="has-text-danger mb-3">
        {{ packageError }}
        <button class="button is-small" @click="fetchPackageRequests">Refresh</button>
    </p>
    <section v-if="packageRequests.length" class="mb-4" aria-labelledby="package-requests-heading">
        <h2 id="package-requests-heading" class="title is-6 has-text-white">Package requests</h2>
        <article v-for="req in packageRequests" :key="req.id" class="card p-4 mb-2 package-request">
            <div>
                <strong class="has-text-white">{{ req.package_name }}</strong>
                <p class="has-text-grey-light is-size-7">{{ req.user.name }} &middot; {{ req.grade_name }}</p>
                <p class="has-text-grey-light is-size-7">{{ req.subjects.map(subject => subject.name).join(' · ') }}</p>
                <p class="has-text-white is-size-7">{{ formatDuration(req.duration_months) }} &middot; Rs {{ formatMoney(req.requested_price) }}</p>
            </div>
            <div class="buttons mb-0">
                <button class="button is-success is-small" :disabled="decidingPackages.has(req.id)"
                    @click="decidePackage(req.id, 'accepted')">Accept package</button>
                <button class="button is-danger is-small" :disabled="decidingPackages.has(req.id)"
                    @click="decidePackage(req.id, 'refused')">Refuse package</button>
            </div>
        </article>
    </section>

    <div v-if="!loading && !packageLoading && !packageError && !packageRequests.length && groupedRequests.length === 0" class="has-text-centered mt-6">
        <p class="has-text-grey">No access requests.</p>
    </div>

    <div v-else-if="loading || packageLoading">
        <Loader />
    </div>

    <div v-else>
        <div v-for="student in groupedRequests" :key="student.student_id" class="card mb-4 p-4">

            <!-- Student header -->
            <nav class="student-header" @click="toggleRequests(student.student_id)">
                <div class="left">
                    <span class="icon">
                        <ChevronRightIcon v-if="!expandedStudents.has(student.student_id)" />
                        <ChevronDownIcon v-else />
                    </span>

                    <p class="student-name">{{ student.student_name }}</p>

                    <span class="tag is-warning is-light is-rounded">
                        {{ student.accessRequests.length }}
                    </span>
                </div>

                <div class="right">

                    <button class="button is-success is-small"
                        :class="{ 'is-loading': loadingStudentsAccept.has(student.student_id) }"
                        :disabled="loadingStudentsAccept.has(student.student_id)" @click.stop="acceptStudent(student)">
                        Accept All
                    </button>

                    <button class="button is-danger is-small"
                        :class="{ 'is-loading': loadingStudentsRefuse.has(student.student_id) }"
                        :disabled="loadingStudentsRefuse.has(student.student_id)" @click.stop="refuseStudent(student)">
                        Refuse All
                    </button>

                </div>
            </nav>

            <div v-if="expandedStudents.has(student.student_id)" class="mt-3">
                <div v-for="req in student.accessRequests" :key="req.id"
                    class="is-flex is-justify-content-space-between is-align-items-center  py-1 border-bottom">

                    <p class="is-size-7 ml-5 has-text-white">
                        📘 {{ req.subject_name }}
                        <span class="has-text-grey">• {{ req.grade_name }}</span>
                        <span class="request-meta has-text-grey">
                            • {{ formatDuration(req.duration_months) }} • Rs {{ formatMoney(req.requested_price) }}
                        </span>
                    </p>

                    <div class="buttons">

                        <button class="button is-success is-small is-rounded"
                            :class="{ 'is-loading': loadingAccept.has(req.id) }" :disabled="loadingAccept.has(req.id)"
                            @click="acceptRequest(req.id)">
                            Accept
                        </button>

                        <button class="button is-danger is-small is-rounded"
                            :class="{ 'is-loading': loadingRefuse.has(req.id) }" :disabled="loadingRefuse.has(req.id)"
                            @click="refuseRequest(req.id)">
                            Refuse
                        </button>

                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>

import { ref, onMounted } from "vue";
import api from "../api";
import { computed } from "vue";
import { ChevronDownIcon, ChevronRightIcon } from "@heroicons/vue/24/outline";
import { useCacheStore } from "../stores/cache";
import Loader from "./common/Loader.vue";

const requests = ref([]);
const packageRequests = ref([]);
const packageLoading = ref(true);
const packageError = ref('');
const decidingPackages = ref(new Set());
const cache = useCacheStore();

const loading = ref(false);

const loadingAccept = ref(new Set());   //per lesson
const loadingRefuse = ref(new Set());   //per lesson

const loadingStudentsAccept = ref(new Set());  //per student
const loadingStudentsRefuse = ref(new Set());  //per student

onMounted(() => {
    fetchRequests();
    fetchPackageRequests();
});

const expandedStudents = ref(new Set());

async function withLoader(setRef, key, callback) {
    const newSet = new Set(setRef.value);
    newSet.add(key);
    setRef.value = newSet;

    try {
        await callback();
    } catch (e) {
        console.error(e);
    } finally {
        const newSet = new Set(setRef.value);
        newSet.delete(key);
        setRef.value = newSet;
    }
}

const toggleRequests = (studentId) => {
    const newSet = new Set(expandedStudents.value);

    if (newSet.has(studentId)) {
        newSet.delete(studentId);
    } else {
        newSet.add(studentId);
    }

    expandedStudents.value = newSet;
};

const groupedRequests = computed(() => {
    const groups = {};

    requests.value.forEach(req => {
        if (!groups[req.student_id]) {
            groups[req.student_id] = {
                student_id: req.student_id,
                student_name: req.student_name,
                accessRequests: []
            };
        }

        groups[req.student_id].accessRequests.push(req);
    });

    return Object.values(groups);
});

//fetch requests lists
async function fetchRequests() {
    loading.value = true;

    try {
        const { data } = await api.get("/lesson-access/list_request");
        requests.value = data;
    }
    catch (e) {
        console.error("Error Access request page : ", e)
    } finally {
        loading.value = false;
    }
}

async function fetchPackageRequests() {
    packageLoading.value = true;
    packageError.value = '';
    try {
        const { data } = await api.get('/package-access/requests');
        packageRequests.value = data;
    } catch {
        packageError.value = 'Could not load package requests.';
    } finally {
        packageLoading.value = false;
    }
}

function decidePackage(id, status) {
    withLoader(decidingPackages, id, async () => {
        packageError.value = '';
        try {
            await api.put('/package-access/requests/' + id, { status });
            packageRequests.value = packageRequests.value.filter(request => request.id !== id);
        } catch (error) {
            packageError.value = error.response?.data?.message || 'Could not update the package request.';
        }
    });
}

function acceptRequest(id) {
    withLoader(loadingAccept, id, async () => {
        await api.post("/lesson-access/accept", { id });
        requests.value = requests.value.filter(r => r.id !== id);
        cache.decrementPending(1);
    });
}

function refuseRequest(id) {
    withLoader(loadingRefuse, id, async () => {
        await api.post("/lesson-access/refuse", { id });
        requests.value = requests.value.filter(r => r.id !== id);
        cache.decrementPending(1);
    });
}

function acceptStudent(student) {
    const ids = student.accessRequests.map(r => r.id);

    withLoader(loadingStudentsAccept, student.student_id, async () => {
        await api.post("/lesson-access/accept-multiple", { ids });

        requests.value = requests.value.filter(r => !ids.includes(r.id));
        cache.decrementPending(ids.length);
    });
}

function refuseStudent(student) {
    const ids = student.accessRequests.map(r => r.id);

    withLoader(loadingStudentsRefuse, student.student_id, async () => {
        await api.post("/lesson-access/refuse-multiple", { ids });

        requests.value = requests.value.filter(r => !ids.includes(r.id));
        cache.decrementPending(ids.length);
    });
}

function formatDuration(months) {
    const duration = Number(months || 3);
    return `${duration} months`;
}

function formatMoney(value) {
    return Number(value || 0).toFixed(2);
}

</script>

<style>
.package-request { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 12px; }
.package-request > div { min-width: 0; overflow-wrap: anywhere; }
.student-name {
    font-weight: 700;
    font-size: 1.1rem;
}

.lesson-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-top: 1px solid rgba(0, 0, 0, 0.05);
}

.student-header {
    display: flex;
    justify-content: space-between;
    align-items: center;

    padding: 10px 12px;
    border-radius: 12px;

    cursor: pointer;
    transition: all 0.2s ease;

    background: rgba(255, 255, 255, 0.02);
}

/* hover (desktop) */
.student-header:hover {
    background: rgba(79, 70, 229, 0.15);
    transform: translateY(-1px);
}

/* tap (mobile) */
.student-header:active {
    transform: scale(0.98);
}

/* left side */
.student-header .left {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* right buttons */
.student-header .right {
    display: flex;
    gap: 6px;
}

/* name */
.student-name {
    font-weight: 600;
    color: white;
}

.request-meta {
    margin-left: 6px;
}

.expand-enter-active,
.expand-leave-active {
    transition: all 0.25s ease;
}

.expand-enter-from,
.expand-leave-to {
    opacity: 0;
    transform: translateY(-5px);
}
</style>
