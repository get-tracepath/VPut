import './planner-sheet.js';
import { directory } from "./directory.js?v=gis3";
import { inspectPlace, resetInspection } from "./map-catalog.js?v=ui6";
import {renderPoints} from './planner-points.js';
import {budgetPreview} from './planner-quote.js?v=2';
import {bindSubmit} from './planner-submit.js';
import {initialRoute} from './planner-import.js?v=3';
import {bindSuggestions} from './planner-suggestions.js';
import { sameEnds, nearestPointIndex, scanParts } from "./planner-route.js";
import { bindWizard } from "./planner-wizard.js?v=3";
import { navigation, details, nearby, clearNearby } from "./navigation.js?v=13";
import { routeToll } from "./planner-toll.js?v=3";
let variants = [],
    active = 0;
import { $, post } from "./app.js";
import { scanSections, prioritize } from './planner-places.js';
import { mapCenter, initMap, draw, pins } from "./map.js?v=ui8";
const form = $("#budget"),
    fields = form.elements,
    config = $("#planner").dataset;
const cities = JSON.parse(config.cities),
    copy = JSON.parse(config.copy);
const city = (name) => ({ name, lat: cities[name][0], lon: cities[name][1] });
let aiImported = false, found = [];
let points = Array.from({ length: 2 }, () => ({ name: "", lat: "", lon: "" }));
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
const n = (k) => Number(fields[k].value || defaults[k] || 0);
const routeFields = () =>
    Array.from(document.querySelectorAll("#points input"));
const same = () => sameEnds(points);

const text = (id, value) => ($("#" + id).textContent = value);
const current=()=>({points,key,line,found});
const calculate=budgetPreview({fields,n,text,config,same,current});
function invalidate(reset = true) {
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
    routeController?.abort();
    busy(false);
    revision++;
    search++;
    if (reset || key) fields.toll.value = "";
    key = null;
    line = [];
    $('#alongRoute').hidden=true;
    $('#townOptions').replaceChildren();
    if (reset) {
        fields.km.value = "";
        fields.minutes.value = "";
    }
    text(
        "routeState",
        reset ? "Точки изменены. Постройте путь заново." : "Ручной расчёт",
    );
    resetPlaces(false);
    text("poiState", "Для поиска нужен построенный путь.");
    draw(points, [], false);
    calculate();
}
function rows() {
    renderPoints({points,cities,city,selected,mode,clearSelection:()=>{selected=-1;},rows,invalidate,build,calculate});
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
    if (applying || $("#build").disabled || !validPoints()) return;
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
    busy(true);
    text("routeState", "Рассчитываем маршрут…");
    try {
        const data = await requestPath({ points, avoid: $("#avoid").checked });
        if (version !== revision) return;
        setRoute(data);
    } catch (err) {
        if (version === revision) {
            text("routeState", err.message);
            if (err.fields) window.roadErrors(form, err.fields);
        }
    } finally {
        if (version === revision) busy(false);
    }
}
function busy(value) {
    const button = $("#build");
    button.disabled = value;
    button.setAttribute('aria-busy', String(value));
    button.textContent = value ? 'Строим путь…' : 'Построить путь';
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
        routeController?.abort();
        revision++;
        search++;
        resetPlaces();
        setRoute(variants[i], false, i);
    });
    $("#pickMode").hidden = true;
    key = data.key;
    $("#altLegend").hidden = variants.length < 2;
    $("#trafficLegend").hidden = !data.segments?.some(
        (s) => s.type === "traffic",
    );
    $("#paidLegend").hidden = !data.segments?.some((s) => s.type !== "traffic");
    fields.toll.value = routeToll(data);
    form.dataset.origin = points[0].name;
    form.dispatchEvent(new Event("routeorigin"));
    line = data.line;
    $('#alongRoute').hidden=false;
    if ($('#alongRoute').open) renderTowns();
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
    resetScan(false);
    if (category()) scan();
}
const nearest = (p) => nearestPointIndex(line, p);
let scanning = false;
const filters = [...document.querySelectorAll("input[name=poiFilter]")];
const category = () => filters.some(input => input.checked);
const selectedKinds = () => filters.filter(input => input.checked).map(input => input.value);
let filterTimer, routeController, poiController, remaining=[], retryAt=0;
const sections=new Map();
// In-memory only. Stop using a live estimate before the server's refresh window.
const recentPaths = new Map();
async function requestPath(payload) {
    routeController?.abort();
    routeController=new AbortController();
    const signature = JSON.stringify([payload.avoid, payload.points.map(p=>[p.name,+p.lat,+p.lon])]);
    const entry = recentPaths.get(signature);
    if (entry && performance.now() < entry.expires) return entry.data;
    const signal = routeController.signal;
    const data = await post('path',payload,signal);
    if (!signal.aborted && data.key && data.line?.length) {
        const age = Math.max(0,Number(data.cacheAgeMs) || 0);
        const ttl = Math.max(0, 90000-age);
        recentPaths.delete(signature);
        if (recentPaths.size >= 4) recentPaths.delete(recentPaths.keys().next().value);
        recentPaths.set(signature,{data,expires:performance.now()+ttl});
    }
    return data;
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
    text("poiState", items.length ? "Мест по фильтру · " + items.length : scanning ? "Ищем места…" : "Нет совпадений в загруженных местах.");
    reflect();
    pins(items, i => showStop(items[i]));
}
$("#retryPlaces").onclick = () => scan(true);
// No background POI requests until a category is explicitly chosen.
function changeCategories() {
    clearTimeout(filterTimer);
    const kinds = selectedKinds();
    $("#poiFeedback").hidden = !kinds.length;
    $("#poiCategory").textContent = kinds.length ? "Места · " + kinds.length : "Места на карте";
    resetScan();
    if (!kinds.length) {text("poiState", "Категория не выбрана."); return;}
    if (!key) {text("poiState", "Постройте маршрут для поиска мест."); return;}
    filterTimer = setTimeout(scan, 400);
}
filters.forEach(input => {input.checked=false; input.onchange=changeCategories;});
$("#poiClear").onclick = () => {filters.forEach(input=>input.checked=false);changeCategories();};
document.addEventListener("pointerdown", e=>{if(!$("#filters").contains(e.target))$("#filters").open=false;});
$("#filters").addEventListener("keydown", e=>{if(e.key==="Escape"){$("#filters").open=false;$("#poiCategory").focus();}});
function resetScan(clearPins = true) {
    poiController?.abort();
    remaining=[];
    retryAt=0;
    sections.clear();
    $('#stopPlan').replaceChildren();
    search++;
    scanning = false;
    found = [];
    $("#retryPlaces").hidden = true;
    text("scan", "");
    text("snapshot", "");
    text("poiState", category() ? "Постройте маршрут для поиска мест." : "");
    if (clearPins) pins([], null);
}
async function scan(retry=false) {
    if (!key || !category() || scanning) return;
    if (retry && retryAt>Date.now()) {
        text('poiState','Продолжить через '+Math.ceil((retryAt-Date.now())/1000)+' с');
        return;
    }
    scanning = true;
    const id = ++search, token = key, km = n("km");
    const parts = retry && remaining.length ? remaining : prioritize(scanParts(km,""),line,mapCenter(),nearestPointIndex);
    const categories = selectedKinds();
    if (!retry) sections.clear();
    const signal = (poiController = new AbortController()).signal;
    $("#retryPlaces").hidden = true;
    text("snapshot", "");
    text("poiState", "Загружаем места…");
    let completed = 0;
    const request = (section,span) => post("places",{key:token, category:"Все",categories,section,span},signal);
    const result = await scanSections(parts,signal,request,({part,data,error,waiting})=>{
        if (id!==search) return;
        if (waiting) { text("scan","Пауза до обновления лимита. Поиск продолжится автоматически."); return; }
        text("scan","Проверено участков · "+(++completed)+" из "+parts.length);
        if (error) {text("poiState",error.message); return;}
        sections.set(part[0],data);
        const seen=new Map();
        for (const batch of sections.values()) {
            for (const p of batch.items) {
                const k=identity(p)+":"+p.kind;
                if (!seen.has(k) || p.offset<seen.get(k).offset) seen.set(k,p);
            }
        }
        found=[...seen.values()].sort((a,b)=>a.progress-b.progress);
        showPlaces();
    });
    if (id!==search) return;
    remaining=result.pending;
    retryAt=result.retryAt;
    scanning=false;
    if ($("#stopOptions").open) planStops();
    showPlaces();
    if ([...sections.values()].some(s=>s.offline)) text("snapshot","Часть мест из снимка Тюмень — Екатеринбург от 17.12.2026. Список может быть неполным.");
    if (remaining.length) text("scan",(retryAt?"Лимит поиска. ":"")+"Осталось обновить участков · "+remaining.length);
    $("#retryPlaces").hidden=!remaining.length;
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
        const data = await requestPath({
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
function resetPlaces(clearPins = true) {
    basket.clear();
    reflect();
    resetScan(clearPins);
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
function loadLimits() {
    const opt=$("#cars").selectedOptions[0];
    $('#carParameters').hidden=!opt?.value;
    $('#tankSize').value=opt?.dataset.tank||'';
    $('#tankLeft').value='';
    $('#tankReserve').value=opt?.dataset.reserve||'8';
    $('#passengerLimit').value=opt?.dataset.capacity||'';
    $('#limitsState').textContent='';
    $('#stopPlan').replaceChildren();
}
$('#storeLimits').onclick=async () => {
    const opt=$("#cars").selectedOptions[0];
    if (!opt?.value) return;
    const values={tank_capacity:$('#tankSize').value,fuel_reserve:$('#tankReserve').value,passenger_capacity:$('#passengerLimit').value||null};
    try {
        await post('cars/'+opt.value+'/limits',values);
        Object.assign(opt.dataset,{tank:values.tank_capacity,reserve:values.fuel_reserve,capacity:values.passenger_capacity||''});
        if(opt.selected) text('limitsState','Параметры машины сохранены.');
    } catch {
        if(opt.selected) text('limitsState','Проверьте объём бака, резерв и число мест.');
    }
};
$("#cars").onchange = () => {
    loadLimits();
    const opt = $("#cars").selectedOptions[0];
    if (opt.dataset.rate) {
        fields.vehicle.value = opt.textContent;
        fields.fuel.value = opt.dataset.fuel;
        fields.consumption.value = opt.dataset.rate;
        fields.fuel.dispatchEvent(new Event("input", {bubbles:true}));
        calculate();
    }
};
bindSubmit({form,fields,defaults,n,text,basket,validPoints,current});
({points,aiImported}=initialRoute({points,copy,cities,city,fields,text}));
loadLimits();
const {planStops,renderTowns}=bindSuggestions({fields,n,text,cities,filters,current,reserve,showStop,changeCategories,calculate});
const card = $("#stopCard");
function mode(index = -1) {
    selected = index;
    $("#pickMode").hidden = index < 0;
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
    const savePlace = $("#savePlace");
    savePlace.textContent="☆ В избранное";
    savePlace.onclick = async () => {
        const name = ($("#customName").value.trim() || p.name).slice(0,140);
        try {
            await post('saved',{kind:'place',name,...destination()});
            if ($("#stopTitle").textContent===name) savePlace.textContent='✓ В избранном';
        } catch { savePlace.textContent='Не удалось сохранить. Повторить'; }
    };
    text("stopKind", p.kind);
    text("stopTitle", p.name);
    clearNearby();
    resetInspection();
    directory(p, custom, false);
    text("stopInfo", key && p.progress != null ? "≈ " + p.progress + " км от старта" : "");
    $("#features").replaceChildren();
    const catalog = $("#directory").dataset.gis === "1";
    $("#osmDetails").hidden = custom || catalog;
    $("#osmDetails").open = !catalog && !custom;
    if (!custom) details(p);
    else if (!catalog)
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
    add.hidden = now.hidden = !key;
    card.querySelector(".placeDialogFooter").hidden = !key && !err.textContent;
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
    if (catalog) inspectPlace(p, meta || (!custom ? {route:true} : {id:null}), item=>{ chosenPlace=item; savePlace.textContent="☆ В избранное"; });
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
if(config.place && !copy) {
    const place=JSON.parse(config.place);
    if(place) points[1]={name:place.name,lat:+place.lat,lon:+place.lon};
}
rows();
draw(points);
initMap(fromMap);
if (!copy && points.every(p => p.name && p.lat !== "" && p.lon !== "")) build();
else if (aiImported) {
    text("routeState", "Уточните место из рекомендации Алисы — выберите результат поиска или точку на карте.");
    const missing = points.findIndex(p => p.lat === "" && p.name);
    document.querySelectorAll("#points .way")[missing]?.querySelector("button")?.click();
}
bindWizard(form, validPoints);
function stay() {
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

