import { $, post } from "./app.js";
import { renderPlace } from "./place-card.js?v=ui5";
const node = (tag, text) => {const e=document.createElement(tag); e.textContent=text; return e;};
let inspection = 0;
export function bindMapSearch(map) {
    const root = $("#gisResults"), field = $("#gisQuery"), button = $("#gisFind");
    let version = 0, timer, matches = [], area;
    const select = p => {
        clearTimeout(timer);
        version++;
        button.disabled = false;
        root.hidden = true;
        map.select(p);
    };
    function actionButton(label, fn) {
        const el = node('button',label);
        el.type = 'button';
        el.className = 'soft';
        el.onclick = fn;
        root.append(el);
        return el;
    }
    async function search(action = 'search', page = 1) {
        clearTimeout(timer);
        const q = field.value.trim();
        if (q.length < 2) return;
        refresh.hidden = true;
        const current = ++version, [lat,lon] = map.getCenter();
        const local = action === 'search';
        if (page === 1) {
            area = {...map.bounds()};
            matches = [];
            map.results([],select);
        }
        root.hidden = false;
        root.textContent = 'Поиск…';
        button.disabled = true;
        try {
            const {items} = await post('map-catalog',{action,q,lat,lon,...(local ? {bounds:area,page} : {})});
            if (current !== version) return;
            root.replaceChildren();
            const known = new Set(matches.map(p=>p.id || p.name+p.lat+p.lon));
            const fresh = items.filter(p=>!known.has(p.id || p.name+p.lat+p.lon));
            matches.push(...fresh.map(p => ({...p, query:q})));
            if (local) {
                map.results(matches,select);
                actionButton(matches.length ? 'На карте · '+matches.length+'   Свернуть ↑' : 'Здесь ничего не найдено · Скрыть',()=>root.hidden=true);
            }
            for (const p of matches) {
                const b = actionButton('',()=>select(p));
                b.append(node('strong',p.name),node('small',[p.address || p.category, p.distance+' м'].filter(Boolean).join(' · ')));
            }
            if (local && fresh.length && items.length === 10 && page < 50)
                actionButton('Показать ещё',()=>search(action,page+1));
            if (local) actionButton('Искать по городу или адресу',()=>search('suggest'));
            else actionButton('Искать организации в этой области',()=>search());
        } catch(e) { if (current === version) root.textContent = e.message; }
        finally { if (current === version) button.disabled = false; }
    }
    const refresh = node("button","Искать здесь");
    refresh.type = "button";
    refresh.id = "gisRefresh";
    refresh.hidden = true;
    root.after(refresh);
    map.onMove(() => {
        if (!area || !field.value.trim()) return;
        const b = map.bounds();
        const moved = Object.keys(b).some(k => Math.abs(b[k] - area[k]) > 0.0001);
        refresh.hidden = !moved;
        if (moved) root.hidden = true;
    });
    const charging = $("#findCharging");
    if (charging) {
        charging.hidden = false;
        charging.onclick = () => {
            $("#planner").dispatchEvent(new CustomEvent("sheet-change", {detail:0}));
            field.value = "Зарядные станции для электромобилей";
            field.dispatchEvent(new Event("input"));
        };
    }
    refresh.onclick = button.onclick = () => search();
    field.oninput = () => {
        clearTimeout(timer);
        version++;
        button.disabled = false;
        area = null;
        refresh.hidden = true;
        root.replaceChildren();
        root.hidden = true;
        map.results([],select);
        if (field.value.trim().length >= 3) timer = setTimeout(()=>search(),750);
    };
    field.onfocus = () => {
        if (!field.value.trim()) {
            root.replaceChildren();
            for (const q of ["АЗС","Кафе","Отели","Автомойки","Зарядные станции для электромобилей"]) {
                actionButton(q, () => { field.value = q; search(); });
            }
        }
        root.hidden = !root.childNodes.length;
    };
    document.addEventListener("pointerdown", e => {
        if (!root.parentElement.contains(e.target)) root.hidden = true;
    });
    field.onkeydown = e => {
        if (e.key === 'Enter') { e.preventDefault(); search(); }
        if (e.key === 'Escape') { clearTimeout(timer); version++; button.disabled=false; root.hidden=true; }
    };
    $("#gisTilt").onclick=()=>map.tilt();
    $("#gisLocate").onclick=()=>{
        if(!navigator.geolocation){root.hidden=false;root.textContent="Геолокация недоступна.";return;}
        navigator.geolocation.getCurrentPosition(p=>map.center({lat:p.coords.latitude,lon:p.coords.longitude}),()=>{root.hidden=false;root.textContent="Не удалось определить местоположение.";},{timeout:10000});
    };
}
export function resetInspection() {
    inspection++;
    const root=$("#mapObject"); root.hidden=true; root.replaceChildren();
    const summary=$("#placeSummary"); summary.hidden=true; summary.replaceChildren();
}
export async function inspectPlace(p, meta, selectPoint = () => {}) {
    const current=++inspection, root=$("#mapObject"), card=$("#stopCard");
    root.hidden=false;
    const status=node("p","Загрузка данных 2ГИС…");
    root.replaceChildren(status);
    const valid=()=>current===inspection && card.open;
    const fallback=(message)=>{
        status.textContent=message;
        if(meta.route) $("#osmDetails").hidden=false;
    };
    function display(item, alternatives=[]) {
        if(!valid())return;
        const name=item.type==="building"?item.address||item.name:item.name;
        $("#stopTitle").textContent=name;
        $("#stopKind").textContent=item.category || (item.type==="building"?"Здание":p.kind);
        $("#customName").value=name.slice(0,140);
        selectPoint(item);
        $("#osmDetails").hidden=true;
        renderPlace(root,item,{
            select: next=>display(next,alternatives), alternatives, route:meta.route, summary:$("#placeSummary"),
            building:async()=>{
                const result=await post("map-catalog",{action:"building",id:item.id,lat:p.lat,lon:p.lon});
                return result.items;
            }, valid,
        });
    }
    try {
        if(meta.route && !meta.id) {
            const {items}=await post("directory",{source:"2gis",lat:p.lat,lon:p.lon,kind:p.kind,ref:null});
            if(!valid())return;
            if(!items.length){fallback("Организации 2ГИС рядом не найдены.");return;}
            display(items[0],items);
            return;
        }
        const {items}=await post("map-catalog",{action:"inspect",id:meta.id??null,lat:p.lat,lon:p.lon});
        if(!valid())return;
        if(items.length)display(items[0]);
        else if(meta.item)display(meta.item);
        else fallback("Адрес не найден. Можно выбрать точку по координатам.");
    }catch(e){if(valid()){
        fallback(e.message);
        const retry=node("button","Повторить запрос");retry.type="button";retry.className="soft";
        retry.onclick=()=>inspectPlace(p,meta,selectPoint);root.append(retry);
    }}
}
