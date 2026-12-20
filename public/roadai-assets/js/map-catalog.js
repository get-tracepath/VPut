import { $, post } from "./app.js";
import { business } from "./directory.js?v=gis2";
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
                const b=node("button",p.name+(p.address?" · "+p.address:""));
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
}
export async function inspectPlace(p, meta) {
    const current=++inspection, root=$("#mapObject"), card=$("#stopCard");
    root.hidden=false;
    const status=node("p","Загрузка данных 2ГИС…");
    root.replaceChildren(status);
    const valid=()=>current===inspection && card.open;
    function display(item) {
        if(!valid())return;
        root.replaceChildren();
        const title=node("strong",item.name);
        root.append(title);
        if(item.address)root.append(node("p",item.address));
        p.name=(item.type==="building"?item.address||item.name:item.name).slice(0,140);
        $("#stopTitle").textContent=p.name;
        $("#customName").value=p.name;
        if(item.type==="branch"){
            const info=business(item);info.open=true;root.append(info);
        }
        if(item.type==="building" && item.id){
            const b=node("button","Организации в здании");
            b.type="button";b.className="soft";root.append(b);
            b.onclick=async()=>{
                b.disabled=true;
                root.querySelector(".gisBuildingList")?.remove();
                const list=node("div","Загрузка…");list.className="gisBuildingList";root.append(list);
                try {
                    const {items}=await post("map-catalog",{action:"building",id:item.id,lat:p.lat,lon:p.lon});
                    if(!valid())return;
                    list.replaceChildren(...items.map(business));
                    if(!items.length)list.textContent="В справочнике нет организаций для этого здания.";
                    b.remove();
                }catch(e){if(valid()){list.textContent=e.message;b.disabled=false;}}
            };
        }
        if(item.type==="building" && item.id){
            const link=node("a","Полная карточка здания в 2ГИС ↗");
            link.href="https://2gis.ru/geo/"+item.id;link.target="_blank";link.rel="noopener noreferrer";root.append(link);
        }
        root.append(node("small","Источник: 2ГИС"));
    }
    try {
        if(meta.route) {
            $("#stopTitle").textContent=p.kind+" · рядом с маршрутом";
            const {items}=await post("directory",{source:"2gis",lat:p.lat,lon:p.lon,kind:p.kind,ref:null});
            if(!valid())return;
            if(!items.length){$("#stopTitle").textContent=p.name;status.textContent="2ГИС не нашёл организации рядом с этой остановкой.";return;}
            root.replaceChildren(node("strong","Организации рядом с остановкой"), ...items.map(business));
            root.querySelector("details").open=true;
            return;
        }
        if(meta.item && meta.item.type !== "branch"){display(meta.item);return;}
        const {items}=await post("map-catalog",{action:"inspect",id:meta.id??null,lat:p.lat,lon:p.lon});
        if(!valid())return;
        if(items.length)display(items[0]);
        else if(meta.item)display(meta.item);
        else status.textContent="Адрес не найден. Можно выбрать точку по координатам.";
    }catch(e){if(valid()){
        if(meta.route)$("#stopTitle").textContent=p.name;
        status.textContent=e.message;
        const retry=node("button","Повторить запрос");retry.type="button";retry.className="soft";
        retry.onclick=()=>inspectPlace(p,meta);root.append(retry);
    }}
}
