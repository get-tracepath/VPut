import { routeResults, placeCount } from "./route-places.js?v=2";
import { departureResolver } from "./departure-zone.js";
import { bindMapSheet } from "./map-sheet.js";
import { electric } from "./energy.js";
import { directory } from "./directory.js?v=gis3";
import { inspectPlace, resetInspection } from "./map-catalog.js?v=ui9";
import { money } from "./planner-budget.js";
import { sameEnds, nearestPointIndex, scanParts } from "./planner-route.js";
import { bindWizard } from "./planner-wizard.js?v=7";
import { navigation, details, nearby, clearNearby } from "./navigation.js?v=13";
import { tollKnown, routeToll, tollStatus } from "./planner-toll.js?v=3";
let variants = [],
    active = 0;
import { $, post } from "./app.js";
import { initMap, draw, pins, markPaid } from "./map.js?v=ui12";
const form = $("#budget"),
    fields = form.elements,
    config = $("#planner").dataset;
const cities = JSON.parse(config.cities),
    copy = JSON.parse(config.copy);
const city = (name) => ({ name, lat: cities[name][0], lon: cities[name][1] });
let aiImported = false;
let points = Array.from({ length: 2 }, () => ({ name: "", lat: "", lon: "" }));
const zoneField = fields.departure_zone;
const resolveZone = departureResolver(JSON.parse(config.zones), cities, config.city);
const defaultZone = zoneField.value;
let override = copy ? "из поездки" : "";
let originKey = "";
function syncZone() {
    const origin = points[0];
    const next = JSON.stringify([origin.name, origin.lat, origin.lon]);
    if (originKey && next !== originKey) override = "";
    originKey = next;
    const auto = resolveZone(origin, Intl.DateTimeFormat().resolvedOptions().timeZone || defaultZone);
    const zone = override ? zoneField.value : auto.zone;
    if (![...zoneField.options].some(o => o.value === zone)) zoneField.add(new Option(zone, zone));
    zoneField.value = zone;
    fields.departure.min = new Intl.DateTimeFormat("sv-SE", { timeZone: zone }).format(new Date());
    const date = fields.departure.value ? new Date(fields.departure.value + "T12:00Z") : new Date();
    const offset = new Intl.DateTimeFormat("en", {timeZone: zone, timeZoneName:"longOffset"})
        .formatToParts(date).find(p => p.type === "timeZoneName").value.replace("GMT","UTC");
    $("#zoneSummary").textContent = "Время выезда · " + offset + " · " + (override || auto.source);
    $("#zoneAuto").hidden = !override;
}
zoneField.addEventListener("input", () => { override = "вручную"; syncZone(); });
fields.departure.addEventListener("input", syncZone);
$("#zoneAuto").onclick = () => { override = ""; syncZone(); updateTariff(); };
let key = null,
    selected = -1,
    revision = 0,
    search = 0,
    line = [];
const defaults = {
    factor: 1,
    nights: 0,
    rooms: 1,
    night: 0,
    food: 0,
    toll: 0,
    extra: 0,
};
const n = (k) => Number(fields[k]?.value || defaults[k] || 0);
const routeFields = () =>
    Array.from(document.querySelectorAll("#points input"));
const same = () => sameEnds(points);

const text = (id, value) => ($("#" + id).textContent = value);
let quoteTimer, quoteSequence = 0, quoteSignature = "", quoteResult = null;
function renderQuote(result) {
    const { litres, fuel, hotel, meals, toll, total, shares } = result || {};
    const ev = result?.energy_unit ? result.energy_unit === "kwh" : electric(fields.fuel?.value);
    const label = ev ? "Зарядка" : "Топливо";
    text("gasLabel", litres ? label + " (" + litres.toFixed(1) + (ev ? " кВт·ч)" : " л)") : label);
    for (const [id, value] of Object.entries({
        gas: fuel, roads: toll, hotel, meals, total, share: shares?.[0],
    })) {
        text(id, id === "roads" && !tollKnown(fields.toll?.value) ? "Не учтены" : Number.isFinite(value) ? money(value) : "—");
    }
    text("limit", !result ? "Заполните данные для расчёта" :
        +config.limit && total > config.limit * 100 ? "Выше бюджета" :
        tollKnown(fields.toll?.value) ? "С учётом прочих трат" : "Тариф не включён");
}
let tariffRequest = 0, selectedRoute, manualToll = false, tariffTimer, localEstimate = false;
const tariffList = $("#tollItems");
fields.toll?.addEventListener("input", () => {
    localEstimate = false;
    tariffRequest++;
    manualToll = true;
    clearTimeout(tariffTimer);
    text("tariffStatus", tollKnown(fields.toll.value)
        ? "В смете учтена ваша сумма за весь маршрут. Цены участков отдельно не добавляются."
        : "Проезд не учтён. Введите полную сумму или пересчитайте проезд.");
});
function updateTariff() {
    text("tollPreview", fields.category.selectedOptions[0].textContent.split(" · ")[0] + " · " + fields.payment.selectedOptions[0].textContent);
    if (!key || !selectedRoute || manualToll) return;
    localEstimate = false;
    tariffRequest++;
    clearTimeout(tariffTimer);
    fields.toll.value = "";
    tariffList.replaceChildren();
    calculate();
    tariffTimer = setTimeout(() => estimateToll(selectedRoute), 350);
}
for (const el of [fields.departure,fields.leave_time,fields.departure_zone,fields.category,fields.payment]) {
    el.addEventListener("input",updateTariff);
}
$("#refreshToll").onclick = () => {
    manualToll = false;
    if (!key) text("tariffStatus","Сначала постройте маршрут на карте.");
    else updateTariff();
};
async function estimateToll(data) {
    clearTimeout(tariffTimer);
    localEstimate = false;
    selectedRoute = data;
    manualToll = false;
    const id = ++tariffRequest;
    fields.toll.value = "";
    tariffList.replaceChildren();
    calculate();
    text("tariffStatus", "Проверяем стоимость проезда…");
    const payload = {key:data.key,category:fields.category.value,payment:fields.payment.value};
    for (const name of ["departure","leave_time","departure_zone"]) if (fields[name].value) payload[name] = fields[name].value;
    let result;
    try {
        result = await post("toll-quote", payload);
    } catch (error) {
        if (id === tariffRequest) text("tariffStatus", tollStatus(null) + ". " + (error.status === 429 ? "Лимит расчётов исчерпан. Повторите через минуту." : "Не удалось получить тариф. Перестройте маршрут или введите сумму вручную."));
        return;
    }
    if (id !== tariffRequest || key !== data.key || !fields.toll) return;
    for (const item of result.items) {
        const a = document.createElement("a");
        a.href = item.source;
        a.target = "_blank";
        a.rel = "noopener noreferrer";
        const title = document.createElement("strong");
        title.textContent = item.name;
        const price = document.createElement("span");
        price.textContent = item.rub === null ? "Цена неизвестна" : money(item.rub * 100);
        const info = document.createElement("small");
        info.textContent = (item.local_time_label || item.time) + " · " + (item.source_name || "Источник") + " ↗";
        a.append(title, price, info);
        if (item.reference) {
            const reference = document.createElement("small");
            reference.textContent = "Справочно · " + item.reference;
            a.append(reference);
        }
        tariffList.append(a);
    }
    if (result.items.length && data.provider !== "TomTom") {
        markPaid(result.items);
        $("#paidLegend").hidden = false;
    }
    if (result.tariff_status === "free" || (!result.tariff_status && !result.items.length && !result.partial && routeToll(data) === "0")) {
        fields.toll.value = "0";
        text("tariffStatus", tollStatus(0));
    } else if (result.rub !== null) {
        localEstimate = true;
        fields.toll.value = result.rub;
        const note = payload.departure && payload.leave_time ? "Оценка на дату поездки" : "Уточните дату и время для пересчёта";
        text("tariffStatus", tollStatus(result.rub, result.items.length > 0) + " · " + result.rub + " ₽ · " + note + ".");
    } else {
        const partial = result.tariff_status === "partial";
        text("tariffStatus", partial
            ? "Подтверждено " + money(result.known_rub * 100) + " за часть пути. Проезд пока не включён в бюджет."
            : "Стоимость неизвестна. Проезд не включён в бюджет.");
        const enter = document.createElement("button");
        enter.type = "button";
        enter.className = "soft";
        enter.textContent = "Ввести сумму за весь маршрут";
        enter.onclick = () => {
            $("#manual").open = true;
            fields.toll.focus();
        };
        tariffList.append(enter);
    }
    calculate();
}
function calculate() {
    const payload = Object.fromEntries(["km","crew","consumption","factor","price","days","rooms","nights","night","food","toll","extra"].map(k => [k,n(k)]));
    payload.key = key;
    payload.fuel = fields.fuel?.value;
    payload.toll_known = tollKnown(fields.toll?.value);
    const signature = JSON.stringify(payload);
    if (signature !== quoteSignature) {
        quoteSignature = signature;
        clearTimeout(quoteTimer);
        const sequence = ++quoteSequence;
        quoteResult = null;
        renderQuote(null);
        if (payload.km > 0 && payload.crew > 0 && payload.days > 0 && (payload.price > 0 || (electric(payload.fuel) && fields.price?.value === "0")) && payload.consumption > 0 && payload.rooms > 0) {
            text("limit", "Расчёт бюджета…");
            quoteTimer = setTimeout(async () => {
                try {
                    const result = await post("budget-quote", payload);
                    if (sequence !== quoteSequence) return;
                    quoteResult = result;
                    renderQuote(result);
                } catch {
                    if (sequence !== quoteSequence) return;
                    quoteSignature = "";
                    text("limit", "Не удалось рассчитать бюджет. Проверьте данные.");
                }
            }, 300);
        }
    } else if (quoteResult) {
        renderQuote(quoteResult);
    }
    text(
        "direction",
        points[0].name && points.at(-1).name && !same()
            ? points[0].name + " → " + points.at(-1).name
            : "Новая поездка",
    );
    text(
        "summary",
        [
            n("km") ? n("km") + " км" : "",
            n("minutes")
                ? Math.floor(n("minutes") / 60) +
                  " ч " +
                  (n("minutes") % 60) +
                  " мин"
                : "",
            fields.vehicle?.value,
        ]
            .filter(Boolean)
            .join(" · "),
    );
    text("crew", n("crew") ? "На " + n("crew") + " чел." : "");
    text("totalLabel", tollKnown(fields.toll?.value) ? "ВЕСЬ БЮДЖЕТ" : "БЕЗ ПЛАТНЫХ ДОРОГ");
}
function invalidate(reset = true) {
    syncZone();
    for (const id of ["altLegend", "trafficLegend", "paidLegend"])
        $("#" + id).hidden = true;
    variants = [];
    text("variants", "");
    text("sections", "");
    $("#borderAlert").hidden = true;
    if ($("#borderDialog").open) $("#borderDialog").close();
    if (selected >= 0) {
        selected = -1;
        document
            .querySelectorAll('#points button[title="Задать на карте"]')
            .forEach((b) => (b.textContent = "◎"));
    }
    $("#pickMode").hidden = true;
    revision++;
    search++;
    if ((reset || key) && fields.toll) fields.toll.value = "";
    key = null;
    selectedRoute = null;
    clearTimeout(tariffTimer);
    tariffList.replaceChildren();
    localEstimate = false;
    tariffRequest++;
    text("tariffStatus", "");
    line = [];
    if (reset) {
        if (fields.km) fields.km.value = "";
        if (fields.minutes) fields.minutes.value = "";
    }
    text(
        "routeState",
        reset ? "Точки изменены. Постройте путь заново." : "Ручной расчёт",
    );
    resetPlaces();
    text("poiState", "Для поиска нужен построенный путь.");
    draw(points, [], false);
    calculate();
}
function rows() {
    queueMicrotask(() => form.dispatchEvent(new Event("route-origin")));
    $("#points").replaceChildren();
    points.forEach((p, i) => {
        const row = document.createElement("div");
        row.className = "way";
        const label = document.createElement("label");
        label.textContent =
            i === 0
                ? "Откуда"
                : i === points.length - 1
                  ? "Куда"
                  : "Остановка " + i;
        const name = document.createElement("input");
        name.required = true;
        name.maxLength = 140;
        name.value = p.name;
        name.placeholder = label.textContent;
        name.dataset.routeIndex = i;
        name.setAttribute("list", "cities");
        label.append(name);
        row.append(label);
        const pair = document.createElement("div");
        pair.className = "row";
        name.oninput = () => {
            p.name = name.value;
            [p.lat, p.lon] = Object.hasOwn(cities, p.name)
                ? cities[p.name]
                : ["", ""];

            invalidate();
        };
        const results = document.createElement("div");
        results.className = "routePlaceResults";
        results.hidden = true;
        const lookup = document.createElement("button");
        lookup.type = "button";
        lookup.className = "soft";
        lookup.textContent = "Найти место";
        lookup.hidden = !p.name || p.lat !== "";
        lookup.onclick = async () => {
            const query = name.value.trim();
            if (query.length < 2) return;
            const origin = points.find(v => v.lat !== "" && v.lon !== "") || city("Тюмень");
            results.hidden = false;
            results.textContent = "Поиск места…";
            lookup.disabled = true;
            try {
                const {items} = await post("map-catalog", {action:"search", q:query, lat:+origin.lat, lon:+origin.lon});
                if (!row.isConnected || name.value.trim() !== query) return;
                results.replaceChildren();
                if (!items.length) results.textContent = "Место не найдено. Укажите его на карте или уточните название.";
                for (const item of items) {
                    if (!Number.isFinite(+item.lat) || !Number.isFinite(+item.lon) || item.lat == null || item.lon == null) continue;
                    const choice = document.createElement("button");
                    choice.type = "button";
                    choice.className = "soft";
                    choice.textContent = [item.name, item.address || item.category].filter(Boolean).join(" · ");
                    choice.onclick = () => {
                        if (points[i] !== p) return;
                        points[i] = {name:item.name.slice(0,140),lat:+item.lat,lon:+item.lon};
                        selected = -1;
                        $("#pickMode").hidden = true;
                        rows(); invalidate();
                        if (points.every(v=>v.name && v.lat !== "" && v.lon !== "")) build();
                    };
                    results.append(choice);
                }
            } catch {
                if (row.isConnected && name.value.trim() === query) results.textContent = "Поиск недоступен. Выберите точку на карте или повторите.";
            } finally { lookup.disabled = false; }
        };
        name.addEventListener("input", () => { results.hidden = true; lookup.hidden = !p.name || p.lat !== ""; });
        pair.append(lookup);
        const target = document.createElement("button");
        target.type = "button";
        target.className = "soft";
        target.textContent = selected === i ? "●" : "◎";
        target.title = "Задать на карте";
        target.onclick = () => {
            mode(selected === i ? -1 : i);
            if (selected >= 0)
                $("#pickMode").scrollIntoView({
                    block: "center",
                    behavior: "smooth",
                });
        };
        pair.append(target);
        if (i > 0 && i < points.length - 1) {
            const del = document.createElement("button");
            del.type = "button";
            del.className = "soft";
            del.textContent = "×";
            del.title = "Удалить остановку";
            del.onclick = () => {
                points.splice(i, 1);
                selected = -1;
                rows();
                invalidate();
            };
            pair.append(del);
        }
        row.append(pair, results);
        $("#points").append(row);
    });
    calculate();
}
function insert(p, index = points.length - 1) {
    if (points.length >= 12) {
        alert("Максимум 12 точек");
        return false;
    }
    points.splice(index, 0, { name: p.name, lat: p.lat, lon: p.lon });
    selected = -1;
    rows();
    invalidate();
    return true;
}
function validPoints() {
    const inputs = routeFields();
    if (inputs.length !== points.length || inputs.some((input, i) =>
        input.disabled || input.form !== form || input.value !== points[i].name
    )) {
        text("routeState", "Поля маршрута изменились. Обновите страницу и выберите точки заново.");
        return false;
    }
    const idx = points.findIndex(
        (p) =>
            !p.name ||
            p.lat === "" ||
            p.lon === "" ||
            !Number.isFinite(+p.lat) ||
            !Number.isFinite(+p.lon),
    );
    if (idx < 0) {
        if (!same()) return true;
        window.roadError(
            routeFields().at(-1),
            "Выберите другой пункт назначения.",
        );
        return false;
    }
    window.roadError(
        routeFields()[idx],
        !points[idx].name
            ? idx === 0
                ? "Укажите город отправления"
                : "Укажите пункт назначения"
            : "Выберите город, найдите место или укажите точку на карте.",
    );
    text("routeState", "Выберите город, найдите место или укажите точку на карте.");
    $("#points").querySelectorAll("input")[idx]?.focus();
    return false;
}
$("#avoid").onchange = () => {
    if (
        applying ||
        (basket.size &&
            !confirm("При перестроении сбросится выбор остановок. Продолжить?"))
    ) {
        $("#avoid").checked = !$("#avoid").checked;
        return;
    }
    invalidate();
    build();
};
async function build() {
    if (!validPoints() || applying) return;
    if (
        basket.size &&
        !confirm("При перестроении сбросится выбор остановок. Продолжить?")
    )
        return;
    if (
        !Array.from($("#points").querySelectorAll("input")).every((i) =>
            i.reportValidity(),
        )
    )
        return;
    invalidate();
    const version = revision;
    text("routeState", "Рассчитываем маршрут…");
    try {
        const data = await post("path", { points, avoid: $("#avoid").checked });
        if (version !== revision) return;
        setRoute(data);
    } catch (err) {
        if (version === revision) {
            text("routeState", err.message);
            if (err.fields) window.roadErrors(form, err.fields);
        }
    }
}
function setRoute(data, keep = false, index = null) {
    if (index === null) {
        variants = [data, ...(data.alternatives ?? [])];
        active = 0;
    } else active = index;
    navigation(variants, active, (i) => {
        if (applying) return;
        if (
            basket.size &&
            !confirm(
                "При переключении маршрута сбросится выбор остановок. Продолжить?",
            )
        )
            return;
        revision++;
        search++;
        resetPlaces();
        setRoute(variants[i], false, i);
    });
    $("#pickMode").hidden = true;
    key = data.key;
    $("#planner").dispatchEvent(new CustomEvent("sheet-change", {detail:1}));
    $("#altLegend").hidden = variants.length < 2;
    $("#trafficLegend").hidden = !data.segments?.some(
        (s) => s.type === "traffic",
    );
    $("#paidLegend").hidden = !data.segments?.some((s) => s.type !== "traffic");
    estimateToll(data);
    line = data.line;
    fields.km.value = data.meters / 1000;
    fields.minutes.value = data.minutes;

    text("poiState", "Выберите категорию над картой.");
    calculate();
    const crossings = data.borders;
    $("#borderAlert").hidden = !Array.isArray(crossings) || !crossings.length;
    if ($("#borderDialog").open) $("#borderDialog").close();
    if (!Array.isArray(crossings)) $("#routeState").textContent += " · Границы не удалось проверить.";
    text(
        "borderNote",
        crossings
            ? "⚠ Маршрут пересекает государственную границу. Проверьте требования к паспорту (в том числе загранпаспорту), визе и документам на автомобиль до выезда."
            : "Границы проверить не удалось. Уточните требования перед выездом.",
    );
    draw(
        points,
        line,
        true,
        crossings || [],
        data.segments || [],
        variants.filter((r) => r.key !== key).map((r) => r.line),
    );
    resetScan();
    if (category()) scan();
}
const nearest = (p) => nearestPointIndex(line, p);
let found = [], scanning = false, results = null;
const filters = [...document.querySelectorAll("input[name=poiFilter]")];
const category = () => filters.some(input => input.checked);
const selectedKinds = () => filters.filter(input => input.checked).map(input => input.value);
let filterTimer, activePlaceRequests = 0;
async function requestPlaces(payload, id) {
    while(activePlaceRequests>=2 && id===search) await new Promise(resolve=>setTimeout(resolve,150));
    if(id!==search)return null;
    activePlaceRequests++;
    try {return await post("places",payload);} finally {activePlaceRequests--;}
}
const basket = new Map();
const identity = (p) => p.lat + ":" + p.lon;
let applying = false;
function reflect() {
    const count = basket.size;
    $("#stopSelection").hidden = !count;
    $("#applyStops").hidden = !count;
    $("#applyStops").textContent = applying
        ? "Пересчёт…"
        : "Добавить в путь · " + count;
    $("#save").disabled = $("#publishTrip").disabled = !!count;
    const chips = $("#picked");
    chips.replaceChildren();
    for (const [id, p] of basket) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "soft";
        button.textContent = p.name + " · " + p.progress + " км ×";
        button.onclick = () => {
            if (!applying) {
                basket.delete(id);
                reflect();
            }
        };
        chips.append(button);
    }
}
function showPlaces() {
    const existing = new Set(points.map(identity));
    const kinds = selectedKinds();
    const items = found.filter(p => !existing.has(identity(p)) && kinds.includes(p.kind));
    text("poiState", items.length ? placeCount(items.length) : scanning ? "Ищем места…" : "По этим фильтрам мест не найдено.");
    reflect();
    pins(items, i => showStop(items[i]));
}
$("#retryPlaces").onclick = () => scan(true);
// No background POI requests until a category is explicitly chosen.
function changeCategories(event) {
    clearTimeout(filterTimer);
    const kinds = selectedKinds();
    $("#poiFeedback").hidden = !kinds.length;
    $("#poiCategory").textContent = kinds.length ? "Места · " + kinds.length : "Места на карте";
    resetScan();
    if (!kinds.length) {
        if (!key && !$("#gisSearch").hidden) {
            $("#gisQuery").value = "";
            $("#gisQuery").dispatchEvent(new Event("input"));
        }
        text("poiState", "Категория не выбрана.");
        return;
    }
    if (!key) {
        if (!$("#gisSearch").hidden) {
            const field = $("#gisQuery");
            const chosen = event?.target.checked ? event.target.value : kinds.at(-1);
            field.value = ({Еда:"Кафе", Виды:"Смотровые площадки", Курорты:"База отдыха"})[chosen] || chosen;
            $("#filters").open = false;
            text("poiState", "На карте · " + field.value + ". Выбранные категории сохранятся для маршрута.");
            $("#gisFind").disabled = false;
            $("#gisFind").click();
        } else text("poiState", "Для поиска вдоль дороги постройте маршрут.");
        return;
    }
    filterTimer = setTimeout(scan, 400);
}
filters.forEach(input => {input.checked=false; input.onchange=changeCategories;});
$("#poiClear").onclick = () => {filters.forEach(input=>input.checked=false);changeCategories();};
document.addEventListener("pointerdown", e=>{if(!$("#filters").contains(e.target))$("#filters").open=false;});
$("#filters").addEventListener("keydown", e=>{if(e.key==="Escape"){$("#filters").open=false;$("#poiCategory").focus();}});
function resetScan() {
    search++;
    scanning = false;
    results = null;
    found = [];
    $("#retryPlaces").hidden = true;
    text("scan", "");
    text("poiState", category() ? "Постройте маршрут для поиска мест." : "");
    pins([], null);
}
async function scan(refresh = false, auto = false) {
    if (!key || !category() || scanning) return;
    if (!refresh || !results) {
        results = routeResults(scanParts(n("km"), ""));
        found = [];
        pins([], null);
    }
    const parts = [...results.pending];
    if (!parts.length) return;
    scanning = true;
    const id = ++search, token = key, categories = selectedKinds();
    $("#retryPlaces").hidden = true;
    text("scan", refresh ? "Обновляем места…" : "");
    if (!found.length) text("poiState", "Ищем места…");
    let cursor = 0, completed = 0, limited = false, retry = false, invalid = false;
    async function worker() {
        while (id === search && cursor < parts.length && !limited && !invalid) {
            const part = parts[cursor++];
            const [section, span] = part;
            try {
                const data = await requestPlaces({key:token, category:"Все", categories, section, span}, id);
                if (id !== search || !data) return;
                found = results.receive(part, data);
                retry ||= data.partial_update ?? data.offline;
                showPlaces();
            } catch (error) {
                if (id !== search) return;
                if (error.status === 429) limited = true;
                else if (error.status >= 400 && error.status < 500 && error.status !== 408) invalid = true;
                else retry = true;
            }
            completed++;
            if (cursor < parts.length && !limited && !invalid) {
                text("scan", "Проверяем маршрут · " + Math.floor(100 * completed / parts.length) + "%");
                await new Promise(resolve => setTimeout(resolve, parts.length > 25 ? 4500 : 250));
            }
        }
    }
    await Promise.all(Array.from({length:Math.min(2,parts.length)}, worker));
    if (id !== search) return;
    scanning = false;
    showPlaces();
    const partial = results.pending.size > 0;
    if (partial && !found.length) text("poiState", "Места пока недоступны");
    text("scan", invalid ? "Обновите страницу и постройте маршрут заново."
        : limited ? "Повторите поиск через минуту."
        : partial ? (found.length ? "Показаны не все места." : "Попробуйте обновить список.") : "");
    if (partial && results.staleSince && !invalid && !limited) {
        const date = new Date(results.staleSince).toLocaleDateString("ru-RU", {timeZone:"UTC"});
        text("scan", "Часть данных от " + date + ". Список может быть неполным.");
    }
    $("#retryPlaces").hidden = !partial || invalid;
    // Overpass backs off for 20 seconds. Retry only the missing sections, once.
    if (!auto && retry && partial && !limited && !invalid) {
        setTimeout(() => { if (id === search) scan(true, true); }, 21000);
    }
}
$("#applyStops").onclick = async () => {
    if (!key || !basket.size || applying) return;
    const version = revision;
    const stops = [...basket.values()].sort((a, b) => a.progress - b.progress);
    const updated = points.slice();
    for (const p of stops) {
        const at = nearest(p);
        const i = updated.findIndex((v, i) => i > 0 && nearest(v) > at);
        updated.splice(i < 0 ? updated.length - 1 : i, 0, {
            name: p.name,
            lat: p.lat,
            lon: p.lon,
        });
    }
    applying = true;
    reflect();
    try {
        const data = await post("path", {
            points: updated,
            avoid: $("#avoid").checked,
        });
        if (version !== revision) return;
        points = updated;
        selected = -1;
        basket.clear();
        rows();
        setRoute(data, true);
    } catch (e) {
        if (version === revision)
            text(
                "scan",
                "Не удалось пересчитать. Выбор сохранён. " + e.message,
            );
    } finally {
        applying = false;
        reflect();
    }
};
function resetPlaces() {
    basket.clear();
    reflect();
    resetScan();
}
$("#swapRoute").onclick = () => {
    if (applying || (basket.size && !confirm("Изменить направление и сбросить выбранные остановки?"))) return;
    points.reverse(); selected = -1; rows(); invalidate();
    if (points.every(p => p.lat !== "" && p.lon !== "")) build();
};
$("#add").onclick = () => insert({ name: "", lat: "", lon: "" });
$("#build").onclick = build;
form.oninput = (e) =>
    ["minutes", "km"].includes(e.target.name) ? invalidate(false) : calculate();
$("#cars").onchange = () => {
    const opt = $("#cars").selectedOptions[0];
    if (opt.dataset.rate) {
        fields.vehicle.value = opt.textContent;
        fields.fuel.value = opt.dataset.fuel;
        fields.consumption.value = opt.dataset.rate;
        fields.fuel.dispatchEvent(new Event("input", {bubbles:true}));
        calculate();
    }
};
let lastSavePayload = '', lastSaveId = null;
form.onsubmit = async (e) => {
    e.preventDefault();
    if (!validPoints()) return;
    if ($("#avoid").checked && !key) {
        text("error", "Сначала постройте маршрут с объездом.");
        return;
    }
    if (basket.size) {
        $("#applyStops").focus();
        return;
    }
    const publish = e.submitter?.id === "publishTrip";
    if (publish && !fields.publish_seats.value) {
        window.roadError(fields.publish_seats, "Укажите от 1 до 12 свободных мест.");
        text("error", "Укажите число свободных мест.");
        return;
    }
    if (n("crew") + (publish ? n("publish_seats") : 0) > n("capacity")) {
        const message = "Число едущих и свободных мест превышает вместимость автомобиля.";
        window.roadError(fields.capacity, message);
        text("error", message);
        return;
    }
    const input = Object.fromEntries(new FormData(form));
    if (localEstimate && !manualToll) {
        input.toll_category = input.category;
        input.toll_payment = input.payment;
    }
    delete input.category;
    delete input.payment;
    if (!publish) delete input.publish_seats;
    $("#save").disabled = $("#publishTrip").disabled = true;
    try {
        const payload = {
            ...input,
            ...Object.fromEntries(Object.keys(defaults).map((k) => [k, n(k)])),
            points,
            key,
            toll_known: tollKnown(fields.toll?.value),
        };
        const signature = JSON.stringify(payload);
        if (signature !== lastSavePayload) {
            lastSavePayload = signature;
            lastSaveId = crypto.randomUUID();
        }
        const result = await post("trips", {...payload, request_id: lastSaveId});
        location.href = result.url;
    } catch (err) {
        text("error", err.message);
        if (err.fields) window.roadErrors(form, err.fields);
        $("#save").disabled = $("#publishTrip").disabled = false;
    }
};
if (copy) {
    points = copy.points.map((p) => ({ ...p, lat: +p.lat, lon: +p.lon }));
    for (const [k, v] of Object.entries(copy)) {
        if (fields.namedItem(k))
            fields.namedItem(k).value = [
                "food",
                "night",
                "price",
                "extra",
                "toll",
            ].includes(k)
                ? v / 100
                : (v ?? "");
    }
    form.dispatchEvent(new Event("restore-energy"));
    if (!copy.toll_known) fields.toll.value = "";
    text(
        "routeState",
        "Копия сохранённого расчёта. Обновите путь для поиска мест.",
    );
} else if (
    new URLSearchParams(location.search).has("ai") &&
    sessionStorage.getItem("roadAI.points")
) {
    try {
        const draft = JSON.parse(sessionStorage.getItem("roadAI.points"));
        if (Array.isArray(draft) && draft.length >= 2 && draft.length <= 8 && draft.every(p => typeof p?.name === "string" && p.name.trim().length > 0 && p.name.length <= 140)) {
            points = draft.map(p => {
                if (Object.hasOwn(cities, p.name)) return city(p.name);
                const valid = [p.lat,p.lon].every(v => v !== "" && v != null && Number.isFinite(+v)) && Math.abs(+p.lat)<=85 && Math.abs(+p.lon)<=180;
                return {name:p.name, lat:valid?+p.lat:"", lon:valid?+p.lon:""};
            });
            aiImported = true;
            const options = new URLSearchParams(location.search);
            if (options.has("avoid")) $("#avoid").checked = options.get("avoid") === "1";
            if (options.get("stops") === "1") {
                filters.forEach(input => input.checked = ["АЗС", "Еда"].includes(input.value));
                changeCategories();
            }
        }
    } catch { /* Invalid draft: leave the normal planner available. */ }
    finally { sessionStorage.removeItem("roadAI.points"); }
}
if (
    !copy &&
    !location.search.includes("ai") &&
    sessionStorage.getItem("atlas.start")
) {
    try {
        const [from, to, expires, date] = JSON.parse(
            sessionStorage.getItem("atlas.start"),
        );
        if (
            expires > Date.now() &&
            Object.hasOwn(cities, from) &&
            Object.hasOwn(cities, to)
        )
            {points = [city(from), city(to)]; syncZone(); if(date && date>=fields.departure.min)fields.departure.value=date;}
    } finally {
        sessionStorage.removeItem("atlas.start");
    }
}
syncZone();
const card = $("#stopCard");
function mode(index = -1) {
    selected = index;
    $("#pickMode").hidden = index < 0;
    $("#planner").dispatchEvent(new CustomEvent("sheet-change", {detail:index < 0 ? 1 : 0}));
    if (index >= 0)
        text(
            "pickText",
            "Выберите новое положение · " +
                (points[index].name || "Точка " + (index + 1)),
        );
    rows();
}
$("#pickCancel").onclick = () => mode();
function reserve(p) {
    if (applying) return false;
    if (basket.has(identity(p))) return true;
    if (points.length + basket.size >= 12) return false;
    basket.set(identity(p), p);
    reflect();
    return true;
}
function showStop(p, custom = false, meta = null) {
    if (applying) return;
    if (selected >= 0) mode();
    const id = identity(p),
        saved = basket.has(id),
        existing = points.some((v) => identity(v) === id);
    const blocked = existing || (!saved && points.length + basket.size >= 12);
    text("stopKind", p.kind);
    text("stopTitle", p.name);
    clearNearby();
    resetInspection();
    directory(p, custom, false);
    text(
        "stopInfo",
        !key
            ? "Рядом с выбранной точкой"
            : custom
              ? "Точка на карте"
              : "≈ " +
                p.progress +
                " км от старта" +
                (p.offset != null ? " · " + p.offset + " м от линии" : ""),
    );
    $("#features").replaceChildren();
    const catalog = $("#directory").dataset.gis === "1";
    $("#osmDetails summary").textContent = p.source === "2gis" ? "Данные 2ГИС" : "Дополнительные данные OpenStreetMap";
    $("#osmDetails").hidden = custom || catalog;
    $("#osmDetails").open = !catalog && !custom;
    if (!custom) details(p);
    else if (!meta || !catalog)
        nearby(p, (item) => {
            card.close();
            item.progress = p.progress;
            showStop(item);
        });
    $("#customLabel").style.display = custom && !saved ? "block" : "none";
    $("#customName").value = meta?.item?.name || meta?.name || "";
    const err = $("#stopError");
    err.textContent = existing
        ? "Эта точка уже в маршруте."
        : blocked
          ? "Максимум 12 точек вместе со стартом и финишем."
          : saved
            ? "Место уже выбрано."
            : "";
    const add = $("#stopAdd"),
        now = $("#stopNow");
    add.textContent = saved ? "Убрать из выбранных" : "+ Выбрать ещё остановки";
    now.textContent =
        basket.size && !saved
            ? "Добавить в маршрут · " + (basket.size + 1)
            : basket.size > 1
              ? "Добавить в маршрут · " + basket.size
              : "Добавить в маршрут";
    add.disabled = now.disabled = blocked || !key;
    if (!key)
        err.textContent =
            "Чтобы добавить остановку, сначала постройте маршрут.";
    let chosenPlace = null;
    function destination() {
        return chosenPlace && Number.isFinite(chosenPlace.lat) && Number.isFinite(chosenPlace.lon)
            ? {lat:+chosenPlace.lat.toFixed(6), lon:+chosenPlace.lon.toFixed(6)} : {lat:p.lat,lon:p.lon};
    }
    function include() {
        if (!saved)
            p = {...p, name: $("#customName").value.trim() || p.name || "Остановка на карте", ...destination()};
        if (points.some(v=>identity(v)===identity(p))) {
            err.textContent="Эта точка уже в маршруте."; return false;
        }
        if (!reserve(p)) {
            err.textContent = "Не удалось добавить остановку.";
            return false;
        }
        card.close();
        return true;
    }
    add.onclick = () => {
        if (saved) {
            basket.delete(id);
            reflect();
            card.close();
        } else include();
    };
    now.onclick = () => {
        if (include()) $("#applyStops").click();
    };
    function endpoint(i) {
        if (basket.size && !confirm("Смена точки сбросит выбор остановок. Продолжить?")) return;
        points[i] = {name: ($("#customName").value.trim() || p.name).slice(0,140), ...destination()};
        card.close();
        mode();
        invalidate();
    }
    $("#stopFrom").onclick = () => endpoint(0);
    $("#stopTo").onclick = () => endpoint(points.length-1);
    card.querySelector(".placeDialogScroll").scrollTop = 0;
    if (!card.open) card.showModal();
    if (catalog) inspectPlace(p, meta || (p.gisId ? {id:p.gisId, route:true} : !custom ? {route:true} : {id:null}), item=>{ chosenPlace=item; });
}
$("#stopClose").onclick = () => card.close();
$("#borderAlert").onclick = () => { if (!$("#borderAlert").hidden) $("#borderDialog").showModal(); };
card.addEventListener("click", (e) => {
    if (e.target === card) {
        const r = card.getBoundingClientRect();
        if (
            e.clientX < r.left ||
            e.clientX > r.right ||
            e.clientY < r.top ||
            e.clientY > r.bottom
        )
            card.close();
    }
});
function fromMap([lat, lon], zoom, meta = null) {
    if (
        !Number.isFinite(lat) ||
        !Number.isFinite(lon) ||
        Math.abs(lat) > 85 ||
        Math.abs(lon) > 180
    )
        return;
    if (selected >= 0 && points[selected]) {
        const i = selected;
        if (
            basket.size &&
            !confirm("Смена точки сбросит выбор остановок. Продолжить?")
        )
            return;
        points[i] = {
            name: (meta?.item?.name || meta?.name || "Точка " + (i + 1)).slice(0,140),
            lat: +lat.toFixed(6),
            lon: +lon.toFixed(6),
        };
        mode();
        invalidate();
        return;
    }
    if (applying) return;
    const scale = Math.cos((lat * Math.PI) / 180);
    let distance = Math.min(65, (18 * 156543 * scale) / 2 ** zoom),
        match;
    for (const p of found) {
        if (!selectedKinds().includes(p.kind)) continue;
        const d = 111200 * Math.hypot(lat - p.lat, (lon - p.lon) * scale);
        if (d < distance) {
            match = p;
            distance = d;
        }
    }
    if (match && !meta?.id && !meta?.item) return showStop(match);
    const p = {
        name: meta?.item?.name || meta?.name || "Остановка на карте",
        kind: "Выбранное место",
        lat: +lat.toFixed(6),
        lon: +lon.toFixed(6),
    };
    const idx = line.length ? nearest(p) : -1;
    let total = 0,
        km = 0;
    for (let i = 1; i < line.length; i++) {
        const [a, b] = line[i - 1],
            [x, y] = line[i];
        total += Math.hypot(a - x, (b - y) * Math.cos((a * Math.PI) / 180));
        if (i === idx) km = total;
    }
    p.progress = Math.round((km / Math.max(1e-8, total)) * n("km"));
    showStop(basket.get(identity(p)) || p, true, meta);
}

const vehicle = new URLSearchParams(location.search).get("vehicle");
if (vehicle && [...$("#cars").options].some((o) => o.value === vehicle)) {
    $("#cars").value = vehicle;
    $("#cars").onchange();
}
form.addEventListener(
    "invalid",
    (e) => {
        const el = e.target.closest("details");
        if (el) el.open = true;
    },
    true,
);
rows();
draw(points);
initMap(fromMap);
if (!copy && points.every(p => p.name && p.lat !== "" && p.lon !== "")) build();
else if (aiImported) {
    text("routeState", "Уточните место из рекомендации Алисы — выберите результат поиска или точку на карте.");
    const missing = points.findIndex(p => p.lat === "" && p.name);
    document.querySelectorAll("#points .way")[missing]?.querySelector("button")?.click();
}
bindMapSheet($("#planner"));
bindWizard(form, validPoints);
function stay() {
    if (!fields.nights || !fields.rooms || !fields.night) return;
    fields.nights.setCustomValidity(
        n("nights") > n("days") ? "Ночей больше, чем дней поездки." : "",
    );
    fields.rooms.required = fields.night.required = n("nights") > 0;
}
form.addEventListener("input", stay);
stay();


// Keep the budget bar compact; details use the native accessible dialog.
const budgetDetails = $("#budgetDetails");
$("#budgetOpen").onclick = () => budgetDetails.showModal();
$("#budgetClose").onclick = () => budgetDetails.close();
