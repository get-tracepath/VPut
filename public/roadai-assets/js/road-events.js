import { $, post } from "./app.js";

export function bindRoadEvents(map, api) {
    const toggle=$("#gisEvents"), status=$("#gisEventStatus");
    let enabled=toggle.dataset.enabled==="1", generation=0, timer, markers=[];
    const clear=()=>{markers.forEach(m=>m.destroy());markers=[];};
    function schedule() {
        clearTimeout(timer);
        const current=++generation;
        if(!enabled)return;
        timer=setTimeout(()=>refresh(current),500);
    }
    async function refresh(current) {
        if(!enabled || current!==generation)return;
        const bounds=map.getBounds();
        const {southWest,northEast}=bounds;
        if(!Array.isArray(southWest)||!Array.isArray(northEast)){status.textContent="Не удалось определить область карты";return;}
        const [west,south]=southWest,[east,north]=northEast;
        if(map.getZoom()<10 || east-west>1 || north-south>1 || east<=west || north<=south){
            clear();status.textContent="Приблизьте карту";return;
        }
        status.textContent="Загружаем события…";
        try {
            const {items}=await post("incidents",{west,east,south,north});
            if(!enabled||current!==generation)return;
            clear();
            for(const p of items) {
                const b=document.createElement("button");
                b.type="button";b.className="gisMarker gisEventMarker";
                b.textContent=p.category===1?"⚠":p.category===8?"⛔":p.category===9?"🚧":"!";
                b.title=p.title;b.setAttribute("aria-label",p.title);
                b.onclick=e=>{
                    e.stopPropagation();
                    $("#roadEventTitle").textContent=p.title;
                    $("#roadEventText").textContent=[p.description,p.delay!==null?"Задержка: "+p.delay+" мин":""].filter(Boolean).join(" · ") || "Подробности не переданы.";
                    const dialog=$("#roadEvent");if(!dialog.open)dialog.showModal();
                };
                markers.push(new api.HtmlMarker(map,{coordinates:[p.lon,p.lat],html:b,interactive:true,anchor:[16,16]}));
            }
            status.textContent=items.length?"Событий: "+items.length:"Нет данных о событиях в этой области";
        }catch(e){if(enabled&&current===generation){clear();status.textContent=e.message;}}
    }
    if(enabled){toggle.setAttribute("aria-pressed","true");toggle.classList.add("dark");toggle.classList.remove("soft");map.once("styleload",schedule);}
    toggle.onclick=()=>{
        enabled=!enabled;toggle.setAttribute("aria-pressed",String(enabled));
        toggle.classList.toggle("dark",enabled);toggle.classList.toggle("soft",!enabled);
        if(enabled)schedule();
        else {generation++;clearTimeout(timer);clear();status.textContent="";}
    };
    map.on("moveend",schedule);
    map.on("destroy",()=>{enabled=false;generation++;clearTimeout(timer);markers=[];});
}
