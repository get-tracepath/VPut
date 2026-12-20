if ("serviceWorker" in navigator && window.isSecureContext) {
    navigator.serviceWorker.register("/vput-sw.js").catch(() => {});
}
