// VPut uses [lat, lon]; MapGL uses [lon, lat].
export const lngLat = ([lat, lon]) => [lon, lat];
export function objectId(event) {
    for (const raw of [event.targetData?.id,event.target?.id]) {
        if(typeof raw !== "string") continue;
        const id=raw.split("_",1)[0];
        if(/^\d{1,24}$/.test(id))return id;
    }
    return null;
}
// Only static artwork enters the SVG. Provider labels are used for matching, never as HTML.
const artwork = {
    АЗС: ["#1764bd","M3 21h12M5 21V4a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v17M5 10h8m0 3h2a2 2 0 0 1 2 2v3a2 2 0 0 0 4 0V8l-4-4m1 1v4a1 1 0 0 0 1 1h2"],
    Отели: ["#754dcc","M2 5v15m20 0v-8a3 3 0 0 0-3-3h-7v7M2 16h20M6 11a2 2 0 1 0 4 0 2 2 0 1 0-4 0"],
    Еда: ["#c56117","M4 3v6a4 4 0 0 0 8 0V3M8 3v18m12 0V3c-3 1-5 5-5 11h5"],
    Магазины: ["#047759","M4 8h16l1 13H3L4 8Zm4 2V6a4 4 0 1 1 8 0v4"],
    Виды: ["#357947","M3 7h4l2-3h6l2 3h4v13H3zM8 13a4 4 0 1 0 8 0 4 4 0 1 0-8 0"],
    Курорты: ["#007b94","M3 21h18M5 17l6-9 4 6 2-3 4 6H5ZM3 6a2 2 0 1 0 4 0 2 2 0 1 0-4 0"],
    Автомойки: ["#047caa","M3 18v-5l3-6h12l3 6v5H3Zm0-5h18M6 18v2m12-2v2M8 2v2m4-2v2m4-2v2M6 15.5h1m10 0h1"],
    Аптеки: ["#19784a","M9 3h6v6h6v6h-6v6H9v-6H3V9h6z"],
    Места: ["#126a65","M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0M9 10a3 3 0 1 0 6 0 3 3 0 1 0-6 0"],
};
export function categoryOf(item) {
    for (const raw of [item.kind, item.category, item.query, item.name]) {
        if (!raw) continue;
        if (Object.hasOwn(artwork, raw)) return raw;
        if (/азс|заправ|агзс|fuel|бензин/iu.test(raw)) return "АЗС";
        if (/мойк|автомо|car wash/iu.test(raw)) return "Автомойки";
        if (/отел|гостиниц|хостел|апартамент|hotel/iu.test(raw)) return "Отели";
        if (/кафе|кофе|ресторан|столов|пицц|бар|булочн|пекарн|еда|fast food/iu.test(raw)) return "Еда";
        if (/магазин|маркет|продукт/iu.test(raw)) return "Магазины";
        if (/смотров|виды|достоприм/iu.test(raw)) return "Виды";
        if (/отдых|курорт|базы|кемпинг/iu.test(raw)) return "Курорты";
        if (/аптек/iu.test(raw)) return "Аптеки";
    }
    return "Места";
}

export function markerArt(counts, count) {
    const kinds = Object.keys(counts).sort((a,b) => counts[b]-counts[a] || a.localeCompare(b));
    const label = kinds.map(k => k + " · " + counts[k]).join(", ");
    const icons = kinds.slice(0,2).map(k =>
        `<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path d="${artwork[k][1]}"/></svg>`
    ).join("");
    const badge = count > 1 ? `<b aria-hidden="true">${count}</b>` : "";
    return {html:icons+badge, color:artwork[kinds[0]][0], label};
}

// World pixels keep cells stable while the camera pans. Only visible cells get DOM nodes.
export function groupPlaces(items, zoom, bounds) {
    const groups = new Map();
    const scale = 256 * 2 ** Math.floor(zoom);
    // Halving cell widths at each zoom only splits clusters, never joins neighbours.
    const size = 72;
    for (const [index, item] of items.entries()) {
        const lat = +item.lat, lon = +item.lon;
        if (!Number.isFinite(lat) || !Number.isFinite(lon)) continue;
        if (bounds) {
            const {southWest:[w,s], northEast:[e,n]} = bounds;
            if (lat < s || lat > n || (w <= e ? lon < w || lon > e : lon < w && lon > e)) continue;
        }
        const x = scale * (lon + 180) / 360;
        const y = scale * (1 - Math.asinh(Math.tan(lat * Math.PI / 180)) / Math.PI) / 2;
        const key = zoom >= 18 ? index : Math.floor(x / size) + ':' + Math.floor(y / size);
        let group = groups.get(key);
        if (!group) {
            group = {lat, lon, index, item, count:0, counts:{}};
            groups.set(key, group);
        }
        const kind = categoryOf(item);
        group.counts[kind] = (group.counts[kind] || 0) + 1;
        group.count++;
        group.lat += (lat - group.lat) / group.count;
        group.lon += (lon - group.lon) / group.count;
    }
    return [...groups.values()];
}

export function createMapGL(box, key, click, ready, fail, bindRoadEvents = () => {}) {
    const api = window.mapgl;
    const map = new api.Map(box, {
        key, center: [65.534, 57.153], zoom: 13,
        zoomControl: "topRight", trafficControl: "topRight", trafficOn: true,
        floorControl: "topRight", enableTrackResize: true,
        copyright: "bottomLeft",
    });
    let lastMarkerClick=0, choosePlace;
    let overlays = [], placeOverlays = new Map(), routeLine, routePoints, dead = false, picked = null, timer;
    const stop = () => {
        if (dead) return;
        dead = true;
        clearTimeout(timer);
        map.destroy();
        fail();
    };
    timer = setTimeout(stop, 15000);
    map.on("styleloaderror", stop);
    map.once("styleload", () => { if (!dead) { clearTimeout(timer); ready(); } });
    map.on("click", e => {
        if (!Array.isArray(e.lngLat)) return;
        const id = objectId(e);
        map.setSelectedObjects(e.target?.id ? [e.target.id] : []);
        setTimeout(() => { if (!dead && Date.now()-lastMarkerClick>100) click(lngLat(e.lngLat), map.getZoom(), { id }); }, 0);
    });
    function center(p) { map.setCenter([p.lon, p.lat]); map.setZoom(17); }
    function marker(coords, title, action) {
        const node = document.createElement("button");
        node.type = "button";
        node.className = "gisMarker";
        node.textContent = title;
        node.setAttribute("aria-label", title);
        node.addEventListener("click", e => { e.stopPropagation(); action(); });
        const mark = new api.HtmlMarker(map, { coordinates: lngLat(coords), html: node, interactive: true, anchor:[16,16] });
        overlays.push(mark);
    }
    let routeItems = [], localItems = [], pickLocal;
    function paintPlaces() {
        if (dead) return;
        const zoom = map.getZoom?.() ?? 16;
        const next = new Map();
        const all = localItems.concat(routeItems);
        for (const g of groupPlaces(all, zoom, map.getBounds?.())) {
            const p = g.item, cluster = g.count > 1;
            const size = cluster ? (zoom < 11 ? 46 : 38) : zoom < 12 ? 36 : 32;
            const art = markerArt(g.counts, g.count);
            const key = [g.lat,g.lon,art.label,p.id,p.name,g.count,size].join(':');
            let entry = placeOverlays.get(key);
            if (!entry) {
                const node = document.createElement("button");
                node.type = "button";
                node.className = "gisMarker gisPoiMarker poiSymbol";
                node.innerHTML = art.html;
                Object.assign(node.style, {backgroundColor:art.color, width:size+"px", height:size+"px"});
                node.title = cluster ? art.label : p.name || art.label;
                node.setAttribute("aria-label", (cluster ? "Приблизить · " : "") + node.title);
                const mark = new api.HtmlMarker(map, {coordinates:[g.lon,g.lat],html:node,interactive:true,anchor:[size/2,size/2]});
                entry = {mark};
                node.addEventListener("click", e => {
                    e.stopPropagation();
                    lastMarkerClick = Date.now();
                    if (cluster) {
                        map.setCenter([g.lon,g.lat]);
                        map.setZoom(Math.min(18,Math.floor(map.getZoom())+1));
                    } else if (entry.index < localItems.length) pickLocal(localItems[entry.index]);
                    else choosePlace?.(entry.index-localItems.length);
                });
            }
            entry.index = g.index;
            next.set(key,entry);
        }
        for (const [key,entry] of placeOverlays) if (!next.has(key)) entry.mark.destroy();
        placeOverlays = next;
    }
    map.on("moveend", paintPlaces);
    function render({coords, points, line, others, stretches, crossings, items, select, fit}) {
        if (dead) return;
        const routeChanged = routeLine !== line || routePoints !== points || fit;
        if (routeChanged) {
        routeLine = line; routePoints = points;
        overlays.forEach(o => o.destroy());
        overlays = [];
        function stroke(path, color, width) {
            if (path.length > 1) overlays.push(new api.Polyline(map, {
                coordinates: path.map(lngLat), color, width, interactive: false,
            }));
        }
        others.forEach(p => stroke(p, "#97a8be", 5));
        stroke(line, "#0075e7", 6);
        stretches.forEach(p => stroke(p.coords, p.color, 8));
        points.filter(p => p.lat !== "" && p.lon !== "").forEach((p,i) =>
            marker([+p.lat,+p.lon], String(i+1), () => click([+p.lat,+p.lon], map.getZoom(), {name:p.name})));
        crossings.forEach(p => marker(p, "⚠", () => click(p, map.getZoom(), {name:"Пересечение границы"})));
        }
        choosePlace = select;
        routeItems = items;
        paintPlaces();
        const bounds = line.length ? line.concat(...others) : coords;
        if (fit && bounds.length > 1) {
            const b = bounds.reduce((b,[lat,lon])=>({southWest:[Math.min(b.southWest[0],lon),Math.min(b.southWest[1],lat)],northEast:[Math.max(b.northEast[0],lon),Math.max(b.northEast[1],lat)]}),{southWest:[Infinity,Infinity],northEast:[-Infinity,-Infinity]});
            map.fitBounds(b, {padding:{top:130,bottom:70,left:50,right:50}});
        } else if (fit && bounds.length === 1) center({lat:bounds[0][0],lon:bounds[0][1]});
    }
    const toolbar = box.parentElement.querySelector(".mapToolbar");
    let controlContainer, dock, tools;
    function positionControls(){
        map.setControlsLayoutPadding({top:toolbar.offsetHeight+22});
        if(!controlContainer || !dock || !tools || !Number.isFinite(box.clientWidth))return;
        const compact=box.clientWidth<600 || box.clientHeight<480;
        const target=compact?dock:controlContainer;
        if(tools.parentElement!==target && typeof target.append==="function")target.append(tools);
        if(controlContainer.style)controlContainer.style.display=compact?"none":"";
    }
    const observer = new ResizeObserver(positionControls);
    observer.observe(toolbar);
    observer.observe(box);
    positionControls();
    // Native controls are registered by Map first; append our tools to the same stack.
    tools = box.parentElement.querySelector("#gisTools");
    dock = box.parentElement.querySelector("#mobileToolsDock");
    if (tools && typeof api.Control === "function") {
        const control = new api.Control(map, "", {position:"topRight"});
        controlContainer=control.getContainer();
        controlContainer.append(tools);
        positionControls();
        tools.hidden = false;
        map.on("destroy", () => { tools.hidden = true; box.parentElement?.append(tools); });
    }
    bindRoadEvents(map,api);
    map.on("destroy", () => observer.disconnect());
    return {render, center,
        onMove(callback) { map.on("moveend",callback); },
        bounds() {
            const {southWest:[west,south],northEast:[east,north]} = map.getBounds();
            return {west,south,east,north};
        },
        results(list, select) {
            picked?.destroy();
            picked = null;
            localItems = list;
            pickLocal = select;
            paintPlaces();
        },
        getCenter: () => lngLat(map.getCenter()), tilt: () => map.setPitch(map.getPitch() > 0 ? 0 : 45), select(p) {
        center(p);
        map.setSelectedObjects(p.id ? [p.id] : []);
        picked?.destroy();
        picked = new api.Marker(map, {coordinates:[p.lon,p.lat]});
        click([p.lat,p.lon], map.getZoom(), {item:p,id:p.id});
    }};
}
