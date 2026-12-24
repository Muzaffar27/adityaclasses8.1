import { createRouter, createWebHistory } from "vue-router";
import { useAuthStore } from "../stores/auth";
import SubjectPage from "../components/SubjectPage.vue";
import RegisterPage from "../components/auth/RegisterPage.vue";
import LoginPage from "../components/auth/LoginPage.vue";
import HomePage from "../components/HomePage.vue";
import GradePage from "../components/GradePage.vue";
import LessonPage from "../components/LessonPage.vue";
import AccessRequestPage from "../components/AccessRequestPage.vue";

import lessonList from "../components/Lesson/LessonList.vue";
import LessonManagePage from "../components/Lesson/LessonManagePage.vue";

const routes = [
    { path: '/test-papers', name: 'testPapers', component: () => import('../components/TestPapersPage.vue'), meta: { requiresAuth: true } },
    { path: '/test-papers/practice', name: 'topicPractice', component: () => import('../components/TopicPracticePage.vue'), meta: { requiresAuth: true } },
    { path: '/test-papers/demo', name: 'testPaperDemo', component: () => import('../components/TestPaperDemo.vue'), meta: { requiresAuth: true } },
    { path: '/test-papers/:paper', name: 'testPaper', component: () => import('../components/TestPapersPage.vue'), meta: { requiresAuth: true } },
    {
        path: "/home",
        alias: "/",
        name: "home",
        component: HomePage,
    },
    {
        path: "/register",
        name: "register",
        component: RegisterPage,
        meta: { guestOnly: true },
    },
    {
        path: "/login",
        name: "login",
        component: LoginPage,
        meta: { guestOnly: true },
    },
    {
        path: "/dashboard",
        name: "dashboard",
        component: () => import("../components/Dashboard.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/lessonList/:grade_id/:subject_id",
        name: "lessonList",
        component: lessonList,
        meta: { requiresAuth: true },
    },
    {
        path: "/lessons/create",
        name: "lessonCreate",
        component: () => import("../components/Lesson/LessonEditForm.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/lessonManagement",
        name: "lessonManagement",
        component: LessonManagePage,
        meta: { requiresAuth: true },
    },
    {
        path: "/myCourses",
        name: "myCourses",
        component: () => import("../components/MyCourse.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/students",
        name: "studentManagement",
        component: () => import("../components/StudentManagement.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/profile",
        name: "profile",
        component: () => import("../components/Profile.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/package/:id",
        name: "package",
        component: () => import("../components/PackagePage.vue"),
    },
    {
        path: "/createPackage",
        name: "createPackage",
        component: () => import("../components/PackageBuilder.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/tutorSpace",
        name: "tutorSpace",
        component: () => import("../components/TutorSpace.vue"),
        meta: { requiresAuth: true, requiresStaff: true },
    },
    {
        path: "/registrations",
        name: "registrations",
        component: () => import("../components/tutor/RegistrationPage.vue"),
        meta: { requiresAuth: true, requiresStaff: true },
    },
    {
        path: "/question-review",
        name: "questionReview",
        component: () => import("../components/tutor/QuestionReviewPage.vue"),
        meta: { requiresAuth: true, requiresStaff: true },
    },
    {
        path: "/subject",
        name: "subject",
        component: SubjectPage,
    },
    {
        path: "/grade/:id",
        name: "grade",
        component: GradePage,
    },
    {
        path: "/lessons/:subjectId/:gradeId",
        name: "lesson",
        component: LessonPage,
        meta: { requiresAuth: true },
    },
    {
        path: "/student-access",
        name: "studentAccess",
        component: () => import("../components/StudentAccessPage.vue"),
        meta: { requiresAuth: true },
    },
    {
        path: "/request-access",
        name: "request-access",
        component: AccessRequestPage,
        meta: { requiresAuth: true, requiresStaff: true },
    },
    {
        path: "/:catchAll(.*)",
        redirect: "/",
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach(async (to) => {
    const auth = useAuthStore();

    // Only fetch if main.js hasn't already done it
    if (auth.isInitialLoading && localStorage.getItem("auth_token")) {
        await auth.fetchUser();
    }

    // 🚫 Block protected routes if not logged in
    if (to.meta.requiresAuth && !auth.isLoggedIn) {
        return { name: "login" };
    }
    if (to.meta.requiresStaff && !auth.isTutor && !auth.isAdmin) return { name: 'dashboard' };
    const tool = {
        registrations: 'registrations', questionReview: 'questionReview', 'request-access': 'access',
        studentManagement: 'students', createPackage: 'packageList',
        lessonList: 'lessons', lessonCreate: 'lessons', lessonManagement: 'lessons',
    }[to.name];
    if (tool && !auth.canUseTool(tool)) return { name: auth.isTutor ? 'tutorSpace' : 'dashboard' };

    if (auth.requiresNameConfirmation && to.name !== 'profile') {
        return { name: 'profile' };
    }

    // 🚫 Prevent logged-in users from going to login/register
    if (
        auth.isStudent &&
        auth.user?.student_profile?.must_change_password &&
        to.name !== "profile"
    ) {
        return { name: "profile" };
    }

    if (to.meta.guestOnly && auth.isLoggedIn) {
        return { name: auth.isStudent ? "dashboard" : "home" };
    }

    if (to.path === "/" && auth.isStudent) {
        return { name: "dashboard", replace: true };
    }
});

export default router;
