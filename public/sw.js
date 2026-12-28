const CACHE_VERSION = "aditya-classes-v15-20261224";
const APP_SHELL_CACHE = `${CACHE_VERSION}-shell`;
const RUNTIME_CACHE = `${CACHE_VERSION}-runtime`;
const recoveryClients = new Map();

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
                        .filter((cacheName) => cacheName.startsWith("aditya-classes-") && !cacheName.startsWith(CACHE_VERSION))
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
    if (event.data?.type === "BOOT_READY") recoveryClients.delete(event.source?.id);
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
        if (url.searchParams.has("__boot_retry") && event.resultingClientId) {
            recoveryClients.set(event.resultingClientId, Date.now() + 60000);
        }
        event.respondWith(navigate(request));
        return;
    }

    if (url.origin === self.location.origin && url.pathname.startsWith("/api/")) {
        event.respondWith(networkFirst(request));
        return;
    }

    if (url.origin === self.location.origin && /^\/build\/.*\.(?:js|css)$/.test(url.pathname)) {
        const now = Date.now();
        for (const [client, expires] of recoveryClients) {
            if (expires <= now) recoveryClients.delete(client);
        }
        event.respondWith(buildAsset(request, recoveryClients.has(event.clientId)));
        return;
    }

    if (url.origin === self.location.origin) {
        event.respondWith(staleWhileRevalidate(request));
    }
});

// Bound a stalled document request and always offer a usable offline response.
async function navigate(request) {
    const url = new URL(request.url);
    const retry = url.searchParams.has("__boot_retry");
    url.searchParams.delete("__boot_retry");
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 10000);
    try {
        const response = await fetch(request, { cache: "no-store", signal: controller.signal });
        if (response.ok) {
            try {
                const cache = await caches.open(RUNTIME_CACHE);
                await cache.put(url.href, response.clone());
            } catch { /* Serve the page even if the cache is full. */ }
            return response;
        }
        if (response.status < 500) return response;
    } catch { /* Try the saved shell if available. */ }
    finally { clearTimeout(timeout); }

    if (!retry) {
        try {
            const cached = await caches.match(url.href) || await caches.match("/");
            if (cached) return cached;
        } catch { /* Continue to the self-contained retry page. */ }
    }

    return new Response(`<!doctype html><html lang="en"><meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Aditya Classes</title>
        <style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#0f172a;color:#fff;font:16px Arial,sans-serif;text-align:center}main{padding:24px}p{color:#cbd5e1}button{border:0;border-radius:10px;padding:12px 24px;background:#a5b4fc;color:#172036;font:inherit;font-weight:bold}</style>
        <main><h1>Connection unavailable</h1><p>Reconnect to the internet and try again.</p><button onclick="location.reload()">Try again</button></main>
        <script>addEventListener("online",()=>location.reload())</script></html>`, {
        status: 503, headers: { "Content-Type": "text/html; charset=utf-8", "Cache-Control": "no-store" },
    });
}

// Hashed JS and CSS are immutable. Never cache an HTML fallback as a build file.
async function buildAsset(request, retry = false) {
    const valid = response => response?.ok && (new URL(request.url).pathname.endsWith(".css")
        ? /text\/css/i.test(response.headers.get("Content-Type") || "")
        : /javascript|ecmascript/i.test(response.headers.get("Content-Type") || ""));
    let cache;
    try {
        cache = await caches.open(RUNTIME_CACHE);
        if (!retry) {
            const cached = await cache.match(request);
            if (valid(cached)) return cached;
        }
    } catch { /* A cache failure should not block an asset request. */ }
    const response = await fetch(request, { cache: "no-store" });
    if (valid(response)) {
        try { await cache?.put(request, response.clone()); } catch { /* Serve it anyway. */ }
        return response;
    }
    return new Response("", { status: 503 });
}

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
