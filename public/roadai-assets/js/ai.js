import { locationReady } from "./location.js?v=3";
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
function showRides(parent, data) {
    const group = document.createElement('div');
    group.className = 'aiResults';
    const money = n => (n/100).toLocaleString('ru-RU',{minimumFractionDigits:2})+' ₽';
    for (const ride of data.rides) {
        const card = document.createElement('a');
        card.className = 'aiRide';
        card.href = ride.url;
        const line = (tag, text) => {
            const row = document.createElement(tag);
            row.textContent = text;
            card.append(row);
        };
        line('strong', ride.route);
        line('span', ride.when+' · свободно мест '+ride.free);
        line('span', ride.driver+' · '+ride.vehicle);
        line('strong', 'Доля группы ('+ride.seats+' чел.) ≈ '+money(ride.total)+' →');
        if (!ride.tollKnown) line('small', 'Платные участки не учтены');
        group.append(card);
    }
    const all = document.createElement('a');
    all.className='btn soft';
    all.href=data.searchUrl;
    all.textContent=data.rides.length ? 'Все поездки по фильтрам' : 'Изменить фильтры или подписаться';
    group.append(all);
    parent.append(group);
}
async function reveal(el, text) {
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {el.textContent=text;return;}
    const chars=Array.from(text), start=performance.now();
    el.textContent="";
    await new Promise(resolve=>{
        function frame(now) {
            const follow=messages.scrollHeight-messages.scrollTop-messages.clientHeight<80;
            const count=Math.min(chars.length,Math.floor((now-start)*Math.max(0.65,chars.length/1200))+1);
            el.textContent=chars.slice(0,count).join("");
            if(follow)messages.scrollTop=messages.scrollHeight;
            if(count<chars.length)requestAnimationFrame(frame);else resolve();
        }
        requestAnimationFrame(frame);
    });
}
function addRoute(points, settings = {}) {
    sessionStorage.setItem("roadAI.settings", JSON.stringify(settings));
    sessionStorage.setItem("roadAI.points", JSON.stringify(points));
    const query = new URLSearchParams({ai:'1'});
    if (Number.isInteger(settings.vehicle)) query.set('vehicle', settings.vehicle);
    location.assign(root + "?" + query);
}
document.querySelectorAll("[data-ai-points]").forEach(btn => {
    btn.onclick = () => addRoute(JSON.parse(btn.dataset.aiPoints), JSON.parse(btn.dataset.settings || "{}"));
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
            btn.onclick = () => addRoute(route, data.settings);
            wait.append(label, btn);
            if(!draft) {
                const rides=document.createElement('a');
                rides.className='btn soft';
                rides.href=root+'/drivers?'+new URLSearchParams({from:route[0].name,to:route.at(-1).name});
                rides.textContent='Найти поездку';
                wait.append(rides);
            }
        }
        if (data.searchUrl) showRides(wait, data);
        showAlternatives(wait, data.alternatives);
        if (data.rides?.length) {
            requestAnimationFrame(() => { messages.scrollTop += wait.getBoundingClientRect().top - messages.getBoundingClientRect().top - 8; });
        }
    } catch (err) {
        wait.textContent =
            err.status === 429 ? 'Слишком много сообщений. Повторите через '+err.retryAfter+' сек.' :
            [401,419].includes(err.status) ? 'Сессия истекла. Обновите страницу и войдите снова.' :
            'Не удалось отправить сообщение. Проверьте подключение и повторите попытку.' ;
        if (!field.value) field.value = prompt;
    } finally {
        send.disabled = false;
        $("#clearChat").disabled = false;
        messages.scrollTop = messages.scrollHeight;
    }
};
