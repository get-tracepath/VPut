import { $, post } from "./app.js";
import { renderPlace } from "./place-card.js?v=ui6";
const node = (tag, text) => {const e=document.createElement(tag); e.textContent=text; return e;};
let inspection = 0;
export function bindMapSearch(map) {
    const root = $("#gisResults"), field = $("#gisQuery"), button = $("#gisFind");
    let version = 0, timer;
    async function search(action = 'search') {
        clearTimeout(timer);
        const q=field.value.trim();
        if (q.length<2) return;
        const current=++version, [lat,lon]=map.getCenter();
        root.hidden=false;
        root.textContent="Поиск…";
        button.disabled=true;
        try {
            const {items}=await post("map-catalog",{action,q,lat,lon});
            if(current!==version)return;
            root.replaceChildren();
            if(!items.length) root.textContent="Ничего не найдено.";
            for(const p of items) {
                const b=node("button","");b.append(node("strong",p.name),node("small",p.address||p.category||""));
                b.type="button"; b.className="soft";
                b.onclick=()=>{clearTimeout(timer);version++;button.disabled=false;root.hidden=true;map.select(p);};
                root.append(b);
            }
        } catch(e) {if(current===version)root.textContent=e.message;}
        finally {if(current===version)button.disabled=false;}
    }
    button.onclick=()=>search();
    field.oninput=()=>{ clearTimeout(timer); version++; button.disabled=false; root.hidden=true; if(field.value.trim().length>=3) timer=setTimeout(()=>search('suggest'),650); };
    field.onkeydown=e=>{if(e.key==="Enter"){e.preventDefault();search();}if(e.key==="Escape"){clearTimeout(timer);version++;button.disabled=false;root.hidden=true;}};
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
    function display(item, alternatives=[], back=null) {
        if(!valid())return;
        const name=item.type==="building"?item.address||item.name:item.name;
        $("#stopTitle").textContent=name;
        $("#stopKind").textContent=item.category || (item.type==="building"?"Здание":p.kind);
        $("#customName").value=name.slice(0,140);
        selectPoint(item);
        card.querySelector(".placeDialogScroll").scrollTop=0;
        $("#customLabel").style.display="none";
        $("#osmDetails").hidden=true;
        renderPlace(root,item,{
            select: next=>display(next, alternatives, item.type==="building" ? ()=>display(item,alternatives) : null), back, alternatives, route:meta.route, summary:$("#placeSummary"),
            building:async()=>{
                if(!tenants.has(item.id)){
                    const result=await post("map-catalog",{action:"building",id:item.id,lat:item.lat,lon:item.lon});
                    tenants.set(item.id,result.items);
                }
                return tenants.get(item.id);
            }, valid,
        });
    }
    const tenants = new Map();
    try {
        if(meta.route) {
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
        if(meta.item) return display(meta.item);
        fallback(e.message);
        const retry=node("button","Повторить запрос");retry.type="button";retry.className="soft";
        retry.onclick=()=>inspectPlace(p,meta,selectPoint);root.append(retry);
    }}
}

