import { locationReady } from "./location.js";
import { $, root, post } from "./app.js";
const field = $("#ask input"),
    messages = $("#messages"),
    send = $("#ask button");
$('#dayPlan').onsubmit=e=>{
    e.preventDefault();
    const d=Object.fromEntries(new FormData(e.target));
    field.value='Составь автомобильный маршрут '+d.direction+' на '+d.days+' дн., нас '+d.people+' чел., общий бюджет '+d.budget+' ₽. За рулём до '+d.hours+' ч в день. Распиши дни, остановки, ночлег, достопримечательности и примерные расходы. Укажи, если времени или бюджета мало. Предложи точки для карты.';
    e.target.closest('details').open=false;
    field.focus();
};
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
        // A browser permission prompt can stay open indefinitely.
        const locationPoint = await Promise.race([
            locationReady, new Promise(resolve => setTimeout(() => resolve({}), 1500)),
        ]);
        const data = await post("ai", {
            prompt,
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
            if(!draft) {
                const rides=document.createElement('a');
                rides.className='btn soft';
                rides.href=root+'/drivers?'+new URLSearchParams({from:route[0].name,to:route.at(-1).name});
                rides.textContent='Найти поездку';
                wait.append(rides);
            }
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

locationReady.then(point => {
    if (point.lat != null) $("#originState").textContent = "Старт · ваше местоположение";
});

