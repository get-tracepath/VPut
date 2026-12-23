// Keep the choice per account. Coordinates only live on the chat page.
const user = document.body.dataset.locationUser;
const key = "vput.ai.geolocation." + user;

function remember(choice) {
    try { localStorage.setItem(key, choice); } catch { /* Storage may be disabled. */ }
}

async function start() {
    if (!user || !navigator.geolocation) return {};
    let choice;
    try { choice = localStorage.getItem(key); } catch { /* Use browser permission. */ }
    if (choice === "city") return {};
    const chat = document.body.dataset.page === "ra.ai";
    if (choice && !chat) return {};

    let permission;
    try { permission = (await navigator.permissions.query({name: "geolocation"})).state; }
    catch { /* Some browsers only support getCurrentPosition. */ }
    if (permission === "denied" || (permission === "prompt" && choice)) return {};
    if (!choice) remember("asked");
    return new Promise(resolve => {
        navigator.geolocation.getCurrentPosition(({coords}) => {
            remember("allow");
            resolve(chat ? {
                lat: +coords.latitude.toFixed(2),
                lon: +coords.longitude.toFixed(2),
            } : {});
        }, () => resolve({}), {timeout: 6000, maximumAge: 300000});
    });
}

export const locationReady = start().catch(() => ({}));
