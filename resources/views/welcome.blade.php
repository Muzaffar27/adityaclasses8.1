<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f172a">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Aditya Classes">
    <title>Aditya Classes - Online School Learning</title>

    <link rel="icon" type="image/png" href="/logo.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/pwa-icons/apple-touch-icon.png">
    <link rel="manifest" href="/manifest.webmanifest">

    @isset($initialGrades)
        <script>window.__ADITYA_INITIAL_GRADES = {{ Illuminate\Support\Js::from($initialGrades) }};</script>
    @endisset
    @vite(['resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('css/select-controls.css') }}?v=1">
</head>

<body>
    <style>
        body { margin: 0; background: #0f172a; color: #fff; font-family: Arial, sans-serif; }
        #boot-status { position: fixed; inset: 0; z-index: 9999; background: #0f172a; min-height: 100svh; display: grid; place-content: center; justify-items: center; gap: 14px; padding: 24px; box-sizing: border-box; text-align: center; }
        #boot-status img { width: 65px; height: 65px; object-fit: contain; }
        #boot-status p { margin: 0; color: #cbd5e1; font-size: 14px; max-width: 300px; line-height: 1.5; }
        #boot-status button { background: #a5b4fc; border: 0; border-radius: 10px; color: #172036; font: inherit; font-weight: 700; padding: 12px 22px; }
        #boot-status button[hidden] { display: none; }
        #boot-status + #app { visibility: hidden; }
        .boot-spinner { width: 24px; height: 24px; border: 3px solid #ffffff26; border-top-color: #a5b4fc; border-radius: 50%; animation: boot-spin .9s linear infinite; }
        .boot-spinner[hidden] { display: none; }
        @keyframes boot-spin { to { transform: rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .boot-spinner { animation: none; } }
    </style>
    <div id="boot-status" role="status" aria-live="polite">
        <img src="/logo.png" alt="Aditya Classes">
        <span class="boot-spinner" aria-hidden="true"></span>
        <p>Opening your classroom...</p>
        <button type="button" hidden>Try again</button>
    </div>
    <div id="app"></div>
    <noscript><p>Enable JavaScript to open Aditya Classes.</p></noscript>
    <script>
        (function () {
            function displayMode() {
                if (window.matchMedia && window.matchMedia("(display-mode: standalone)").matches) {
                    return "standalone";
                }

                if (window.navigator.standalone === true) {
                    return "ios-standalone";
                }

                return "browser";
            }

            function reportBootIssue(type, message) {
                try {
                    var moduleScript = document.querySelector('script[type="module"]');
                    var buildAsset = moduleScript ? moduleScript.src : "";
                    var buildAssetOrigin = buildAsset ? new URL(buildAsset, window.location.href).origin : "";
                    var payload = JSON.stringify({
                        type: type,
                        message: message,
                        url: window.location.href,
                        userAgent: window.navigator.userAgent,
                        displayMode: displayMode(),
                        serviceWorker: {
                            supported: "serviceWorker" in navigator,
                            controlled: Boolean(navigator.serviceWorker && navigator.serviceWorker.controller)
                        },
                        buildAsset: buildAsset,
                        assetOriginMismatch: Boolean(buildAssetOrigin && buildAssetOrigin !== window.location.origin)
                    });

                    if (navigator.sendBeacon) {
                        navigator.sendBeacon("/api/client-error", new Blob([payload], { type: "application/json" }));
                        return;
                    }

                    fetch("/api/client-error", {
                        method: "POST",
                        headers: { "Content-Type": "application/json" },
                        body: payload,
                        keepalive: true
                    }).catch(function () {});
                } catch (error) {
                    console.error("Boot issue reporting failed:", error);
                }
            }

            var status = document.getElementById("boot-status");
            var message = status.querySelector("p");
            var spinner = status.querySelector(".boot-spinner");
            var retryButton = status.querySelector("button");
            var retryUrl = new URL(window.location.href);
            var retried = retryUrl.searchParams.has("__boot_retry");
            retryUrl.searchParams.delete("__boot_retry");
            if (retried) history.replaceState(history.state, "", retryUrl.href);
            var ready = false;
            var recovering = false;
            var failed = false;
            var workerUpdate = Promise.resolve();

            // Update even when the application bundle cannot load.
            if ("serviceWorker" in navigator) {
                workerUpdate = navigator.serviceWorker.register("/sw.js", { updateViaCache: "none" })
                    .then(function (registration) {
                        return registration.update().catch(function () {});
                    }).catch(function () {});
            }

            function showFailure() {
                failed = true;
                spinner.hidden = true;
                retryButton.hidden = false;
                message.textContent = navigator.onLine
                    ? "The app could not open. Tap Try again to reconnect."
                    : "You are offline. Reconnect to the internet and we will try again.";
            }

            function recover() {
                if (ready || recovering) return;
                if (!navigator.onLine) { showFailure(); return; }
                recovering = true;
                retried = true;
                retryButton.hidden = true;
                spinner.hidden = false;
                message.textContent = "Reconnecting...";
                // Bound the service worker check. A failed update must never prevent retry.
                Promise.race([workerUpdate, new Promise(function (resolve) {
                    setTimeout(resolve, 2000);
                })]).then(function () {
                    if (ready) return;
                    var url = new URL(window.location.href);
                    url.searchParams.set("__boot_retry", String(Date.now()));
                    window.location.replace(url.href);
                    setTimeout(function () {
                        if (!ready) { recovering = false; showFailure(); }
                    }, 12000);
                });
            }

            function fail(reason) {
                if (ready || recovering || failed) return;
                reportBootIssue("boot-failed", reason);
                if (!retried && navigator.onLine) recover();
                else showFailure();
            }

            var watchdog = setTimeout(function () {
                fail("Initial route did not become ready within 25 seconds");
            }, 25000);

            window.__ADITYA_BOOT_READY = function () {
                ready = true;
                clearTimeout(watchdog);
                status.remove();
                navigator.serviceWorker?.controller?.postMessage({ type: "BOOT_READY" });
            };
            window.__ADITYA_BOOT_FAILURE = fail;
            retryButton.addEventListener("click", recover);
            window.addEventListener("online", function () {
                if (failed) recover();
            });
            window.addEventListener("error", function (event) {
                var target = event.target;
                if (target && target.tagName === "SCRIPT" && target.type === "module") {
                    fail("Application module could not load");
                }
            }, true);
            window.addEventListener("vite:preloadError", function () {
                fail("Application dependency could not load");
            });
        })();
    </script>
</body>

</html>
