<template>
  <div v-if="embedded" :title="title" :loading="loading"><slot /></div>
  <section v-else class="main-layout-wrapper" :class="{ 'learning-background': ['dashboard', 'profile'].includes(route.name) }">
    <header class="smooth-header" :class="{ 'admin-header': auth.isAdmin }">
      <div class="header-inner">

        <div class="header-side-left">
          <transition name="fade">
            <button v-if="showBack" class="header-action-btn" type="button" aria-label="Go back" title="Back"
              @click="goBack">
              <ArrowLeftIcon class="h-icon" />
            </button>
          </transition>

          <nav v-if="auth.isLoggedIn" class="header-quick-nav" aria-label="Primary navigation">
            <router-link v-if="!['dashboard', 'home', 'tutorSpace'].includes(route.name)" :to="{ name: 'dashboard' }" class="header-nav-link"
              active-class="is-active" aria-label="Dashboard" title="Dashboard">
              <Squares2X2Icon class="h-icon" /><span>Dashboard</span>
            </router-link>
            <router-link v-if="route.name === 'dashboard'" :to="{ name: 'home' }" class="header-nav-link" aria-label="Home" title="Home">
              <HomeIcon class="h-icon" /><span>Home</span>
            </router-link>
            <div v-if="auth.isAdmin" class="student-access-control" :class="{ 'is-expanded': studentAccessVisible }">
              <button type="button" class="header-nav-link student-access-toggle" :aria-expanded="studentAccessVisible"
                :aria-label="studentAccessVisible ? 'Hide Student Access' : 'Show Student Access'"
                :title="studentAccessVisible ? 'Hide Student Access' : 'Show Student Access'" @click="toggleStudentAccess">
                <KeySolidIcon v-if="studentAccessVisible" class="h-icon" aria-hidden="true" />
                <KeyIcon v-else class="h-icon" aria-hidden="true" />
              </button>
              <Transition name="access-shortcut">
                <router-link v-if="studentAccessVisible" :to="{ name: 'studentAccess' }" class="header-nav-link student-access-link admin-access-link"
                  exact-active-class="is-active" aria-label="Student Access" title="Student Access">
                  <UserGroupIcon class="h-icon" aria-hidden="true" />
                </router-link>
              </Transition>
            </div>
            <router-link v-else-if="!auth.isStudent" :to="{ name: 'studentAccess' }" class="header-nav-link student-access-link"
              exact-active-class="is-active" aria-label="Student Access" title="Student Access">
              <KeyIcon class="h-icon" /><span>Student Access</span>
            </router-link>
          </nav>

        </div>

        <div class="header-center">
          <div class="logo-wrapper" @click="goHome">
            <img :src="logoUrl" class="main-logo mt-5" alt="Aditya Classes" />
            <div class="logo-glow"></div>
          </div>
        </div>

        <div class="header-side-right">
          <PwaInstallButton v-if="showPwaInstallButton" />

          <div v-if="auth.isAdmin || auth.isTutor" class="admin-toggle-bar mr-2 ">
            <button class="tutor-space-btn" type="button" aria-label="Tutor Space" title="Tutor Space" @click=enterAdmin>
              <AcademicCapIcon class="tutor-space-icon" aria-hidden="true" />
              <span>Tutor Space</span>
            </button>
          </div>

          <button v-if="auth.isLoggedIn" class="user-identity-chip" type="button" aria-label="Open my profile"
            title="My profile" @click="goProfile">

            <span class="initials">{{ userInitials }}</span>
            <div class="online-indicator"></div>
          </button>
          <slot name="actions" />
        </div>

      </div>
    </header>

    <div class="content-body px-4 py-5">
      <StudentTestPaperNotice />
      <div v-if="loading" class="loader-overlay">
        <Loader />
      </div>

      <div v-else class="fade-in">
        <h1 v-if="title && title !== 'Home'" class="page-main-title">{{ title }}</h1>
        <slot />
      </div>
    </div>
  </section>
</template>

<script setup>
import { AcademicCapIcon, ArrowLeftIcon, HomeIcon, KeyIcon, Squares2X2Icon, UserGroupIcon } from "@heroicons/vue/24/outline";
import { KeyIcon as KeySolidIcon } from "@heroicons/vue/24/solid";
import Loader from "./Loader.vue";
import PwaInstallButton from "./PwaInstallButton.vue";
import StudentTestPaperNotice from "./StudentTestPaperNotice.vue";
import { useRoute, useRouter } from "vue-router";
import { computed, ref, watch } from "vue";
import { useAuthStore } from "@/stores/auth";

const auth = useAuthStore();
const router = useRouter();
const route = useRoute();
const logoUrl = '/menu_logo.png';
const studentAccessVisible = ref(false);
const studentAccessPreference = computed(() => auth.isAdmin ? `student-access-visible:${auth.user.id}` : null);

watch(studentAccessPreference, key => {
  studentAccessVisible.value = Boolean(key && localStorage.getItem(key) === 'true');
}, { immediate: true });

function toggleStudentAccess() {
  if (!studentAccessPreference.value) return;
  studentAccessVisible.value = !studentAccessVisible.value;
  localStorage.setItem(studentAccessPreference.value, String(studentAccessVisible.value));
}

const props = defineProps({
  title: String,
  loading: Boolean,
  embedded: { type: Boolean, default: false },
  showBack: { type: Boolean, default: true }
});

const showPwaInstallButton = computed(() => props.title === 'Home' || route.name === 'dashboard');

const userInitials = computed(() => {
  if (!auth.user?.name) return '?';
  return auth.user.name
    .split(' ')
    .slice(0, 2)
    .map(n => n[0].toUpperCase())
    .join('');
});

function goBack() {
  const canGoBack = window.history.state?.back;
  canGoBack ? router.back() : router.replace({ name: 'home' });
}

function goHome() {
  router.push({ name: 'home' });
}

function goProfile() {
  router.push({ name: 'profile' });
}

function enterAdmin() {
  router.push({
    name: "tutorSpace"
  });
}

</script>

<style scoped>
.main-layout-wrapper {
  min-height: 100vh;
  background: transparent;
}

/* ── The Floating Header ── */
.smooth-header {
  overflow: visible !important;
  position: sticky;
  top: 0;
  z-index: 100;
  padding: 15px 10px;
  background: linear-gradient(to bottom,
      rgba(15, 23, 42, 0.9) 0%,
      rgba(15, 23, 42, 0.7) 60%,
      transparent 100%);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
}

.header-inner {
  max-width: 100%;
  margin: 0 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  align-items: center;
  height: 60px;
  position: relative;
  overflow: visible !important;
  padding: 0 5px;
}

/* ── The Floating Logo Spotlight ── */
.header-center {
  display: flex;
  justify-content: center;
  align-items: center;
  position: relative;
  /* We give it a small width so the browser renders the absolute child */
  width: 60px;
  height: 60px;
  overflow: visible !important;
  pointer-events: none;
}

.logo-wrapper {
  position: absolute;
  left: 50%;
  top: 50%;
  transform: translate(-50%, -50%);
  display: flex;
  justify-content: center;
  align-items: center;
  z-index: 50;
  pointer-events: all;
  /* ← Only the logo itself is clickable */
  width: 74px;
  height: 54px;
  cursor: pointer;
}

.main-logo {
  height: 120px;
  width: auto;
  transform: scale(2);
  transform-origin: center;
  min-width: 120px;
  object-fit: contain;
  filter: drop-shadow(0 10px 25px rgba(99, 102, 241, 0.6));
  opacity: 1 !important;
  visibility: visible !important;
  display: block;
  margin: 0;
  padding: 0;
  pointer-events: none;
}

.logo-glow {
  position: absolute;
  width: 200px;
  height: 120px;
  background: radial-gradient(circle at center,
      rgba(255, 255, 255, 0.08) 0%,
      rgba(79, 70, 229, 0.12) 40%,
      transparent 75%);
  filter: blur(35px);
  opacity: 0.7;
  z-index: -1;
  pointer-events: none;
}

/* ── Side Actions ── */
.header-action-btn {
  width: 42px;
  height: 42px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.05);
  border: 1px solid var(--app-border);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  padding: 0;
  transition: all 0.2s ease;
}

.header-action-btn:hover {
  background: rgba(79, 70, 229, 0.2);
  border-color: rgba(79, 70, 229, 0.4);
}

.h-icon {
  width: 20px;
  height: 20px;
  color: #fff;
}

.header-side-right {
  display: flex;
  justify-content: flex-end;
  align-items: center;
  padding-right: 5px;
  gap: 12px;
  min-width: 0;
}

.header-side-left {
  display: flex;
  justify-content: flex-start;
  /* Aligns content to the start */
  align-items: center;
  gap: 8px;
  min-width: 0;
  padding-left: 5px;
  /* Adjust this to 0 if you want it touching the edge */
}

.header-quick-nav {
  align-items: center;
  display: flex;
  gap: 6px;
}

.header-nav-link {
  align-items: center;
  background: rgba(255, 255, 255, 0.045);
  border: 1px solid rgba(255, 255, 255, 0.09);
  border-radius: 12px;
  color: rgba(226, 232, 240, 0.78);
  display: flex;
  font-size: 0.72rem;
  font-weight: 750;
  gap: 0.38rem;
  min-height: 40px;
  padding: 0 0.7rem;
  transition: background 0.18s ease, border-color 0.18s ease, color 0.18s ease, transform 0.18s ease;
}

.header-nav-link:hover,
.header-nav-link:focus-visible,
.header-nav-link.is-active {
  background: rgba(79, 70, 229, 0.2);
  border-color: rgba(129, 140, 248, 0.38);
  color: #fff;
  outline: none;
}

.student-access-link {
  background: rgba(20, 184, 166, 0.16);
  border-color: rgba(94, 234, 212, 0.3);
  color: #ccfbf1;
  white-space: nowrap;
}

.student-access-control {
  display: inline-flex;
  align-items: center;
  flex-shrink: 0;
  gap: 2px;
  background-color: #222a37;
  background-image: linear-gradient(115deg, transparent 32%, rgba(203, 213, 225, 0.13) 50%, transparent 68%);
  background-size: 230% 100%;
  border: 1px solid rgba(148, 163, 184, 0.28);
  border-radius: 13px;
  padding: 2px;
  box-shadow: inset 0 1px 0 rgba(226, 232, 240, 0.07);
  transition: background-color 0.35s ease, border-color 0.35s ease, box-shadow 0.35s ease;
  animation: student-access-sheen 5s ease-in-out infinite alternate;
}

.student-access-control.is-expanded {
  background-color: #3b2a17;
  background-image: linear-gradient(115deg, transparent 28%, rgba(251, 191, 36, 0.23) 50%, transparent 72%);
  border-color: rgba(251, 191, 36, 0.48);
  box-shadow: inset 0 1px 0 rgba(253, 230, 138, 0.14), 0 0 14px rgba(245, 158, 11, 0.15);
}

@keyframes student-access-sheen {
  0%, 12% { background-position: 100% 50%; }
  88%, 100% { background-position: 0% 50%; }
}

@keyframes student-access-key-reveal {
  from { transform: scale(0.82) rotate(-12deg); opacity: 0.55; }
  to { transform: scale(1) rotate(0deg); opacity: 1; }
}

.student-access-toggle {
  justify-content: center;
  width: 36px;
  padding: 0;
  border-color: transparent;
  background: transparent;
  cursor: pointer;
}

.student-access-toggle .h-icon {
  color: #94a3b8;
  transition: color 0.35s ease;
  animation: student-access-key-reveal 0.35s cubic-bezier(0.2, 0.8, 0.2, 1) both;
}
.is-expanded .student-access-toggle .h-icon { color: #fbbf24; }
.admin-access-link {
  justify-content: center;
  width: 36px;
  max-width: 36px;
  padding: 0;
  border-color: transparent;
  background: transparent;
  overflow: hidden;
}
.admin-access-link .h-icon { color: #fef3c7; }

.student-access-control .header-nav-link:hover,
.student-access-control .header-nav-link:focus-visible,
.student-access-control .header-nav-link.is-active {
  background: rgba(148, 163, 184, 0.15);
  border-color: rgba(148, 163, 184, 0.4);
}

.student-access-control.is-expanded .header-nav-link:hover,
.student-access-control.is-expanded .header-nav-link:focus-visible,
.student-access-control.is-expanded .header-nav-link.is-active {
  background: rgba(245, 158, 11, 0.22);
  border-color: rgba(251, 191, 36, 0.5);
  color: #fef3c7;
}

.access-shortcut-enter-active,
.access-shortcut-leave-active { transition: opacity 0.28s ease, max-width 0.28s cubic-bezier(0.2, 0.8, 0.2, 1), padding 0.28s ease; }
.access-shortcut-enter-from,
.access-shortcut-leave-to { opacity: 0; max-width: 0; padding-inline: 0 !important; }

@media (prefers-reduced-motion: reduce) {
  .student-access-control, .student-access-toggle .h-icon,
  .access-shortcut-enter-active, .access-shortcut-leave-active { transition: none; }
  .student-access-control, .student-access-toggle .h-icon { animation: none; }
}

.header-nav-link:hover,
.header-nav-link:focus-visible {
  transform: translateY(-1px);
}

.header-nav-link .h-icon {
  flex: 0 0 auto;
  height: 18px;
  width: 18px;
}

.user-identity-chip {
  width: 40px;
  height: 40px;
  border-radius: 50%;
  /* Circle looks more modern for user avatars */
  background: linear-gradient(135deg, #4f46e5, #818cf8);
  display: flex;
  align-items: center;
  justify-content: center;
  position: relative;
  border: 2px solid var(--app-border);
  cursor: pointer;
  padding: 0;
  transition: border-color 0.18s ease, transform 0.18s ease;
}

.user-identity-chip:hover,
.user-identity-chip:focus-visible {
  border-color: rgba(255, 255, 255, 0.42);
  outline: none;
  transform: translateY(-1px);
}

.initials {
  font-size: 13px;
  font-weight: 800;
  color: #fff;
  letter-spacing: -0.5px;
}

.online-indicator {
  position: absolute;
  bottom: 1px;
  right: 0px;
  width: 10px;
  height: 10px;
  background: #10b981;
  border: 2px solid #0f172a;
  border-radius: 50%;
}

/* ── Content Area ── */
.page-main-title {
  background: var(--app-header);
  border: 1px solid var(--app-border);
  border-radius: var(--app-radius);
  box-shadow: var(--app-shadow);
  padding: clamp(1.15rem, 3vw, 2.25rem);
  font-size: clamp(1.5rem, 4vw, 2.4rem);
  font-weight: 800;
  color: var(--app-text);
  margin-bottom: 1.5rem;
  text-align: left;
  overflow-wrap: anywhere;
}

/* Loader centering */
.loader-overlay {
  display: flex;
  justify-content: center;
  align-items: center;
  min-height: 200px;
}

/* ── Mobile Adjustment ── */
@media (max-width: 768px) {

  .main-logo {
    height: 80px;
    /* ← Smaller base size on mobile */
    transform: scale(1.5);
    /* ← Less aggressive scaling */
  }

  .logo-wrapper {
    width: 58px;
    height: 46px;
  }

  .logo-glow {
    width: 150px;
    /* ← Adjust glow to match smaller logo */
    height: 90px;
  }

  .header-inner {
    padding: 0 2px;
    /* Even tighter for mobile screens */
  }

  .header-side-left {
    gap: 5px;
    padding-left: 2px;
  }

  .header-action-btn,
  .header-nav-link {
    border-radius: 11px;
    height: 36px;
    min-height: 36px;
    width: 36px;
  }

  .header-nav-link {
    justify-content: center;
    padding: 0;
  }

  .header-nav-link span {
    display: none;
  }

  .header-quick-nav {
    gap: 5px;
  }

  /* Reduce gap between right side items */
  .header-side-right {
    gap: 6px;
  }

  /* Make the user chip slightly smaller on mobile */
  .user-identity-chip {
    width: 36px;
    height: 36px;
  }

  .initials {
    font-size: 12px;
  }
}

.tutor-space-btn {
  padding: 0.5rem 0.75rem !important;
  font-size: 0.75rem !important;
  min-width: 70px;
  white-space: nowrap;
  background: #f59e0b !important;
  border-radius: 40px !important;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
  color: #451a03;
  font-weight: 700;
  border: 1px solid #f59e0b;
  transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.tutor-space-btn:hover,
.tutor-space-btn:focus {
  background: #d97706 !important;
  border-color: #d97706;
  color: #2f1202;
}

.tutor-space-icon { display: none; }

@media (max-width: 480px) {
  .smooth-header {
    padding-inline: 6px;
  }

  .header-inner {
    padding: 0;
  }

  .header-center {
    width: clamp(60px, 21vw, 90px);
  }

  .main-logo {
    width: clamp(80px, 27vw, 108px);
    min-width: 0;
    max-width: none;
    height: auto;
    flex-shrink: 0;
    margin-top: 0 !important;
  }

  .logo-wrapper {
    width: 100%;
    height: 52px;
  }

  .header-side-left,
  .header-side-right {
    gap: 4px;
    padding-inline: 0;
  }

  .header-quick-nav { gap: 4px; }

  .admin-toggle-bar { margin-right: 0 !important; }

  .tutor-space-btn {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    min-width: 0;
    padding: 0 !important;
  }

  .tutor-space-btn span { display: none; }

  .tutor-space-icon { display: block; width: 20px; height: 20px; }

  :deep(.pwa-install-nav-btn) {
    width: 36px;
    height: 36px;
    padding: 0;
    justify-content: center;
  }

  .header-action-btn,
  .header-nav-link,
  .user-identity-chip {
    flex-shrink: 0;
  }

  @media (max-width: 319px) {
    .smooth-header { padding-inline: 4px; }
    .header-center { width: clamp(56px, 20vw, 64px); }

    .header-action-btn,
    .header-nav-link,
    .user-identity-chip,
    .tutor-space-btn,
    :deep(.pwa-install-nav-btn) {
      width: 32px;
      height: 32px;
      min-height: 32px;
    }

    .header-side-left,
    .header-side-right,
    .header-quick-nav { gap: 2px; }
  }
}

@media (max-width: 279px) {
  .header-inner {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    height: auto;
    row-gap: 14px;
  }

  .header-center { grid-column: 1 / -1; grid-row: 1; justify-self: center; }
  .header-side-left { grid-column: 1; grid-row: 2; flex-wrap: wrap; }
  .header-side-right { grid-column: 2; grid-row: 2; flex-wrap: wrap; }
}

@media (max-width: 900px) {
  .admin-header .header-inner { height: auto; min-height: 60px; }
  .admin-header .header-side-left { flex-wrap: wrap; min-width: 0; }
  .admin-header .header-quick-nav { display: contents; }
  .admin-header .header-nav-link span,
  .admin-header .tutor-space-btn span { display: none; }
  .admin-header .header-nav-link,
  .admin-header .tutor-space-btn {
    display: flex;
    justify-content: center;
    align-items: center;
    flex-shrink: 0;
    width: 36px;
    height: 36px;
    min-width: 0;
    min-height: 36px;
    padding: 0 !important;
  }
  .admin-header .tutor-space-icon { display: block; width: 20px; height: 20px; }
  .admin-header .admin-toggle-bar { margin-right: 0 !important; }
  .admin-header .header-side-right { gap: 4px; flex-wrap: wrap; }
  .admin-header .student-access-control { padding: 0; }
}

@media (max-width: 319px) {
  .admin-header .header-nav-link,
  .admin-header .tutor-space-btn { width: 32px; height: 32px; min-height: 32px; }
}
</style>
