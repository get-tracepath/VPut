// Network-only navigation; never cache account, messages, routes or external API data.
self.addEventListener("install", (event) => {
    event.waitUntil(self.skipWaiting());
});
self.addEventListener("activate", (event) => {
    event.waitUntil(self.clients.claim());
});
self.addEventListener("fetch", (event) => {
    if (event.request.mode !== "navigate" || new URL(event.request.url).origin !== self.location.origin) return;
    event.respondWith(fetch(event.request).catch(() => new Response(
        "<!doctype html><html lang=ru><meta charset=utf-8><title>VPut — нет связи</title><h1>Нет подключения к интернету</h1><p>Проверьте соединение и обновите страницу.</p></html>",
        {status: 503, headers: {"Content-Type": "text/html; charset=utf-8", "Cache-Control": "no-store"}}
    )));
});
