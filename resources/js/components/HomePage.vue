<template>
  <Layout title="Home" :showBack="false">

    <AnnouncementBanner />

    <!-- Student showcase -->
    <div v-if="showcaseImages.length" class="hero-students mb-5"
      :class="[`hero-students--${showcaseLayout}`, { 'hero-students--daily': dailyFact, 'hero-students--daily-only': dailyFact && showcaseImages.length === 1 }]" aria-label="Student photo gallery">
      <div class="hero-track" :class="[`hero-track--${showcaseImages.length}`, `hero-track--${showcaseLayout}`]">
        <div v-for="(image, index) in showcaseImages" :key="index" class="hero-slide" :class="{ 'hero-slide--daily': image.role === 'daily_fact' }"
          :style="{ '--reveal-delay': `${index * 140}ms` }">
          <Transition :name="`photo-${showcaseEffect}`">
            <img
              v-if="image.src"
              :key="image.src"
              :src="image.src"
              :alt="image.role === 'daily_fact' && !image.factText ? image.alt : ''"
              width="420"
              height="190"
              :fetchpriority="index === 0 ? 'high' : 'auto'"
              decoding="async"
              @error="hideBrokenImage"
            />
          </Transition>
          <HomeFactCaption v-if="image.role === 'daily_fact' && image.factText" class="hero-fact-caption" :text="image.factText" />
        </div>
      </div>

      <div class="hero-overlay">
        <p class="hero-title">Master Your Subjects</p>
        <p class="hero-sub">Structured learning built for real understanding</p>
      </div>
    </div>

    <div class="learning-wrapper learning-panel" :class="{ 'has-shortcuts': auth.isLoggedIn }">

      <!-- LEFT: My Learning -->
      <div class="learning-left">
        <p class="section-label section-primary mb-3">My Learning</p>

        <!-- ✅ LOGGED IN -->
        <HomeDashboardCard v-if="auth.isLoggedIn" :key="auth.user.id" :account-id="auth.user.id" />

        <!-- 🚀 NOT LOGGED IN -->
        <div v-else
          class="glass-card clickable-card p-4 is-flex is-align-items-center is-justify-content-center has-text-centered"
          @click="$router.push({ name: 'register' })">
          <div>
            <div class="mb-2">
              <span class="tag is-warning is-light is-rounded is-medium">🔒</span>
            </div>

            <p class="has-text-weight-semibold is-size-7 mb-1">
              Access Your Courses
            </p>
            <p class="is-size-7 has-text-grey-light">
              Login to continue learning
            </p>
          </div>
        </div>

      </div>

      <!-- RIGHT: Grades -->
      <div class="learning-right">
        <p class="section-label section-secondary mb-3">Browse by Grade</p>
        <div v-if="grades.length" class="grade-grid">
          <button type="button" class="grade-pill is-clickable" v-for="grade in grades" :key="grade.id" @click="selectGrade(grade)">
            {{ grade.name }}
          </button>
        </div>
        <Loader v-else-if="cache.loading" />
        <button v-else-if="!cache.gradesLoaded" type="button" class="grade-pill" @click="cache.fetchAllMetadata()">Retry loading grades</button>
        <p v-else class="has-text-grey-light is-size-7">No grades available.</p>
      </div>
    </div>

    <!-- Enrolled Courses -->
    <p class="section-label mb-3">{{ homepageContent.demo.title }}</p>
    <div class="mb-5">
      <div v-if="courses.length">
        <div v-for="course in courses" :key="course.id" :class="['course-row', course.backgroundClass, 'mb-2']"
          @click="openDemo(course)">
          <div :class="['course-dot', course.colorClass]">{{ course.emoji }}</div>
          <div style="flex:1; min-width:0;">
            <p class="has-text-weight-semibold is-size-7 mb-0">{{ course.title }}</p>
            <p class="is-size-7 has-text-grey-light">{{ course.meta }}</p>
          </div>
          <span :class="['course-tag', course.tagClass]">{{ course.subject }}</span>
        </div>
        <!-- Request more row -->
        <div class="course-row course-row--dashed">
          <div class="course-dot" style="background:rgba(245,158,11,0.1);">➕</div>
          <div style="flex:1;">
            <p class="is-size-7 has-text-weight-semibold mb-0">Looking for more lessons?</p>
            <p class="is-size-7 has-text-grey-light">Pick your grade above and continue learning</p>
          </div>
          <span class="course-tag course-tag--amber">Continue</span>
        </div>
      </div>
      <div v-else class="empty-container has-text-centered">
        <p class="has-text-grey-light">No courses yet. Request access to get started 🚀</p>
      </div>
    </div>


    <div v-if="!auth.isLoggedIn" class="glass-card p-5 has-text-centered mt-5">
      <h3 class="title is-6 has-text-white mb-2">
        Ready to Start Learning?
      </h3>
      <p class="is-size-7 has-text-grey-light mb-3">
        Join now and get access to structured lessons and tutor support.
      </p>

      <button class="button is-primary is-rounded has-text-white" @click="$router.push({ name: 'register' })">
        Create Account
      </button>
    </div>

    <!-- Footer -->
    <footer class="site-footer mt-5">
      <div class="footer-main">
        <div class="footer-brand">
          <div class="footer-logo">{{ footerInitial }}</div>
          <div>
            <p class="footer-title">{{ homepageContent.footer.brandName }}</p>
            <p class="footer-copy">{{ homepageContent.footer.description }}</p>
            <p class="footer-meta">{{ homepageContent.footer.subjects }}</p>
          </div>
        </div>

        <div class="footer-details">
          <div class="footer-detail">
            <span>Phone</span>
            <a :href="`tel:${homepageContent.footer.phone}`">{{ homepageContent.footer.phone }}</a>
          </div>
          <div class="footer-detail">
            <span>Email</span>
            <a :href="`mailto:${homepageContent.footer.email}`">{{ homepageContent.footer.email }}</a>
          </div>
          <div class="footer-detail">
            <span>Location</span>
            <p>{{ homepageContent.footer.location }}</p>
          </div>
        </div>
      </div>

      <div class="footer-bottom">
        <span>{{ homepageContent.footer.tutorName }}</span>
        <span>{{ homepageContent.footer.supportText }}</span>
      </div>
    </footer>

    <Transition name="fade">
      <div v-if="selectedDemoVideo" class="video-modal" @click.self="closeDemo">

        <div class="video-box glass-card">

          <div class="video-header p-4 is-flex is-align-items-center">
            <h3 class="video-title has-text-white is-size-6">
              {{ selectedDemoVideo.title }}
            </h3>

            <button class="close-btn ml-auto" type="button" aria-label="Close video" title="Close video"
              @click.stop="closeDemo">
              <XMarkIcon class="close-icon" aria-hidden="true" />
            </button>
          </div>

          <div class="video-container">

            <!-- thumbnail -->
            <div v-if="!isDemoPlaying" class="video-placeholder" @click="startDemoVideo">
              <div class="play-overlay">▶</div>
            </div>

            <!-- iframe -->
            <iframe v-else :src="demoVideoUrl" class="video-frame" frameborder="0"
              allow="autoplay; fullscreen; picture-in-picture" allowfullscreen />

          </div>

        </div>

      </div>
    </Transition>
  </Layout>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount, computed } from "vue";
import AnnouncementBanner from './common/AnnouncementBanner.vue';
import Layout from './common/Layout.vue';
import { useRoute, useRouter } from "vue-router";
import { useCacheStore } from "../stores/cache";
import { useAuthStore } from "../stores/auth";
import api from "../api";
import HomeDashboardCard from './HomeDashboardCard.vue';
import HomeFactCaption from './HomeFactCaption.vue';
import { chooseFactBackground, factBackgroundSeed, imageFactTheme, mauritiusFactSlot } from '../utils/factBackgrounds.mjs';
import { XMarkIcon } from '@heroicons/vue/24/outline';

import { storeToRefs } from "pinia";
import Loader from "./common/Loader.vue";

const router = useRouter();
const route = useRoute();

const cache = useCacheStore();
const auth = useAuthStore();

const { grades } = storeToRefs(cache);

const selectedDemoVideo = ref(null);
const isDemoPlaying = ref(false);


const homepageImages = ref([]);

const defaultHomepageContent = {
  demo: {
    title: "Watch how lessons are explained before enrolling",
    videos: [
      {
        id: 1,
        title: "Mathematics",
        subject: "Grade 12",
        meta: "Simultaneous Equations",
        emoji: "📐",
        backgroundClass: "",
        colorClass: "cd-math",
        tagClass: "",
        video: "https://player.vimeo.com/video/1075679310?title=0&byline=0&portrait=0&badge=0&autopause=0&player_id=0&app_id=58479",
      },
      {
        id: 2,
        title: "Accounts",
        subject: "Grade 10",
        meta: "Double Entry",
        emoji: "🔬",
        backgroundClass: "",
        colorClass: "cd-sci",
        tagClass: "green",
        video: "https://player.vimeo.com/video/820746971?h=f2f8ed7cf3",
      },
    ],
  },
  footer: {
    brandName: "Aditya Classes",
    description: "Structured private tuition for Grade 7 to HSC students in Mauritius.",
    subjects: "Maths · Add Maths · Accounting",
    phone: "+230 5947 3797",
    email: "adityaera22@mail.com",
    location: "Quartier-Militaire · Online",
    tutorName: "Mr. Aditya",
    supportText: "WhatsApp support within 24 hours",
  },
};

const homepageContent = ref(JSON.parse(JSON.stringify(defaultHomepageContent)));

const showcaseIndex = ref(0);
let showcaseTimer;
const showcaseSlot = ref(mauritiusFactSlot());
const rotatingImages = computed(() => homepageImages.value.filter(image => image.role !== 'daily_fact'));
const currentFact = ref(null);
let loadedFactSlot = null;
let loadingFact = false;
const factBackgrounds = ref(null);
const dailyFact = computed(() => {
  const fact = currentFact.value;
  if (!fact) return homepageImages.value.find(image => image.role === 'daily_fact') || null;
  if (!fact.factText || factBackgrounds.value === null) return fact;

  const background = chooseFactBackground(factBackgrounds.value, fact.theme, factBackgroundSeed(`${showcaseSlot.value}:${fact.factText}`));
  return { ...fact, src: background?.url || '' };
});

const showcaseEffects = ['reveal', 'dissolve', 'zoom', 'curtain'];
const showcaseEffect = computed(() => {
  const effect = route.query.photoEffect;
  return showcaseEffects.includes(effect) ? effect : 'zoom';
});

const showcaseLayouts = ['diagonal', 'bento', 'framed', 'layered', 'curved'];
const showcaseLayout = computed(() => {
  if (dailyFact.value) return 'diagonal';
  const layout = route.query.photoLayout;
  return showcaseLayouts.includes(layout) ? layout : 'diagonal';
});

const showcaseImages = computed(() => {
  const images = rotatingImages.value;
  if (dailyFact.value) {
    if (!images.length) return [dailyFact.value];
    return [images[showcaseIndex.value % images.length], dailyFact.value, images[(showcaseIndex.value + 1) % images.length]];
  }
  return Array.from({ length: Math.min(3, images.length) }, (_, index) =>
    images[(showcaseIndex.value + index) % images.length]
  );
});

function advancePhoto() {
  const count = rotatingImages.value.length;
  if (count > 1) {
    showcaseIndex.value = (showcaseIndex.value + 1) % count;
  }
}

const footerInitial = computed(() => {
  return homepageContent.value.footer.brandName?.trim()?.charAt(0)?.toUpperCase() || "A";
});

const courses = computed(() => {
  return (homepageContent.value.demo.videos || []).filter(video => video.video);
});

function mergeHomepageContent(content = {}) {
  const demo = {
    ...defaultHomepageContent.demo,
    ...(content.demo || {}),
  };

  return {
    demo: {
      ...demo,
      videos: Array.isArray(demo.videos) ? demo.videos : defaultHomepageContent.demo.videos,
    },
    footer: {
      ...defaultHomepageContent.footer,
      ...(content.footer || {}),
    },
  };
}

function openDemo(course) {
  selectedDemoVideo.value = null;
  isDemoPlaying.value = false;

  // force re-render cycle
  setTimeout(() => {
    selectedDemoVideo.value = course;
  }, 0);
}

function closeDemo() {
  selectedDemoVideo.value = null;
  isDemoPlaying.value = false;
}

function startDemoVideo() {
  isDemoPlaying.value = true;
}

const demoVideoUrl = computed(() => {
  if (!selectedDemoVideo.value?.video) return '';

  const separator = selectedDemoVideo.value.video.includes("?") ? "&" : "?";
  return `${selectedDemoVideo.value.video}${separator}autoplay=1&muted=0`;
});

function selectGrade(grade) {
  let $gradeId = grade.id;

  router.push({
    name: "package",
    params: { id: $gradeId }
  });
}

function hideBrokenImage(event) {
  event.target.style.display = "none";
}

async function refreshFact() {
  const slot = showcaseSlot.value;
  if (loadingFact || loadedFactSlot === slot) return;
  loadingFact = true;
  try {
    const { data } = await api.get('/homepage-facts/current');
    currentFact.value = data?.id ? { src: data.url, role: 'daily_fact', factText: data.fact_text, theme: data.theme || 'general' } : null;
    loadedFactSlot = slot;
  } catch (error) {
    console.error('Failed to load current daily fact:', error);
  } finally {
    loadingFact = false;
  }
}

onMounted(() => {
  refreshFact();
  showcaseTimer = window.setInterval(() => {
    showcaseSlot.value = mauritiusFactSlot();
    refreshFact();
    if (!document.hidden && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      advancePhoto();
    }
  }, 6500);
  cache.fetchAllMetadata();

  api.get("/homepage-content").then(({ data }) => {
    homepageContent.value = mergeHomepageContent(data);
  }).catch(error => {
    console.error("Failed to load homepage content:", error);
  });

  Promise.allSettled([api.get("/homepage-images"), api.get("/homepage-fact-backgrounds")]).then(([images, backgrounds]) => {
    if (images.status === 'fulfilled') {
      homepageImages.value = (images.value.data || [])
        .filter(image => image.active)
        .map(image => ({ src: image.url, alt: image.name, role: image.role || 'rotating', factText: image.fact_text || '', theme: imageFactTheme(image.name) }));
    } else {
      console.error("Failed to load homepage images:", images.reason);
    }
    if (backgrounds.status === 'fulfilled') {
      factBackgrounds.value = backgrounds.value.data || [];
    } else {
      console.error("Failed to load daily fact backgrounds:", backgrounds.reason);
    }
  });
});

onBeforeUnmount(() => window.clearInterval(showcaseTimer));

</script>

<style scoped>
.badge-dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: #818cf8;
  animation: blink 2s infinite;
}

@keyframes blink {

  0%,
  100% {
    opacity: 1
  }

  50% {
    opacity: 0.3
  }
}

/* ── Section label ── */
.section-label {
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--app-accent);
  letter-spacing: 0.12em;
  text-transform: uppercase;
  display: flex;
  align-items: center;
  gap: 8px;
}

.section-label::after {
  content: '';
  flex: 1;
  height: 1px;
  background: rgba(99, 102, 241, 0.2);
}

.learning-panel { margin-bottom: 2.5rem; }
.learning-panel.has-shortcuts { margin-bottom: 1.4rem; }
.has-shortcuts .section-primary { color: #a5b4fc; }

/* ── Course rows ── */
.course-row {
  display: flex;
  align-items: center;
  gap: 12px;
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.07);
  border-radius: 14px;
  padding: 12px 14px;
  cursor: pointer;
  transition: all 0.2s ease;
}

.course-row:hover {
  background: rgba(255, 255, 255, 0.06);
  border-color: rgba(99, 102, 241, 0.35);
  transform: translateX(3px);
}

.course-row.bg-indigo {
  background: rgba(99, 102, 241, 0.07);
}

.course-row.bg-green {
  background: rgba(16, 185, 129, 0.06);
}

.course-row.bg-pink {
  background: rgba(236, 72, 153, 0.06);
}

.course-row.bg-blue {
  background: rgba(59, 130, 246, 0.07);
}

.course-row.bg-purple {
  background: rgba(139, 92, 246, 0.07);
}

.course-row.bg-red {
  background: rgba(239, 68, 68, 0.06);
}

.course-row.bg-cyan {
  background: rgba(6, 182, 212, 0.06);
}

.course-row.bg-slate {
  background: rgba(148, 163, 184, 0.06);
}

.course-row--dashed {
  border-style: dashed;
  opacity: 0.6;
  cursor: default;
}

.course-row--dashed:hover {
  transform: none;
}

.course-dot {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 16px;
  flex-shrink: 0;
}

.cd-math {
  background: rgba(99, 102, 241, 0.15);
}

.cd-sci {
  background: rgba(16, 185, 129, 0.12);
}

.cd-pink {
  background: rgba(236, 72, 153, 0.12);
}

.cd-blue {
  background: rgba(59, 130, 246, 0.13);
}

.cd-purple {
  background: rgba(139, 92, 246, 0.14);
}

.cd-red {
  background: rgba(239, 68, 68, 0.13);
}

.cd-cyan {
  background: rgba(6, 182, 212, 0.13);
}

.cd-slate {
  background: rgba(148, 163, 184, 0.13);
}

.course-tag {
  flex-shrink: 0;
  background: rgba(99, 102, 241, 0.15);
  border: 1px solid rgba(99, 102, 241, 0.25);
  color: #a5b4fc;
  font-size: 0.62rem;
  font-weight: 600;
  padding: 3px 8px;
  border-radius: 999px;
  text-transform: uppercase;
  letter-spacing: 0.05em;
}

.course-tag.green {
  background: rgba(16, 185, 129, 0.12);
  border-color: rgba(16, 185, 129, 0.25);
  color: #6ee7b7;
}

.course-tag.pink {
  background: rgba(236, 72, 153, 0.12);
  border-color: rgba(236, 72, 153, 0.25);
  color: #f9a8d4;
}

.course-tag.blue {
  background: rgba(59, 130, 246, 0.13);
  border-color: rgba(59, 130, 246, 0.26);
  color: #93c5fd;
}

.course-tag.purple {
  background: rgba(139, 92, 246, 0.14);
  border-color: rgba(139, 92, 246, 0.28);
  color: #c4b5fd;
}

.course-tag.red {
  background: rgba(239, 68, 68, 0.13);
  border-color: rgba(239, 68, 68, 0.26);
  color: #fca5a5;
}

.course-tag.cyan {
  background: rgba(6, 182, 212, 0.13);
  border-color: rgba(6, 182, 212, 0.26);
  color: #67e8f9;
}

.course-tag.slate {
  background: rgba(148, 163, 184, 0.12);
  border-color: rgba(148, 163, 184, 0.24);
  color: #cbd5e1;
}

.course-tag--amber {
  background: rgba(245, 158, 11, 0.1);
  border-color: rgba(245, 158, 11, 0.2);
  color: #fcd34d;
}

/* Footer */
.site-footer {
  overflow: hidden;
  border-radius: 18px 18px 0 0;
  background: rgba(255, 255, 255, 0.035);
  border: 1px solid rgba(255, 255, 255, 0.07);
  border-bottom: 0;
  box-shadow: 0 -10px 32px rgba(0, 0, 0, 0.16);
  backdrop-filter: blur(16px);
}

.footer-main {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 28px;
  align-items: center;
  padding: 20px 22px;
}

.footer-brand {
  display: flex;
  gap: 12px;
  align-items: flex-start;
}

.footer-logo {
  flex: 0 0 auto;
  width: 42px;
  height: 42px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
  font-weight: 800;
  background: rgba(99, 102, 241, 0.16);
  border: 1px solid rgba(99, 102, 241, 0.35);
  color: #c7d2fe;
  box-shadow: 0 10px 24px rgba(99, 102, 241, 0.12);
}

.footer-title {
  margin: 0 0 6px;
  color: #fff;
  font-size: 0.95rem;
  font-weight: 800;
}

.footer-copy {
  max-width: 330px;
  margin: 0;
  color: rgba(203, 213, 225, 0.78);
  font-size: 0.75rem;
  line-height: 1.55;
}

.footer-meta {
  margin: 8px 0 0;
  color: #fcd34d;
  font-size: 0.7rem;
  font-weight: 700;
}

.footer-details {
  display: grid;
  grid-template-columns: repeat(3, auto);
  gap: 16px;
  align-items: center;
}

.footer-detail {
  min-width: 118px;
  padding-left: 16px;
  border-left: 1px solid rgba(99, 102, 241, 0.16);
}

.footer-detail span {
  display: block;
  margin-bottom: 4px;
  color: #818cf8;
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}

.footer-detail a,
.footer-detail p {
  display: block;
  margin: 0;
  color: rgba(203, 213, 225, 0.82);
  font-size: 0.73rem;
  line-height: 1.35;
  white-space: nowrap;
}

.footer-detail a {
  color: rgba(203, 213, 225, 0.9);
}

.footer-detail a:hover {
  color: #fcd34d;
}

.footer-bottom {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 22px;
  background: rgba(99, 102, 241, 0.06);
  border-top: 1px solid rgba(255, 255, 255, 0.07);
  color: var(--app-muted);
  font-size: 0.68rem;
}

.learning-wrapper {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 16px;
  align-items: stretch;
}

@media (max-width: 720px) {
  .learning-wrapper.has-shortcuts { grid-template-columns: minmax(0, 1fr); }
  .has-shortcuts .grade-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 6px; }
}

@media (min-width: 721px) {
  .learning-wrapper.has-shortcuts { grid-template-columns: minmax(17rem, 1fr) 1.55fr; }
  .has-shortcuts .grade-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}

.has-shortcuts .grade-grid { align-content: stretch; }
.has-shortcuts .learning-left { min-width: 0; }

/* shared panel feel */
.learning-left,
.learning-right {
  display: flex;
  flex-direction: column;
}

.learning-card {
  flex: 1;
  min-height: 120px;

  display: flex;
  align-items: center;

  padding: 16px;
  border-radius: 18px;

  background: var(--app-glass);
  border: 1px solid rgba(255, 255, 255, 0.08);

  backdrop-filter: blur(16px);
  -webkit-backdrop-filter: blur(16px);

  transition: all 0.25s ease;
}

.learning-card:hover {
  transform: translateY(-2px);
  border-color: rgba(99, 102, 241, 0.35);
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.25);
}

.learning-card-inner {
  display: flex;
  align-items: center;
  gap: 14px;
}

.learning-text .title {
  font-size: 0.8rem;
  font-weight: 700;
  color: #fff;
  margin: 0;
}

.learning-text .subtitle {
  font-size: 0.7rem;
  color: rgba(148, 163, 184, 0.9);
  margin: 0;
}

.learning-right {
  display: flex;
  flex-direction: column;
}

.grade-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 10px;

  flex: 1;
  align-content: start;
}

/* pills more “luxury soft” */
.grade-pill {
  min-height: 42px;
  border-radius: 16px;

  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.06);

  backdrop-filter: blur(14px);

  font-size: 0.72rem;
  font-weight: 600;
  color: #c7d2fe;

  display: flex;
  align-items: center;
  justify-content: center;

  transition: all 0.25s ease;
}


.grade-pill:hover {
  transform: translateY(-2px);
  background: rgba(99, 102, 241, 0.12);
  border-color: rgba(99, 102, 241, 0.3);
}

/* KEY: equal visual height alignment */
.learning-card,
.grade-grid {
  height: 100%;
}

.section-primary {
  color: #6366f1;
}

.section-secondary {
  color: #f59e0b;
}

.section-label.section-primary::after {
  background: rgba(99, 102, 241, 0.25);
}

.section-label.section-secondary::after {
  background: rgba(245, 158, 11, 0.25);
}

.video-placeholder {
  position: absolute;
  inset: 0;
  background: var(--app-panel);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
}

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

.video-modal {
  position: fixed;
  inset: 0;
  background: var(--app-overlay);
  z-index: 9999;

  display: flex;
  align-items: center;
  justify-content: center;

  padding: 20px;
}

.video-box {
  width: 100%;
  max-width: 850px;
  height: auto !important;
  border-radius: 14px;
  overflow: hidden;
  background: var(--app-panel) !important;

  box-shadow: 0 25px 60px rgba(0, 0, 0, 0.6);
}

.video-box:hover {
  transform: none;
}

.video-header {
  gap: 12px;
}

.video-title {
  flex: 1;
  min-width: 0;
  margin: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.close-btn {
  width: 38px;
  height: 38px;
  flex: 0 0 38px;
  border: 1px solid rgba(255, 255, 255, 0.14);
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.08);
  color: #e5e7eb;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: background 0.18s ease, border-color 0.18s ease, color 0.18s ease, transform 0.18s ease;
}

.close-btn:hover {
  background: rgba(239, 68, 68, 0.16);
  border-color: rgba(248, 113, 113, 0.45);
  color: #ffffff;
  transform: scale(1.04);
}

.close-btn:focus-visible {
  outline: 2px solid #93c5fd;
  outline-offset: 3px;
}

.close-icon {
  width: 20px;
  height: 20px;
  stroke-width: 2.25;
}

.video-container {
  position: relative;
  width: 100%;
  aspect-ratio: 16 / 9;
  background: var(--app-panel);
  overflow: hidden;
  line-height: 0;
}

@media (max-width: 768px) {
  .video-box {
    width: 95%;
    border-radius: 12px;
  }
}

.video-frame {
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  border: 0;
  display: block;
}


/* PHOTOS */
.hero-students {
  position: relative;
  height: 190px;
  border-radius: 18px;
  overflow: hidden;
  border: 1px solid #52627e;
  box-shadow: inset 0 0 0 1px var(--app-border),
    0 4px 15px rgba(0, 0, 0, 0.5);
  transform: translateZ(0);
}

.hero-track {
  --diagonal: 36px;
  display: flex;
  height: 100%;
  background: #52627e;
  overflow: hidden;
}

.hero-students--diagonal {
  border-color: transparent;
  box-shadow: none;
}

.hero-track--diagonal {
  background: transparent;
}

.hero-slide {
  position: relative;
  flex: 1 1 0;
  min-width: 0;
  overflow: hidden;
  background: #1e293b;
  isolation: isolate;
}

.hero-track--diagonal .hero-slide {
  margin-left: calc(5px - var(--diagonal));
  clip-path: polygon(var(--diagonal) 0, 100% 0, calc(100% - var(--diagonal)) 100%, 0 100%);
}

.hero-track--diagonal .hero-slide:first-child {
  margin-left: 0;
  clip-path: polygon(0 0, 100% 0, calc(100% - var(--diagonal)) 100%, 0 100%);
}

.hero-track--diagonal .hero-slide:last-child {
  clip-path: polygon(var(--diagonal) 0, 100% 0, 100% 100%, 0 100%);
}

.hero-track--diagonal .hero-slide:only-child {
  clip-path: none;
}

.hero-slide img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  filter: brightness(.91) saturate(.88);
}

/* Asymmetric photo grid */
.hero-track--bento {
  gap: 6px;
  padding: 6px;
  background: #172235;
}

.hero-track--bento.hero-track--3 {
  display: grid;
  grid-template-columns: 1.45fr 1fr;
  grid-template-rows: repeat(2, minmax(0, 1fr));
}

.hero-track--bento.hero-track--3 .hero-slide:first-child {
  grid-row: span 2;
}

.hero-track--bento .hero-slide {
  border: 1px solid #71829d66;
  border-radius: 11px;
}

/* Rounded, individually framed photos */
.hero-track--framed {
  align-items: center;
  gap: 9px;
  padding: 8px 10px;
  background: linear-gradient(135deg, #22334d, #111b2e);
}

.hero-track--framed .hero-slide {
  height: 91%;
  border: 1px solid #8a9eb66b;
  border-radius: 14px;
  box-shadow: 0 2px 4px #08101d80, 0 6px 12px #08101d45;
}

.hero-track--framed.hero-track--3 .hero-slide:nth-child(2) {
  flex-grow: 1.28;
  height: 100%;
}

/* Overlapping gallery with the middle photo in the foreground */
.hero-track--layered {
  align-items: center;
  justify-content: center;
  padding: 8px 16px;
  background: radial-gradient(ellipse at center, #354866, #111b2d 75%);
}

.hero-track--layered .hero-slide {
  height: 87%;
  border-radius: 14px;
  border: 1px solid #91a2bb80;
  box-shadow: 0 2px 3px #080f1b80, 0 9px 20px #080f1b70;
}

.hero-track--layered .hero-slide + .hero-slide {
  margin-left: clamp(-42px, -4vw, -18px);
}

.hero-track--layered .hero-slide:nth-child(2) {
  z-index: 2;
  height: 100%;
  flex-grow: 1.35;
}

/* Continuous photos separated by crisp rounded cutouts */
.hero-track--curved {
  --curve: 56px;
  background: #26354b;
}

.hero-track--curved .hero-slide {
  margin-left: calc(-1 * var(--curve));
  border-radius: 0 var(--curve) var(--curve) 0;
  border-right: 3px solid #71839e;
}

.hero-track--curved .hero-slide:first-child {
  margin-left: 0;
  z-index: 2;
}

.hero-track--curved .hero-slide:nth-child(2) {
  z-index: 1;
}

.hero-track--curved .hero-slide:last-child {
  border-radius: 0;
  border-right: 0;
}

.photo-reveal-enter-active,
.photo-curtain-enter-active {
  z-index: 1;
  transition: clip-path 850ms cubic-bezier(.22, 1, .36, 1) var(--reveal-delay);
}

.photo-reveal-enter-from {
  clip-path: polygon(0 0, 0 0, calc(-1 * var(--diagonal)) 100%, 0 100%);
}

.photo-reveal-enter-to {
  clip-path: polygon(0 0, calc(100% + var(--diagonal)) 0, 100% 100%, 0 100%);
}

.photo-curtain-enter-from {
  clip-path: inset(0 50% 0 50%);
}

.photo-curtain-enter-to {
  clip-path: inset(0);
}

.photo-dissolve-enter-active {
  z-index: 1;
  transition: opacity 850ms ease-in-out var(--reveal-delay);
}

.photo-dissolve-enter-from {
  opacity: 0;
}

.photo-zoom-enter-active {
  z-index: 1;
  transition: opacity 850ms ease var(--reveal-delay), transform 850ms cubic-bezier(.22, 1, .36, 1) var(--reveal-delay);
}

.photo-zoom-enter-from {
  opacity: 0;
  transform: scale(1.12);
}

.photo-reveal-leave-active,
.photo-dissolve-leave-active,
.photo-zoom-leave-active,
.photo-curtain-leave-active {
  transition: opacity 850ms step-end var(--reveal-delay);
}

.photo-reveal-leave-to,
.photo-dissolve-leave-to,
.photo-zoom-leave-to,
.photo-curtain-leave-to {
  opacity: 0;
}

.hero-overlay {
  position: absolute;
  left: 0;
  bottom: 0;
  z-index: 3;
  width: 100%;
  padding: 18px;
  background: linear-gradient(to top,
      rgba(0, 0, 0, 0.72) 0%,
      rgba(0, 0, 0, 0.34) 58%,
      transparent 100%);
  pointer-events: none;
}

.hero-students--diagonal .hero-overlay {
  background: transparent;
}

.hero-track--diagonal .hero-slide::after {
  content: '';
  position: absolute;
  inset: auto 0 0;
  height: 82px;
  z-index: 2;
  background: linear-gradient(to top, #000b, #0005 58%, transparent);
  pointer-events: none;
}

.hero-students--daily .hero-overlay {
  width: 33%;
}

.hero-students--daily-only .hero-overlay {
  display: none;
}

.hero-slide--daily {
  container-type: inline-size;
}

.hero-fact-caption {
  --fact-padding-end: calc(var(--diagonal) + 8px);
  --fact-padding-start: 22px;
}

.hero-title {
  color: #fff;
  font-weight: 700;
  font-size: 1rem;
}

.hero-sub {
  font-size: 0.75rem;
  color: #cbd5f5;
}

@media (max-width: 768px) {
  .hero-students {
    height: 160px;
  }

  .footer-main {
    grid-template-columns: 1fr;
  }

  .footer-main {
    gap: 16px;
    padding: 18px;
  }

  .footer-details {
    grid-template-columns: 1fr;
    gap: 10px;
  }

  .footer-detail {
    padding-left: 0;
    border-left: 0;
  }

  .footer-detail a,
  .footer-detail p {
    white-space: normal;
  }

  .footer-bottom {
    flex-direction: column;
    padding: 10px 18px;
  }

  .hero-track {
    --diagonal: 24px;
  }

  .hero-track--diagonal.hero-track--3 .hero-slide:nth-child(2) {
    clip-path: polygon(var(--diagonal) 0, 100% 0, 100% 100%, 0 100%);
  }

  .hero-track--diagonal.hero-track--3 .hero-slide:nth-child(3),
  .hero-track--curved.hero-track--3 .hero-slide:nth-child(3),
  .hero-track--framed.hero-track--3 .hero-slide:nth-child(3) {
    display: none;
  }

  .hero-students--daily .hero-overlay {
    width: 50%;
    padding: 10px 24px 12px 12px;
  }

  .hero-fact-caption {
    --fact-padding-end: 12px;
    --fact-padding-start: 18px;
  }

  .hero-track--curved {
    --curve: 38px;
  }

  .hero-track--curved.hero-track--3 .hero-slide:nth-child(2) {
    border-radius: 0;
    border-right: 0;
  }

  .hero-track--framed {
    gap: 6px;
    padding: 6px;
  }

  .hero-track--framed.hero-track--3 .hero-slide:nth-child(2) {
    flex-grow: 1;
    height: 91%;
  }

  .hero-track--layered {
    padding: 7px 9px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .photo-reveal-enter-active, .photo-reveal-leave-active,
  .photo-dissolve-enter-active, .photo-dissolve-leave-active,
  .photo-zoom-enter-active, .photo-zoom-leave-active,
  .photo-curtain-enter-active, .photo-curtain-leave-active {
    transition: none;
  }
}
</style>
