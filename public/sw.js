const CACHE_VERSION = "aditya-classes-v14-20261204";
const APP_SHELL_CACHE = `${CACHE_VERSION}-shell`;
const RUNTIME_CACHE = `${CACHE_VERSION}-runtime`;

const APP_SHELL_URLS = [
    "/manifest.webmanifest",
    "/logo.png",
    "/menu_logo.png",
    "/pwa-icons/mobile-icon-192.png",
    "/pwa-icons/mobile-icon-512.png",
    "/pwa-icons/mobile-maskable-512.png",
    "/pwa-icons/apple-touch-icon.png",
    "/pwa-screenshots/wide.png",
    "/favicon.ico",
];

self.addEventListener("install", (event) => {
    event.waitUntil(
        caches
            .open(APP_SHELL_CACHE)
            .then((cache) => cache.addAll(APP_SHELL_URLS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener("activate", (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((cacheNames) =>
                Promise.all(
                    cacheNames
                        .filter((cacheName) => !cacheName.startsWith(CACHE_VERSION))
                        .map((cacheName) => caches.delete(cacheName))
                )
            )
            .then(async () => {
                const cache = await caches.open(RUNTIME_CACHE);
                const requests = await cache.keys();
                await Promise.all(requests
                    .filter((request) => isPrivateApiPath(new URL(request.url).pathname))
                    .map((request) => cache.delete(request)));
            })
            .then(() => self.clients.claim())
    );
});

self.addEventListener("message", (event) => {
    if (event.data?.type === "SKIP_WAITING") {
        self.skipWaiting();
    }
});

function isPrivateApiPath(pathname) {
    return pathname === "/api/me"
        || /^\/api\/(?:admin\/)?announcement\/?$/.test(pathname)
        || pathname === "/api/getStudents"
        || /^\/api\/(?:lessons|myCourses|lesson-progress|lesson-access|package-access|classroom-access|admin\/lessons)(?:\/|$)/.test(pathname)
        || /^\/api\/admin\/generation-report(?:\/|$)/.test(pathname)
        || pathname === "/api/student/dashboard"
        || /^\/api\/whatsapp\/weekly-preview(?:\/|$)/.test(pathname)
        || /^\/api\/admin\/registrations(?:\/|$)/.test(pathname)
        || /^\/api\/admin\/automatic-test-papers(?:\/|$)/.test(pathname)
        || /^\/api\/admin\/tutor-groups(?:\/|$)/.test(pathname)
        || /^\/api\/admin\/account-roles(?:\/|$)/.test(pathname)
        || /^\/api\/admin\/question-answer-keys(?:\/|$)/.test(pathname)
        || /^\/api\/admin\/question-(?:reviews|corrections)(?:\/|$)/.test(pathname)
        || /^\/api\/(?:admin\/)?test-papers(?:\/|$)/.test(pathname);
}

self.addEventListener("fetch", (event) => {
    const { request } = event;

    if (request.method !== "GET") {
        return;
    }

    const url = new URL(request.url);

    // Staff review, registrations and saved papers/diagrams contain private data.
    // Never fall back to a cached response, including after a user signs out.
    if (url.origin === self.location.origin && isPrivateApiPath(url.pathname)) {
        event.respondWith(fetch(request, { cache: "no-store" }));
        return;
    }

    if (request.mode === "navigate") {
        event.respondWith(networkFirst(request, "/"));
        return;
    }

    if (url.origin === self.location.origin && url.pathname.startsWith("/api/")) {
        event.respondWith(networkFirst(request));
        return;
    }

    if (url.origin === self.location.origin) {
        event.respondWith(staleWhileRevalidate(request));
    }
});

async function networkFirst(request, fallbackUrl = null) {
    try {
        const response = await fetch(request, { cache: "no-store" });
        const cache = await caches.open(RUNTIME_CACHE);
        if (response.ok) {
            cache.put(request, response.clone());
        }
        return response;
    } catch (error) {
        const cachedResponse = await caches.match(request);

        if (cachedResponse) {
            return cachedResponse;
        }

        if (fallbackUrl) {
            return caches.match(fallbackUrl);
        }

        throw error;
    }
}

async function staleWhileRevalidate(request) {
    const cache = await caches.open(RUNTIME_CACHE);
    const cachedResponse = await cache.match(request);

    // Chrome can send cache-only requests when restoring/inspecting a page.
    // A cold HTTP cache must not prevent the worker from fetching it online.
    const fetchPromise = fetch(request, request.cache === "only-if-cached" ? { cache: "no-store" } : undefined)
        .then((networkResponse) => {
            if (networkResponse.ok) {
                cache.put(request, networkResponse.clone());
            }
            return networkResponse;
        })
        .catch(() => cachedResponse);

    return cachedResponse || fetchPromise;
}
