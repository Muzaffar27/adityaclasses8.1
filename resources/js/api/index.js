import axios from "axios";
import { useLoaderStore } from "@/stores/loader"; // Use the @ alias for safety
import router from "../router";
import { useAuthStore } from "../stores/auth";

const api = axios.create({
    baseURL: window.location.origin + "/api",
    timeout: 12000,
});
let nameConfirmationRedirect;

// ── REQUEST INTERCEPTOR ─────────────────────────
api.interceptors.request.use(
    (config) => {
        // 1. Grab the store instance
        const loader = useLoaderStore();

        // 2. Trigger the loading animation
        if (!config.background) loader.start();

        const token = localStorage.getItem("auth_token");
        if (token) {
            config.headers["X-Auth-Token"] = token;
        }
        return config;
    },
    (error) => {
        // Stop loader if the request itself fails to even send
        const loader = useLoaderStore();
        if (!error.config?.background) loader.stop();
        return Promise.reject(error);
    }
);

// ── RESPONSE INTERCEPTOR ────────────────────────
api.interceptors.response.use(
    (response) => {
        // 3. Stop the loading animation on success
        const loader = useLoaderStore();
        if (!response.config.background) loader.stop();
        return response;
    },
    (error) => {
        // 4. Stop the loading animation on error (404, 500, etc.)
        const loader = useLoaderStore();
        if (!error.config?.background) loader.stop();

        const token = error.config?.headers?.["X-Auth-Token"];
        if (error.response?.status === 401 && token && token === localStorage.getItem("auth_token")
            && !["/me", "/logout"].includes(error.config.url)) {
            // Confirm the current session independently before discarding a saved login.
            const auth = useAuthStore();
            auth.fetchUser().then(() => {
                // The public Store keeps the selection and handles sign-in at checkout.
                if (!auth.isLoggedIn && !localStorage.getItem("auth_token")
                    && !["package", "login", "register"].includes(router.currentRoute.value.name)) {
                    return router.replace({ name: "login" });
                }
            }).catch(() => {});
        }
        if (error.response?.data?.code === "account_name_required" && !nameConfirmationRedirect) {
            const auth = useAuthStore();
            nameConfirmationRedirect = auth.fetchUser().then(() => {
                if (!auth.isLoggedIn) return;
                auth.user.requires_name_confirmation = true;
                return router.replace({ name: "profile" });
            }).catch(() => {}).finally(() => { nameConfirmationRedirect = undefined; });
        }

        return Promise.reject(error);
    }
);

export default api;
