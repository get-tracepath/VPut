import { begin, navigating } from "./activity.js";
import { locationReady } from "./location.js";
const $ = (id) => document.getElementById(id);
const { ask, clear, plan, drivers, locationUser } = document.body.dataset;
let chats = JSON.parse($("state").dataset.chats);
const field = $("chatInput"),
    form = field.form,
    submit = form.querySelector("[type=submit]");
let current = Object.keys(chats)[0] || "main",
    busy = false,
    route;
const selection = 'vput.ai.thread.' + locationUser;
try {
    const saved = sessionStorage.getItem(selection);
    if (saved && Object.hasOwn(chats, saved)) current = saved;
} catch {}
let turns = chats[current] || [];
const preferences = ["optWeather", "optFreeRoads", "opt2gis"];
for (const id of preferences) {
    const key = "vput.ai." + locationUser + "." + id;
    try {
        const saved = localStorage.getItem(key);
        if (saved !== null) $(id).checked = saved === "1";
    } catch {}
    $(id).onchange = () => {
        try {
            localStorage.setItem(key, Number($(id).checked));
        } catch {}
    };
}
function escapeHtml(text) {
    const node = document.createElement("span");
    node.textContent = text;
    return node.innerHTML;
}
function historyList() {
    const rows = Object.entries(chats)
        .map(
            ([id, list]) => `
 <div class="group flex items-center gap-2 px-3 py-2 rounded-2xl ${current === id ? "bg-brand-light text-brand-dark font-semibold" : "text-slate-700 hover:bg-slate-100"}">
 <button data-select="${id}" class="min-w-0 flex-1 text-left"><div class="text-[13px] truncate">${escapeHtml(list[0].question)}</div>
 <div class="text-[10px] text-slate-500 truncate">${escapeHtml(list.at(-1).answer)}</div></button>
 <button data-remove="${id}" title="Удалить диалог" class="w-7 h-7 rounded-lg hover:bg-red-50 text-slate-400 hover:text-red-500"><i class="fa-solid fa-xmark"></i></button></div>`,
        )
        .join("");
    for (const mode of ["Mobile", "Desktop"])
        $("historyList" + mode).innerHTML =
            rows ||
            '<p class="px-2 text-xs text-slate-500">Здесь появятся ваши диалоги</p>';
}
function select(id) {
    current = id;
    try { sessionStorage.setItem(selection, id); } catch {}
    turns = chats[id] || [];
    field.value = "";
    autoGrow(field);
    closeMobileDrawer();
    historyList();
    render();
}
function points(m) {
    return m.points?.length >= 2 ? m.points : m.routeDraft || [];
}
// Same photo atlas and order as the landing page.
function thumbnail(name) {
    const cities = ["екатеринбург","санкт-петербург","уфа","сочи","казань","москва"];
    const i = cities.findIndex(city => name?.toLowerCase().split(",")[0].trim() === city);
    if (i < 0) return '<div class="aiLandscape" aria-hidden="true"></div>';
    return '<div class="aiPhoto" role="img" aria-label="'+cities[i]+'" style="background-position:'+i%2*100+'% '+Math.floor(i/2)*50+'%"></div>';
}
function cards(m, idx) {
    const path = points(m);
    const list = [];
    if (path.length >= 2)
        list.push({
            name: path.at(-1).name,
            reason: path.map((p) => p.name).join(" → "),
            path,
        });
    for (const a of m.alternatives || [])
        list.push({ name: a.destination, reason: a.reason });
    return list.length
        ? `<div class="aiCards grid gap-3 pt-2 ${list.length > 1 ? "sm:grid-cols-2" : ""} ${list.length >= 3 ? "xl:grid-cols-3" : ""}">${list
              .map(
                  (c, i) => `
 <section class="rounded-[18px] bg-[#f4f7f5] border hairline-border overflow-hidden flex flex-col">
 ${thumbnail(c.name)}
 <div class="p-3 text-slate-900">
 <div class="text-[11px]">${c.path ? (m.points?.length >= 2 ? "Маршрут" : "Черновик · уточнить точку") : "Другой вариант"}</div>
 <strong class="text-sm">${escapeHtml(c.name)}</strong></div>
 <p class="flex-1 p-3 text-xs text-slate-600">${escapeHtml(c.reason)}</p>
 <div class="flex gap-2 p-3 pt-0 text-[11px] font-semibold">
 <button class="flex-1 py-2 rounded-xl bg-brand text-white hover:bg-brand-hover" data-turn="${idx}" data-card="${i}">${c.path ? "В планировщик" : "Построить маршрут"}</button>
 <button class="px-2 rounded-xl bg-white border hairline-border" data-detail="${idx}" data-card="${i}">Детали</button></div></section>`,
              )
              .join("")}</div>`
        : "";
}
function render(typing = false) {
    const messages = turns.flatMap((t) => [
        { role: "user", text: t.question },
        { ...t, text: t.answer },
    ]);
    if (!messages.length) messages.push({ text: $("state").textContent });
    $("messagesContainer").innerHTML = messages
        .map((m, idx) => {
            const turn = Math.floor(idx / 2);
            const fresh = typing && idx === messages.length - 1;
            if (m.text === undefined) return "";
            if (m.role === "user") {
                return `
            <div class="flex justify-end msg-anim">
              <div class="max-w-[85%] sm:max-w-[72%] bg-brand text-white px-4 py-3 rounded-[20px] rounded-br-md text-[15px] leading-relaxed shadow-sm">
                ${escapeHtml(m.text)}
              </div>
            </div>
          `;
            }
            return `
          <div class="flex items-start gap-3 msg-anim">
            <div class="w-8 h-8 rounded-full bg-slate-900 text-emerald-400 flex items-center justify-center shrink-0 mt-0.5 shadow-sm">
              <i class="fa-solid fa-wand-magic-sparkles text-xs"></i>
            </div>
            <div class="flex-1 min-w-0 space-y-2">
              <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white border hairline-border text-[10px] font-semibold text-slate-500">
                <span class="w-1.5 h-1.5 rounded-full bg-brand"></span>
                ${escapeHtml(m.source || "RoadAI")}
              </div>
              <div class="aiAnswerBox bg-white border hairline-border rounded-[22px] rounded-tl-md p-4 sm:p-5 space-y-3 text-[15px] leading-relaxed text-slate-800">
                <p class="aiAnswer whitespace-pre-wrap">${fresh ? "" : escapeHtml(m.text)}</p>
                ${fresh ? '<button type="button" class="aiSkip">Показать сразу</button><template>' : ""}
                ${cards(m, turn)}
                ${points(m).length >= 2 ? `<a class="block text-sm font-semibold text-brand" href="${drivers}?${new URLSearchParams({ from: points(m)[0].name, to: points(m).at(-1).name })}">Найти поездку по маршруту →</a>` : ""}
                <div class="flex items-center gap-2 pt-2 border-t border-slate-100 text-xs text-slate-400">
                  <button type="button" data-react="up" data-index="${turn}" class="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center transition ${m.reaction === "up" ? "text-brand bg-brand-light" : ""}" title="Нравится">
                    <i class="fa-regular fa-thumbs-up"></i>
                  </button>
                  <button type="button" data-react="down" data-index="${turn}" class="w-7 h-7 rounded-lg hover:bg-slate-100 flex items-center justify-center transition ${m.reaction === "down" ? "text-red-500 bg-red-50" : ""}" title="Не нравится">
                    <i class="fa-regular fa-thumbs-down"></i>
                  </button>
                  <button type="button" data-copy="${turn}" class="inline-flex items-center gap-1 px-2 py-1 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition font-medium" title="Копировать ответ">
                    <i class="fa-regular fa-copy text-[11px]"></i> Копировать
                  </button>
                </div>
                ${fresh ? "</template>" : ""}
              </div>
            </div>
          </div>
        `;
        })
        .join("");

    if (!typing) scrollToBottom();
}

// The API validates the whole itinerary. Reveal only the newest answer in chunks.
async function revealAnswer(text) {
    const wrap = $("messagesContainer");
    const scroll = $("chatScroll");
    const follow = () => scroll.scrollHeight - scroll.clientHeight - scroll.scrollTop < 50;
    const wasAtEnd = follow();
    wrap.setAttribute("aria-busy", "true");
    render(true);
    const last = wrap.lastElementChild;
    const paragraph = last.querySelector(".aiAnswer");
    const skip = last.querySelector(".aiSkip");
    const extras = last.querySelector("template");
    const letters = Intl.Segmenter
        ? Array.from(new Intl.Segmenter("ru").segment(text), part => part.segment)
        : Array.from(text);
    const duration = Math.min(8000, Math.max(550, letters.length * 22));
    paragraph.classList.add("isTyping");
    if (wasAtEnd) scroll.scrollTop = scroll.scrollHeight;
    await new Promise(resolve => {
        let written = 0, timer;
        const start = performance.now();
        function update(complete = false) {
            clearTimeout(timer);
            const end = complete ? letters.length : Math.min(letters.length,
                Math.ceil(letters.length * (performance.now() - start) / duration));
            const stick = follow();
            if (end > written) paragraph.append(letters.slice(written, end).join(""));
            written = end;
            if (stick) scroll.scrollTop = scroll.scrollHeight;
            if (written === letters.length) resolve();
            else timer = setTimeout(update, 38);
        }
        skip.onclick = event => {
            event.stopPropagation();
            update(true);
        };
        update();
    });
    const stick = follow();
    paragraph.normalize();
    paragraph.classList.remove("isTyping");
    skip.remove();
    last.classList.add("aiFresh");
    extras.replaceWith(extras.content);
    wrap.removeAttribute("aria-busy");
    if (stick) {
        scroll.scrollTop += Math.min(scroll.scrollHeight - scroll.clientHeight - scroll.scrollTop,
            Math.max(0, last.getBoundingClientRect().top - scroll.getBoundingClientRect().top - 12));
    }
}

function scrollToBottom() {
    const el = document.getElementById("chatScroll");
    el.scrollTo({ top: el.scrollHeight, behavior: "smooth" });
}
function showToast(msg) {
    const el = document.getElementById("toast");
    el.textContent = msg;
    el.classList.remove("hidden");
    clearTimeout(window.__toastT);
    window.__toastT = setTimeout(() => el.classList.add("hidden"), 2200);
}
function openMobileDrawer() {
    document.getElementById("mobileDrawer").classList.remove("hidden");
}
function closeMobileDrawer() {
    document.getElementById("mobileDrawer").classList.add("hidden");
}

function toggleSettingsAccordion() {
    const acc = document.getElementById("settingsAcc");
    const chev = document.getElementById("accChevron");
    const open = acc.classList.toggle("open");
    chev.style.transform = open ? "rotate(90deg)" : "rotate(0deg)";
}

function autoGrow(el) {
    el.style.height = "auto";
    el.style.height = Math.min(el.scrollHeight, 128) + "px";
}

function appendThinking() {
    const wrap = document.getElementById("messagesContainer");
    const node = document.createElement("div");
    node.id = "thinkingRow";
    node.className = "flex items-start gap-3 msg-anim";
    node.innerHTML = `
        <div class="w-8 h-8 rounded-full bg-slate-900 text-emerald-400 flex items-center justify-center shrink-0 mt-0.5 shadow-sm">
          <i class="fa-solid fa-wand-magic-sparkles text-xs"></i>
        </div>
        <div class="bg-white border hairline-border rounded-[20px] rounded-tl-md px-4 py-3 inline-flex items-center gap-2 text-sm text-slate-500">
          <span role="status">Думаю…</span>
          <span class="w-1.5 h-1.5 rounded-full bg-brand dot-1"></span>
          <span class="w-1.5 h-1.5 rounded-full bg-brand dot-2"></span>
          <span class="w-1.5 h-1.5 rounded-full bg-brand dot-3"></span>
        </div>
      `;
    wrap.appendChild(node);
    scrollToBottom();
}

async function post(url, data) {
    const result = await fetch(url, {
        method: "POST",
        headers: {
            "X-CSRF-TOKEN": document.querySelector("meta[name=csrf-token]")
                .content,
            Accept: "application/json",
            "Content-Type": "application/json",
        },
        body: JSON.stringify(data),
        signal: AbortSignal.timeout(90000),
    });
    if (result.status === 422) {
        const problem = await result.json().catch(() => null);
        throw new Error(problem?.message || "Проверьте текст вопроса.");
    }
    if (!result.ok)
        throw new Error(
            {
                401: "Войдите заново",
                419: "Обновите страницу",
                429: "Слишком часто. Подождите минуту.",
            }[result.status] || "Не удалось получить ответ Алисы. Повторите запрос через минуту.",
        );
    return result.status === 204 ? null : result.json();
}
function lock(value) {
    busy = value;
    submit.disabled = value;
    field.readOnly = value;
}
async function remove(id) {
    if (!chats[id]) {
        select(id);
        return;
    }
    if (!confirm("Удалить историю этого диалога?")) return;
    lock(true);
    const finish = begin("Удаляем диалог…");
    try {
        await post(clear, { thread: id });
        delete chats[id];
        if (current === id) select(Object.keys(chats)[0] || "main");
        else historyList();
    } catch {
        showToast("Не удалось удалить чат. Попробуйте ещё раз.");
    } finally {
        finish();
        lock(false);
    }
}
form.onsubmit = async (e) => {
    e.preventDefault();
    const question = field.value.trim();
    if (!question || busy) return;
    lock(true);
    field.value = "";
    autoGrow(field);
    const previous = turns.filter((t) => !t.failure);
    turns = [...previous, { question }];
    render();
    appendThinking();
    const status = $("thinkingRow").querySelector('[role="status"]');
    const stages = ["Ищу места…", "Готовлю ответ…"];
    const timer = setInterval(() => {
        status.textContent = stages.shift();
        if (!stages.length) clearInterval(timer);
    }, 650);
    const minimum = new Promise(resolve => setTimeout(resolve, 1800));
    try {
        const reply = await post(ask, {
            thread: current,
            prompt: question,
            includeForecast: $("optWeather").checked,
            avoid: $("optFreeRoads").checked,
            stops: $("opt2gis").checked,
            ...(await locationReady),
        });
        if (!reply.failure) await minimum;
        if (!reply.answer) throw new Error();
        turns = [...previous, { question, ...reply }].slice(-8);
        if (reply.failure) field.value = question;
        else {
            chats = {
                [current]: turns,
                ...Object.fromEntries(
                    Object.entries(chats).filter(([id]) => id !== current),
                ),
            };
        }
    } catch (error) {
        turns = [
            ...previous,
            {
                question,
                failure: true,
                answer:
                    (error.name === "Error" && error.message) ||
                    "Нет ответа от сервера. Проверьте соединение и повторите запрос.",
            },
        ];
        field.value = question;
    } finally {
        clearInterval(timer);
        try {
            const last = turns.at(-1);
            if (last.failure || matchMedia("(prefers-reduced-motion: reduce)").matches) render();
            else await revealAnswer(last.answer);
            if (!last.failure) historyList();
        } finally {
            lock(false);
            autoGrow(field);
        }
    }
};
field.oninput = () => autoGrow(field);
field.onkeydown = (e) => {
    if (
        e.key === "Enter" &&
        !e.shiftKey &&
        !e.isComposing &&
        !matchMedia("(pointer:coarse)").matches
    ) {
        e.preventDefault();
        form.requestSubmit();
    }
};
function send(text) {
    field.value = text.slice(0, 1500);
    form.requestSubmit();
}
function closePlannerModal() {
    $("plannerModal").classList.add("hidden");
}
function transfer() {
    try {
        sessionStorage.setItem("roadAI.points", JSON.stringify(route));
        navigating(new URL(plan, location.href));
        location.assign(
            plan +
                "?ai=1&avoid=" +
                Number($("optFreeRoads").checked) +
                "&stops=" +
                Number($("opt2gis").checked),
        );
    } catch {
        showToast("Для переноса маршрута разрешите хранение данных в браузере");
    }
}
const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
const voice = document.querySelector("[data-action=voice]");
if (!Speech) voice.remove();
function dictate() {
    const mic = new Speech();
    mic.lang = "ru-RU";
    voice.disabled = true;
    const start = current;
    mic.onresult = (e) => {
        if (!busy && start === current) {
            field.value = (field.value + " " + e.results[0][0].transcript)
                .trim()
                .slice(0, 1500);
            autoGrow(field);
            field.focus();
        }
    };
    mic.onerror = () =>
        showToast("Не удалось распознать речь. Проверьте доступ к микрофону.");
    mic.onend = () => (voice.disabled = false);
    mic.start();
}
document.addEventListener("keydown", (e) => {
    if (e.key === "Escape") {
        closeMobileDrawer();
        closePlannerModal();
    }
});
document.addEventListener("click", async (e) => {
    if (e.target === $("plannerModal")) return closePlannerModal();
    const btn = e.target.closest("button,[data-action]");
    if (!btn) return;
    const d = btn.dataset;
    switch (d.action) {
        case "openMobileDrawer":
            return openMobileDrawer();
        case "closeMobileDrawer":
            return closeMobileDrawer();
        case "toggleSettingsAccordion":
            toggleSettingsAccordion();
            return;
        case "closePlannerModal":
            return closePlannerModal();
        case "confirmTransferToPlanner":
            return transfer();
    }
    if (busy) return showToast("Дождитесь ответа");
    if (d.select) return select(d.select);
    if (d.remove) return remove(d.remove);
    switch (d.action) {
        case "createNewChat":
            return select(
                "t" +
                    Array.from(
                        crypto.getRandomValues(new Uint8Array(12)),
                        (n) => n.toString(16).padStart(2, "0"),
                    ).join(""),
            );
        case "clearCurrentChat":
            return remove(current);
        case "quick":
            return send(btn.textContent.trim());
        case "voice":
            return dictate();
    }
    if (d.copy) {
        try {
            await navigator.clipboard.writeText(
                turns[d.copy]?.answer || $("state").textContent,
            );
            showToast("Ответ скопирован");
        } catch {
            showToast("Копирование запрещено браузером");
        }
    }
    if (d.react) {
        const item = turns[d.index] || $("state");
        item.reaction = item.reaction === d.react ? null : d.react;
        for (const b of btn.parentElement.querySelectorAll("[data-react]")) {
            const on = b.dataset.react === item.reaction;
            b.setAttribute("aria-pressed", String(on));
            b.classList.toggle(
                b.dataset.react === "up" ? "text-brand" : "text-red-500",
                on,
            );
            b.classList.toggle(
                b.dataset.react === "up" ? "bg-brand-light" : "bg-red-50",
                on,
            );
        }
    }
    if (d.card) {
        const m = turns[d.turn ?? d.detail];
        route = points(m);
        const alt =
            m.alternatives?.[Number(d.card) - (route.length >= 2 ? 1 : 0)];
        const name = alt?.destination || route.at(-1).name;
        if (d.detail)
            return send(
                "Расскажи подробнее про " +
                    name +
                    ": что посмотреть и где остановиться?",
            );
        if (alt)
            return send(
                "Построй маршрут " +
                    (route.length ? "из " + route[0].name + " " : "") +
                    "в " +
                    name,
            );
        $("modalRouteTitle").textContent = route.map((p) => p.name).join(" → ");
        $("modalRouteMeta").textContent = [
            $("optFreeRoads").checked ? "Без платных дорог" : "Все дороги",
            $("opt2gis").checked ? "Поиск АЗС и кафе" : "Без поиска остановок",
        ].join(" · ");
        $("plannerModal").classList.remove("hidden");
    }
});
select(current);
