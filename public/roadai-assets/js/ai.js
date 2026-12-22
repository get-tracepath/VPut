import { $, root, post } from "./app.js";
const field = $("#ask input"),
    messages = $("#messages"),
    send = $("#ask button");
function say(text, me = false) {
    const el = document.createElement("div");
    el.className = "bubble" + (me ? " me" : "");
    el.textContent = text;
    messages.append(el);
    messages.scrollTop = messages.scrollHeight;
    return el;
}
async function reveal(el, text) {
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {el.textContent=text;return;}
    const chars=Array.from(text), start=performance.now();
    el.textContent="";
    await new Promise(resolve=>{
        function frame(now) {
            const follow=messages.scrollHeight-messages.scrollTop-messages.clientHeight<80;
            const count=Math.min(chars.length,Math.floor((now-start)*Math.max(0.18,chars.length/12000))+1);
            el.textContent=chars.slice(0,count).join("");
            if(follow)messages.scrollTop=messages.scrollHeight;
            if(count<chars.length)requestAnimationFrame(frame);else resolve();
        }
        requestAnimationFrame(frame);
    });
}
function addRoute(points) {
    sessionStorage.setItem("roadAI.points", JSON.stringify(points));
    location.assign(root + "?ai=1");
}
document.querySelectorAll("[data-ai-points]").forEach(btn => {
    btn.onclick = () => addRoute(JSON.parse(btn.dataset.aiPoints));
});
function chooseAlternative(name) {
    if (send.disabled) return;
    field.value = "Расскажи подробнее про альтернативный маршрут: " + name;
    field.focus();
}
messages.addEventListener("click", e => { const btn = e.target.closest("[data-ai-alternative]"); if (btn) chooseAlternative(btn.dataset.aiAlternative); });
function showAlternatives(root, alternatives) {
    if (!Array.isArray(alternatives) || !alternatives.length) return;
    const group = document.createElement("div"); group.className = "aiAlternatives";
    const title = document.createElement("strong"); title.textContent = "Другие варианты"; group.append(title);
    for (const alternative of alternatives) {
        const btn = document.createElement("button"); btn.type="button"; btn.className="soft aiAlternative"; btn.dataset.aiAlternative=alternative.destination;
        const name = document.createElement("strong"), reason = document.createElement("small"); name.textContent=alternative.destination; reason.textContent=alternative.reason; btn.append(name, reason); group.append(btn);
    }
    root.append(group);
}
document.querySelectorAll(".hints button").forEach(
    (btn) =>
        (btn.onclick = () => {
            field.value = btn.textContent;
            field.focus();
        }),
);
messages.scrollTop = messages.scrollHeight;
$("#ask").onsubmit = async (e) => {
    e.preventDefault();
    const prompt = field.value.trim();
    if (!prompt || send.disabled) return;
    say(prompt, true);
    field.value = "";
    send.disabled = true;
    $("#clearChat").disabled = true;
    const wait = say("Печатаю…");
    try {
        await locationPending;
        const data = await post("ai", {
            prompt,
            weather: $("#useWeather").checked,
            ...locationPoint,
        });
        await reveal(wait, String(data.answer || ""));
        if (data.failure) {
            const retry = document.createElement("button");
            retry.textContent = "Повторить запрос";
            retry.onclick = () => {
                if (!send.disabled && !field.value) {
                    field.value = prompt;
                    retry.remove();
                    $("#ask").requestSubmit();
                } else field.focus();
            };
            wait.append(document.createElement("br"), retry);
        }
        if (data.points?.length >= 2 || data.routeDraft?.length >= 2) {
            const route = data.points?.length >= 2 ? data.points : data.routeDraft;
            const draft = data.points?.length < 2;
            const label = document.createElement("p");
            label.textContent = route.map((p) => p.name || "Выберите место назначения").join(" → ");
            const btn = document.createElement("button");
            btn.textContent = draft ? "+ Добавить маршрут (уточнить точку)" : "+ Добавить маршрут";
            btn.type = "button";
            btn.onclick = () => addRoute(route);
            wait.append(label, btn);
        }
        showAlternatives(wait, data.alternatives);
    } catch (err) {
        wait.textContent =
            "Не удалось отправить сообщение. Проверь подключение или повтори через минуту.";
        if (!field.value) field.value = prompt;
    } finally {
        send.disabled = false;
        $("#clearChat").disabled = false;
        messages.scrollTop = messages.scrollHeight;
    }
};

let locationPoint = {};
let locationRevision = 0;
let locationPending = Promise.resolve(), finishLocation = () => {};
const locate = $("#locate"),
    skip = $("#skipLocation"),
    help = $("#locationHelp"),
    originState = $("#originState"),
    cityText = originState.textContent,
    consentKey = "vput.ai.geolocation." + locate.dataset.user;
function consent(value) {
    try {
        if (value) localStorage.setItem(consentKey, value);
        return localStorage.getItem(consentKey);
    } catch { return null; }
}
function useCity() {
    consent("city");
    locationRevision++;
    finishLocation();
    locationPoint = {};
    originState.textContent = cityText;
    help.textContent = "Используем город анкеты. Геолокацию можно включить позже.";
    locate.disabled = false;
    locate.textContent = "Разрешить геолокацию";
    skip.hidden = true;
}
skip.onclick = useCity;
function requestLocation() {
    finishLocation();
    const current = ++locationRevision;
    locationPending = new Promise(resolve => { finishLocation = resolve; });
    const finish = finishLocation;
    const failed = () => {
        finish();
        if (current !== locationRevision) return;
        consent("city");
        locate.disabled = false;
        originState.textContent = "Геолокация недоступна · " + cityText;
        help.textContent = "Можете продолжить с городом анкеты или повторить запрос.";
    };
    if (!navigator.geolocation) return failed();
    locate.disabled = true;
    skip.hidden = false;
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            finish();
            if (current !== locationRevision) return;
            consent("allow");
            locate.disabled = false;
            locationPoint = {
                lat: +coords.latitude.toFixed(2),
                lon: +coords.longitude.toFixed(2),
            };
            originState.textContent = "Старт · ваше местоположение";
            help.textContent = "Геолокация включена. Координаты обновляются при входе на страницу.";
            locate.textContent = "Отключить геолокацию";
            skip.hidden = true;
        },
        failed,
        { timeout: 8000, maximumAge: 300000 },
    );
}
locate.onclick = () => locationPoint.lat != null ? useCity() : requestLocation();
if (consent() === "allow") requestLocation();
else if (consent() === "city") useCity();
