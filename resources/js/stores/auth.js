import { defineStore } from "pinia";
import { ref, computed } from "vue";
import api from "../api";

export const useAuthStore = defineStore("auth", () => {
    // ── State ─────────────────────────────────────────────────────────────────
    const user = ref(null);
    const isInitialLoading = ref(true);

    // ── Getters ───────────────────────────────────────────────────────────────
    const isLoggedIn = computed(() => !!user.value);
    const isStudent = computed(() => user.value?.role === "student");
    const isTutor = computed(() => user.value?.role === "tutor");
    const isAdmin = computed(() => user.value?.role === "admin");
    function canUseTool(key) {
        if (isAdmin.value) return true;
        if (!isTutor.value || ['adminPanel', 'liveMonitor'].includes(key)) return false;
        return user.value.tutor_tools == null || user.value.tutor_tools.includes(key);
    }
    const requiresNameConfirmation = computed(() => user.value?.requires_name_confirmation
        ?? (Object.hasOwn(user.value ?? {}, "first_name") && (!user.value.first_name || !user.value.last_name)));

    // ── Actions ───────────────────────────────────────────────────────────────
    let fetching;
    function fetchUser() {
        // App bootstrap and the initial navigation guard can request the same profile together.
        const token = localStorage.getItem("auth_token");
        if (fetching?.token === token) return fetching.promise;
        const promise = loadUser().finally(() => {
            if (fetching?.promise === promise) fetching = null;
        });
        fetching = {token, promise};
        return promise;
    }
    async function loadUser() {
        const token = localStorage.getItem("auth_token");

        if (!token) {
            user.value = null;
            isInitialLoading.value = false;
            return;
        }

        try {
            const { data } = await api.get("/me");
            if (token !== localStorage.getItem("auth_token")) return;
            if (!data?.user?.id) throw new Error("Unable to verify saved session");
            user.value = data.user;
        } catch (err) {
            if (token !== localStorage.getItem("auth_token")) return;
            const status = err.response?.status;
            console.error("fetchUser failed:", status, err.response?.data);
            window.reportAdityaClientError?.("fetch-user-failed", err, {
                status,
                code: err.code,
            });

            // Only wipe token if explicitly unauthorized
            if (status === 401 && err.response?.data?.message === "Unauthenticated.") {
                localStorage.removeItem("auth_token");
                user.value = null;
                return;
            }
            // Let startup recovery retry when the saved session could not be verified.
            if (!user.value) throw err;
        } finally {
            if (!localStorage.getItem("auth_token") || user.value) isInitialLoading.value = false;
        }
    }

    async function register(payload) {
        // await api.get("/sanctum/csrf-cookie");
        const { data } = await api.post("/register", payload);
        user.value = data.user;
        localStorage.setItem("auth_token", data.token);
    }

    async function login(payload) {
        // await api.get("/sanctum/csrf-cookie");
        const { data } = await api.post("/login", payload);
        user.value = data.user;
        localStorage.setItem("auth_token", data.token); // save token
    }

    async function logout() {
        try {
            // Optional: only call API if token exists
            if (localStorage.getItem("auth_token")) {
                await api.post("/logout");
            }
        } catch (err) {
            console.error("Logout API failed, clearing local state anyway.");
        } finally {
            // CRITICAL: Clear local state FIRST before any redirects
            user.value = null;
            localStorage.removeItem("auth_token");
        }
    }

    return {
        user,
        isLoggedIn,
        isInitialLoading,
        isStudent,
        isTutor,
        isAdmin,
        canUseTool,
        requiresNameConfirmation,
        fetchUser,
        register,
        login,
        logout,
    };
});
