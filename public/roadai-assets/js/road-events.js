import { $, post } from "./app.js";

export function bindRoadEvents(map, api) {
    const toggle=$("#gisEvents"), status=$("#gisEventStatus");
    let enabled=toggle.dataset.enabled==="1", generation=0, timer, markers=[], busy=false, nextAt=0, lastBox="", lastSuccess=0;
    const clear=()=>{markers.forEach(m=>m.destroy());markers=[];};
    function schedule() {
        clearTimeout(timer);
        const current=++generation;
        if(!enabled)return;
        timer=setTimeout(()=>refresh(current),Math.max(800,nextAt-Date.now()));
    }
    async function refresh(current) {
        if(!enabled || current!==generation)return;
        if(busy){timer=setTimeout(()=>refresh(current),800);return;}
        const bounds=map.getBounds();
        const {southWest,northEast}=bounds;
        if(!Array.isArray(southWest)||!Array.isArray(northEast)){status.textContent="Не удалось определить область карты";return;}
        const [west,south]=southWest,[east,north]=northEast;
        if(map.getZoom()<10 || east-west>1 || north-south>1 || east<=west || north<=south){
            clear();lastBox="";status.textContent="Приблизьте карту";return;
        }
        const box=[Math.floor(west*50)/50,Math.floor(south*50)/50,Math.ceil(east*50)/50,Math.ceil(north*50)/50];
        if(box[2]-box[0]>1 || box[3]-box[1]>1) {box.splice(0,4,west,south,east,north);}
        const signature=box.join(",");
        if(signature===lastBox && Date.now()-lastSuccess<60000)return;
        if(Date.now()<nextAt){timer=setTimeout(()=>refresh(current),nextAt-Date.now());return;}
        busy=true; nextAt=Date.now()+6500;
        status.textContent="Загружаем события…";
        try {
            const {items}=await post("incidents",{west:box[0],south:box[1],east:box[2],north:box[3]});
            if(!enabled||current!==generation)return;
            clear(); lastBox=signature; lastSuccess=Date.now();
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
        }catch(e){
            if(e.status===429) nextAt=Date.now()+Math.max(60,e.retryAfter||60)*1000;
            else nextAt=Math.max(nextAt,Date.now()+15000);
            if(enabled && (e.status===429 || current===generation)){status.textContent=e.status===429?"Пауза: лимит событий. Обновим автоматически.":e.message; if(e.status===429)schedule();}
        }finally{busy=false;}
    }
    if(enabled){toggle.setAttribute("aria-pressed","true");toggle.classList.add("dark");toggle.classList.remove("soft");map.once("styleload",schedule);}
    toggle.onclick=()=>{
        enabled=!enabled;toggle.setAttribute("aria-pressed",String(enabled));
        toggle.classList.toggle("dark",enabled);toggle.classList.toggle("soft",!enabled);
        if(enabled)schedule();
        else {generation++;clearTimeout(timer);clear();lastBox="";status.textContent="";}
    };
    map.on("moveend",schedule);
    map.on("destroy",()=>{enabled=false;generation++;clearTimeout(timer);markers=[];});
}
