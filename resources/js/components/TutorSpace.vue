<template>
    <Layout title="Tutor Space">
        <div class="admin-layout">
            <nav v-if="tools.length" class="admin-sidebar" aria-label="Tutor tools">
                <p class="sidebar-title">Tutor tools</p>
                <button class="menu-button" type="button" aria-controls="tool-menu" :aria-expanded="menuOpen" @click="menuOpen = !menuOpen">
                    <component :is="currentTool?.icon" class="tool-icon" aria-hidden="true" />
                    <span class="tool-label">{{ currentTool?.label }}</span>
                    <ReviewCount v-if="!menuOpen" v-bind="badge" />
                    <ChevronDownIcon class="chevron" aria-hidden="true" />
                </button>
                <div id="tool-menu" :class="{ open: menuOpen }">
                    <div v-if="auth.isAdmin" class="tool-row" :class="{ active: selectedTool === 'adminPanel' }">
                        <button class="tool-button" type="button" :aria-current="selectedTool === 'adminPanel' ? 'page' : undefined" @click="chooseTool('adminPanel')">
                            <KeyIcon class="tool-icon" aria-hidden="true" /> Admin Panel
                        </button>
                    </div>
                    <template v-for="group in toolGroups" :key="group.id">
                        <button v-if="group.id === 'more'" type="button" class="more-button" aria-controls="more"
                            :aria-expanded="moreOpen" @click="moreOpen = !moreOpen">
                            <Squares2X2Icon class="tool-icon" aria-hidden="true" />
                            <span class="tool-label">More Tools</span>
                            <ReviewCount v-if="!moreOpen && !pinned.includes('questionReview')" v-bind="badge" />
                            <ChevronDownIcon class="chevron" aria-hidden="true" />
                        </button>
                        <div :id="group.id" v-show="group.id === 'shortcuts' || moreOpen">
                            <p v-if="group.id === 'more'" class="hint">Tap a star to add a shortcut above.</p>
                            <template v-for="section in group.sections" :key="section.id">
                                <button v-if="section.label" class="section-button" type="button"
                                    :aria-controls="'tools-' + section.id" :aria-expanded="expanded === section.id"
                                    @click="expanded = expanded === section.id ? null : section.id">
                                    <component :is="section.icon" class="tool-icon" aria-hidden="true" />
                                    <span class="tool-label">{{ section.label }}</span>
                                    <ReviewCount v-if="section.id === 'academics' && expanded !== section.id && !pinned.includes('questionReview')" v-bind="badge" />
                                    <ChevronDownIcon class="chevron" aria-hidden="true" />
                                </button>
                                <div :id="'tools-' + section.id" :class="{ 'section-tools': section.label }" v-show="!section.label || expanded === section.id">
                                    <div v-for="tool in section.items" :key="tool.key" class="tool-row" :class="{ active: selectedTool === tool.key }">
                                        <button type="button" class="tool-button" :aria-current="selectedTool === tool.key ? 'page' : undefined" @click="chooseTool(tool.key)">
                                            <component :is="tool.icon" class="tool-icon" aria-hidden="true" />
                                            <span class="tool-label">{{ tool.label }}</span>
                                            <ReviewCount v-if="tool.key === 'questionReview'" v-bind="badge" />
                                        </button>
                                        <button v-if="tools.length > 1" type="button" class="star" :data-shortcut="tool.key" :aria-label="shortcutLabel(tool)" :title="shortcutLabel(tool)" @click="toggleShortcut(tool)">
                                            <StarIcon aria-hidden="true" :class="{ filled: pinned.includes(tool.key) }" />
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                    <p role="status" class="hint" v-if="saveError">Changes will only last until you leave this page.</p>
                </div>
                <div v-if="countsError" class="count-error" role="status">Review count unavailable. <button type="button" @click="loadReviewCount">Retry</button></div>
            </nav>
            <main class="admin-content">
                <AdminAccess v-if="auth.isAdmin && selectedTool === 'adminPanel'" :sections="assignableSections" />
                <component v-else-if="activeToolComponent && allowed(selectedTool)" :is="activeToolComponent" :key="currentView.name" v-bind="activeToolProps" @navigate="handleNavigation" @review-counts="updateReviewCount" />
                <p v-else role="status">No tools are enabled here. Ask an admin to update your Tutor Space access.</p>
            </main>
        </div>
    </Layout>
</template>
<script setup>
import { nextTick, ref, computed, defineAsyncComponent, onMounted, onBeforeUnmount, watch } from 'vue';
import { ChevronDownIcon, StarIcon, Squares2X2Icon, ClipboardDocumentListIcon, UsersIcon, KeyIcon,
    BookOpenIcon, CubeIcon, ClipboardDocumentCheckIcon, CheckBadgeIcon, SparklesIcon,
    AcademicCapIcon, GlobeAltIcon, MegaphoneIcon, ChatBubbleLeftEllipsisIcon, PhotoIcon, VideoCameraIcon, WindowIcon } from '@heroicons/vue/24/outline';
import Layout from './common/Layout.vue';
import ReviewCount from './tutor/ReviewCount.vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '../stores/auth';
import api from '../api';
import { useQuestionReviewSaves } from '../composables/questionReviewSaves';
import LessonList from './Lesson/LessonList.vue';
import LessonAll from './Lesson/LessonAll.vue';
import AccessRequestPage from './AccessRequestPage.vue';
import PackageBuilder from './PackageBuilder.vue';
import Announcement from './Announcement.vue';
import PackageList from './PackageList.vue';
import StudentManagement from './StudentManagement.vue';
import HomeImageManager from './HomeImageManager.vue';
import HomeDemoEditor from './HomeDemoEditor.vue';
import HomeFooterEditor from './HomeFooterEditor.vue';
import WhatsAppTest from './WhatsAppTest.vue';

const QuestionReviewPanel = defineAsyncComponent(() => import('./tutor/QuestionReviewPanel.vue'));
const GenerationPanel = defineAsyncComponent(() => import('./tutor/GenerationPanel.vue'));
const TestPaperManagement = defineAsyncComponent(() => import('./tutor/TestPaperManagement.vue'));
const LiveClass = defineAsyncComponent(() => import('./tutor/LiveClass.vue'));
const RegistrationPanel = defineAsyncComponent(() => import('./tutor/RegistrationPanel.vue'));
const AdminAccess = defineAsyncComponent(() => import('./tutor/AdminAccess.vue'));
const auth = useAuthStore();
const canReviewAnswers = computed(() => auth.isTutor || auth.isAdmin);
const allSections = computed(() => [
    {
        id: 'students', label: 'Accounts', icon: UsersIcon,
        items: [
            ...(canReviewAnswers.value ? [{ key: 'registrations', label: 'Registrations', icon: ClipboardDocumentListIcon }] : []),
            { key: 'students', label: 'Student List', icon: UsersIcon },
            { key: 'testPapers', label: 'Test Papers', icon: ClipboardDocumentListIcon },
            ...(canReviewAnswers.value ? [{ key: 'liveClass', label: 'Live Class', icon: UsersIcon }] : []),
            { key: 'access', label: 'Access Requests', icon: KeyIcon },
        ],
    },
    {
        id: 'academics', label: 'Academics', icon: AcademicCapIcon,
        items: [
            { key: 'lessons', label: 'Lessons', icon: BookOpenIcon },
            { key: 'packageList', label: 'Packages', icon: CubeIcon },
            { key: 'questionReview', label: 'Question Review', icon: ClipboardDocumentCheckIcon },
            ...(canReviewAnswers.value ? [
                { key: 'answerReview', label: 'Answer Approval', icon: CheckBadgeIcon },
                { key: 'generation', label: 'Generation', icon: SparklesIcon },
            ] : []),
        ],
    },
    {
        id: 'communication', label: 'Communication', icon: MegaphoneIcon,
        items: [
            { key: 'announcement', label: 'Announcements', icon: MegaphoneIcon },
            { key: 'whatsapp', label: 'WhatsApp', icon: ChatBubbleLeftEllipsisIcon },
        ],
    },
    {
        id: 'website', label: 'Website Content', icon: GlobeAltIcon,
        items: [
            { key: 'homeImages', label: 'Home Images', icon: PhotoIcon },
            { key: 'demoVideos', label: 'Demo Videos', icon: VideoCameraIcon },
            { key: 'footerContent', label: 'Footer Content', icon: WindowIcon },
        ],
    },
]);
const sections = computed(() => allSections.value.map(section => ({
    ...section, items: section.items.filter(tool => auth.canUseTool(tool.key)),
})).filter(section => section.items.length));
const assignableSections = computed(() => sections.value.map(section => ({
    ...section, items: section.items.filter(tool => tool.key !== 'liveMonitor'),
})));
const tools = computed(() => sections.value.flatMap(section => section.items));
const expanded = ref(null);
function sectionFor(key) {
    return sections.value.find(section => section.items.some(item => item.key === key))?.id;
}
const route = useRoute();
const router = useRouter();
function allowed(key) {
    return key === 'adminPanel' ? auth.isAdmin : tools.value.some(tool => tool.key === key);
}
function toolKey(name) {
    return ({ package: 'packageList', lessonList: 'lessons' })[name] || name;
}
const initialTool = allowed(route.query.tool) ? route.query.tool : tools.value[0]?.key;
const currentView = ref({ name: initialTool, props: initialTool === 'answerReview' ? { answerMode: true } : {} });
const selectedTool = computed(() => toolKey(currentView.value.name));
const currentTool = computed(() => tools.value.find(tool => tool.key === selectedTool.value)
    || { icon: KeyIcon, label: auth.isAdmin ? 'Admin Panel' : 'Tutor Space' });
const menuOpen = ref(false), moreOpen = ref(false), saveError = ref(false);
const pinned = ref([]);
const storageKey = computed(() => auth.user?.id ? `tutor.shortcuts.v1.${auth.user.id}` : null);
watch(storageKey, key => {
    let saved;
    try { saved = key && JSON.parse(localStorage.getItem(key)); } catch { saved = null; }
    pinned.value = Array.isArray(saved) && saved.every(item => typeof item === 'string')
        ? saved : ['registrations', 'students', 'testPapers', 'access', 'lessons', 'packageList'];
    moreOpen.value = !pinned.value.includes(selectedTool.value);
    expanded.value = moreOpen.value ? sectionFor(selectedTool.value) : null;
    saveError.value = false;
}, { immediate: true });

const toolGroups = computed(() => {
    if (tools.value.length === 1) return [{ id: 'shortcuts', sections: [{ id: 'pinned', items: tools.value }] }];
    const available = new Map(tools.value.map(tool => [tool.key, tool]));
    const shortcuts = [...new Set(pinned.value)].map(key => available.get(key)).filter(Boolean);
    const other = sections.value.map(section => ({
        ...section,
        items: section.items.filter(tool => !pinned.value.includes(tool.key)),
    })).filter(section => section.items.length);
    const groups = [{ id: 'shortcuts', sections: [{ id: 'pinned', items: shortcuts }] }];
    if (other.length) groups.push({ id: 'more', sections: other });
    return groups;
});
function shortcutLabel(tool) {
    return pinned.value.includes(tool.key) ? 'Remove ' + tool.label + ' from shortcuts' : 'Add ' + tool.label + ' to shortcuts';
}
async function toggleShortcut(tool) {
    const removing = pinned.value.includes(tool.key);
    pinned.value = removing ? pinned.value.filter(key => key !== tool.key) : [...pinned.value, tool.key];
    if (removing) {
        if (tool.key === selectedTool.value || !pinned.value.length) moreOpen.value = true;
        expanded.value = sectionFor(tool.key);
    }
    try {
        if (storageKey.value) localStorage.setItem(storageKey.value, JSON.stringify(pinned.value));
        saveError.value = !storageKey.value;
    } catch { saveError.value = true; }
    await nextTick();
    const star = document.querySelector(`[data-shortcut="${tool.key}"]`);
    const target = star?.offsetWidth ? star : document.querySelector('.admin-sidebar .more-button');
    target?.focus({ preventScroll: true });
}
const toolMap = { liveClass: LiveClass, generation: GenerationPanel, registrations: RegistrationPanel, questionReview: QuestionReviewPanel, answerReview: QuestionReviewPanel, lessons: LessonAll, lessonList: LessonList, access: AccessRequestPage, students: StudentManagement, testPapers: TestPaperManagement, whatsapp: WhatsAppTest, package: PackageBuilder, packageList: PackageList, demoVideos: HomeDemoEditor, footerContent: HomeFooterEditor, homeImages: HomeImageManager, announcement: Announcement };
const activeToolComponent = computed(() => toolMap[currentView.value.name]);
const activeToolProps = computed(() => currentView.value.name === 'students'
    ? { ...currentView.value.props, embedded: true }
    : currentView.value.props);
async function chooseTool(key) {
    menuOpen.value = false;
    if (pinned.value.includes(key)) moreOpen.value = false;
    if (!allowed(key)) return;
    if (key === selectedTool.value) {
        openView(key);
        return;
    }
    if (!route.query.tool && selectedTool.value !== tools.value[0]?.key) {
        await router.replace({query: {tool: selectedTool.value}});
    }
    await router.push({query: {tool: key}});
}
watch(() => route.query.tool, queryTool => {
    const tool = queryTool || tools.value[0]?.key;
    if (allowed(tool)) {
        openView(tool);
        moreOpen.value = !pinned.value.includes(tool);
        if (moreOpen.value) expanded.value = sectionFor(tool);
    }
});
function openView(name) {
    if (!allowed(name) || name === currentView.value.name) return;
    if (currentView.value.name === 'questionReview') loadReviewCount();
    currentView.value = { name, props: name === 'answerReview' ? { answerMode: true } : {} };
}
function handleNavigation(event) {
    if (!toolMap[event.name] || !allowed(toolKey(event.name))) return;
    currentView.value = { name: event.name, props: event.props || {} };
}
const reviewCount = ref(null), countsLoading = ref(false), countsError = ref(false);
const badge = computed(() => ({ count: reviewCount.value, loading: countsLoading.value, error: countsError.value }));
let countSerial = 0, disposed = false, lastCountAt = 0, countRefresh;
function updateReviewCount(counts) {
    if (!counts) { loadReviewCount(); return; }
    countSerial++;
    reviewCount.value = counts.pending_lessons;
    countsError.value = false;
    countsLoading.value = false;
    lastCountAt = Date.now();
}
async function loadReviewCount(refresh = false) {
    if (!auth.canUseTool('questionReview')) return;
    const serial = ++countSerial;
    countsLoading.value = reviewCount.value === null;
    try {
        const { data } = await api.get('/admin/question-reviews/counts', { params: refresh === true ? { refresh: 1 } : undefined });
        if (disposed || serial !== countSerial) return;
        reviewCount.value = data.notification_counts.pending_lessons;
        countsError.value = false;
        lastCountAt = Date.now();
    } catch {
        if (!disposed && serial === countSerial) { reviewCount.value = null; countsError.value = true; }
    } finally { if (!disposed && serial === countSerial) countsLoading.value = false; }
}
const reviewSaves = useQuestionReviewSaves();
watch(reviewSaves.result, () => { clearTimeout(countRefresh); countRefresh = setTimeout(() => loadReviewCount(true), 350); });
function refreshOnFocus() { if (Date.now() - lastCountAt > 60000) loadReviewCount(); }
onMounted(() => { loadReviewCount(); window.addEventListener('focus', refreshOnFocus); });
onBeforeUnmount(() => { disposed = true; clearTimeout(countRefresh); window.removeEventListener('focus', refreshOnFocus); });
</script>
<style scoped>
.admin-layout { display:flex; align-items:flex-start; gap:20px; }
.admin-sidebar { box-sizing:border-box; width:254px; flex-shrink:0; padding:12px; border:1px solid var(--app-border); border-radius:var(--app-radius); background:var(--app-glass); }
.sidebar-title { margin:4px 10px 12px; font-size:.7rem; text-transform:uppercase; letter-spacing:.12em; color:var(--app-muted); }
/* The star is a separate action so changing shortcuts never switches the workspace. */
.tool-row,.more-button,.menu-button { display:flex; align-items:center; border-radius:10px; }
.tool-row.active { background:rgba(99,102,241,.2); box-shadow:inset 0 0 0 1px rgba(129,140,248,.4); }
.admin-sidebar button { cursor:pointer; }
.section-button,.tool-button,.star,.more-button,.menu-button { display:flex; align-items:center; gap:9px; min-width:0; min-height:44px; padding:0 9px; border:0; border-radius:10px; background:transparent; color:var(--app-text,#fff); text-align:left; font:inherit; font-size:.82rem; }
.tool-button { flex:1; padding-right:0; }
.more-button,.menu-button { width:100%; font-weight:600; background:rgba(99,102,241,.09); }
.more-button { margin-top:6px; }
.menu-button { display:none; }
.section-button { width:100%; font-weight:600; color:#c7d2fe; }
.section-button[aria-expanded=true] { background:rgba(99,102,241,.1); }
.section-tools { margin:3px 0 6px 18px; padding-left:6px; border-left:1px solid rgba(165,180,252,.32); }
.section-tools .tool-button { padding-left:6px; gap:6px; font-size:.78rem; }
.section-tools .tool-icon { width:16px; height:16px; }
.section-button:hover,.tool-button:hover,.more-button:hover,.star:hover { background:rgba(99,102,241,.14); }
button:focus-visible { outline:2px solid #a5b4fc; outline-offset:2px; }
.tool-icon { width:19px; height:19px; flex-shrink:0; color:#a5b4fc; }
.tool-label { flex:1; min-width:0; overflow-wrap:anywhere; }
.star { flex:0 0 40px; justify-content:center; color:var(--app-muted); }
.star svg,.chevron { width:17px; height:17px; }
.filled { fill:currentColor; color:#facc66; }
[aria-expanded=true] .chevron { transform:rotate(180deg); }
.hint { margin:10px 9px 4px; font-size:.74rem; color:var(--app-muted); }
.admin-content { flex:1; min-width:0; width:100%; }
.count-error { margin:12px 6px 2px; font-size:.72rem; color:var(--app-muted); }
.count-error button { margin-left:5px; background:transparent; border:0; color:#c7d2fe; text-decoration:underline; cursor:pointer; }
.admin-content :deep(.package-container) { padding:0 !important; }
@media(max-width:768px) {
    .admin-layout { flex-direction:column; gap:14px; }
    .admin-sidebar { width:100%; }
    .menu-button { display:flex; }
    #tool-menu:not(.open) { display:none; }
    .star { flex-basis:44px; }
}
</style>
