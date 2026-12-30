import { $ } from "./app.js";
import { createMapGL, categoryOf, markerArt } from "./mapgl.js?v=8";
import { bindRoadEvents } from "./road-events.js?v=2";
import { bindMapSearch } from "./map-catalog.js?v=ui8";
let gis;
let clickPoint,
    others = [],
    stretches = [],
    crossings = [],
    map,
    line = [],
    points = [],
    items = [],
    select;
const box = $("#map"),
    note = $("#mapNote");
export function initMap(click) {
    clickPoint = click;
    const status = $("#mapStatus");
    status.setAttribute('aria-busy','true');
    if (box.dataset.gisKey) {
        const script = document.createElement("script");
        let failed = false;
        const fallback = (reason = "Не удалось запустить карту 2ГИС.") => {
            if (failed) return;
            failed = true;
            gis = null;
            $("#gisSearch").hidden = true;
            box.dataset.mode = "schematic";
            render(false);
            initYandex(click, reason + " ");
        };
        script.src = "https://mapgl.2gis.com/api/js/v1";
        script.async = true;
        const timeout = setTimeout(() => fallback("2ГИС не загрузился за 12 секунд."), 12000);
        script.onerror = () => { clearTimeout(timeout); fallback("Не удалось загрузить скрипт 2ГИС."); };
        script.onload = () => {
            clearTimeout(timeout);
            if (failed) return;
            try {
                box.replaceChildren();
                gis = createMapGL(box, box.dataset.gisKey, click, () => {
                    box.dataset.mode = "live";
                    status.removeAttribute('aria-busy');
                    status.hidden = true;
                    note.textContent = "2ГИС · нажмите на здание или место";
                    $("#gisSearch").hidden = false;
                    bindMapSearch(gis);
                    render(true);
                }, fallback, bindRoadEvents);
                box.dataset.mode = "live";
            } catch { fallback(); }
        };
        if (window.mapgl) script.onload();
        else document.head.append(script);
        return;
    }
    initYandex(click);
}
function initYandex(click, prefix = "") {
    const status = $("#mapStatus");
    status.hidden = false;
    const key = box.dataset.key;
    if (!key) {
        status.removeAttribute('aria-busy');
        status.textContent = note.textContent = prefix + "Ключ карты не задан. Показана схема без подложки.";
        return;
    }
    const script = document.createElement("script");
    script.src =
        "https://api-maps.yandex.ru/2.1/?apikey=" +
        encodeURIComponent(key) +
        "&lang=ru_RU";
    const timeout = setTimeout(() => script.onerror(), 15000);
    script.onerror = () => {
        clearTimeout(timeout);
        status.removeAttribute('aria-busy');
        status.textContent = note.textContent = prefix + "Карта не загрузилась. Проверьте ключ и домен.";
    };
    script.onload = () => {
        if (!window.ymaps) {
            script.onerror();
            return;
        }
        window.ymaps.ready(() => {
            try {
                box.replaceChildren();
                map = new ymaps.Map(
                    "map",
                    {
                        center: [57, 63],
                        zoom: 6,
                        controls: [
                            "searchControl",
                            "zoomControl",
                            "fullscreenControl",
                            "geolocationControl",
                            "typeSelector",
                            "trafficControl",
                        ],
                    },
                    { yandexMapDisablePoiInteractivity: false },
                );
                if (window.ResizeObserver) {
                    let resize;
                    new ResizeObserver(() => {
                        clearTimeout(resize);
                        resize = setTimeout(() => map?.container.fitToViewport(), 100);
                    }).observe(box);
                }
                map.events.add("click", (e) => {
                    if (e.get("target") !== map || !e.get("coords")) return;
                    click(e.get("coords"), map.getZoom());
                });
                box.dataset.mode = "live";
                clearTimeout(timeout);
                status.removeAttribute('aria-busy');
                status.hidden = !prefix;
                status.textContent = prefix + "Открыты Яндекс Карты.";
                render(true);
                note.textContent =
                    "Яндекс Карты · выберите метку для просмотра места";
            } catch {
                map = null;
                box.dataset.mode = "schematic";
                script.onerror();
                render(false);
            }
        });
    };
    document.head.append(script);
}
export function draw(
    p,
    l = [],
    fit = true,
    borders = [],
    segments = [],
    alternatives = [],
) {
    others = alternatives;
    stretches = segments.map((s) => ({
        coords: l.slice(s.start, s.end + 1),
        color: s.type === "traffic" ? "#d93846" : "#ec8a10",
    }));
    crossings = borders;
    points = p;
    line = l;
    items = [];
    render(fit);
}
export function markPaid(items) {
    stretches = items.map(s => ({coords:line.slice(s.start,s.end+1),color:"#ec8a10"}));
    render(false);
}
export function pins(list, choose) {
    items = list;
    select = choose;
    render(false);
}
export function focusPlace(p) {
    if (gis) gis.center(p);
    else map?.setCenter([p.lat, p.lon], 14);
}
function render(fit) {
    const coords = points
        .filter((p) => p.lat !== "" && p.lon !== "")
        .map((p) => [+p.lat, +p.lon]);
    if (gis) { gis.render({coords, points, line, others, stretches, crossings, items, select, fit}); return; }
    if (!map) {
        const canvas = document.createElement("canvas");
        canvas.width = 1000;
        canvas.height = 500;
        const c = canvas.getContext("2d");
        box.replaceChildren(canvas);
        const path = line.length ? line : coords;
        if (!path.length) return;
        const bounds = path.concat(...others);
        const a = bounds.map((p) => p[0]),
            b = bounds.map((p) => p[1]);
        const bottom = a.reduce((u, v) => Math.min(u, v)),
            left = b.reduce((u, v) => Math.min(u, v));
        const width = b.reduce((u, v) => Math.max(u, v)) - left,
            height = a.reduce((u, v) => Math.max(u, v)) - bottom;
        const scale = Math.min(
            860 / (width || 0.01),
            370 / (height * 1.8 || 0.01),
        );
        const xy = ([lat, lon]) => [
            500 + (lon - left - width / 2) * scale,
            250 - (lat - bottom - height / 2) * 1.8 * scale,
        ];
        function stroke(list, color, width) {
            c.beginPath();
            c.strokeStyle = color;
            c.lineWidth = width;
            c.lineCap = "round";
            c.lineJoin = "round";
            list.forEach((p) => c.lineTo(...xy(p)));
            c.stroke();
        }
        for (const other of others) stroke(other, "#9babc1", 6);
        c.beginPath();
        c.strokeStyle = "#0876dd";
        c.lineWidth = 7;
        if (!line.length) c.setLineDash([12, 10]);
        path.forEach((p) => c.lineTo(...xy(p)));
        c.stroke();
        for (const part of stretches) stroke(part.coords, part.color, 8);
        function dot(p, r, color) {
            c.beginPath();
            c.arc(...xy(p), r, 0, Math.PI * 2);
            c.fillStyle = color;
            c.fill();
        }
        items.forEach((p) =>
            dot(
                [p.lat, p.lon],
                8,
                { АЗС: "#cf680a", Отели: "#8451ce", Еда: "#ca3333" }[p.kind] ||
                    "#148459",
            ),
        );
        crossings.forEach((p) => {
            dot(p, 17, "#bd352a");
            const [x, y] = xy(p);
            c.fillStyle = "#fff";
            c.font = "bold 24px sans-serif";
            c.fillText("!", x - 4, y + 8);
        });
        canvas.onclick = (e) => {
            const r = canvas.getBoundingClientRect(),
                k = Math.min(r.width / 1000, r.height / 500);
            const x = (e.clientX - r.left - r.width / 2) / k + 500,
                y = (e.clientY - r.top - r.height / 2) / k + 250;
            let min = 18,
                chosen = -1;
            items.forEach((p, i) => {
                const [a, b] = xy([p.lat, p.lon]);
                const d = Math.hypot(x - a, y - b);
                if (d < min) {
                    min = d;
                    chosen = i;
                }
            });
            if (chosen >= 0) select(chosen);
            else if (clickPoint && x >= 0 && y >= 0 && x <= 1000 && y <= 500)
                clickPoint(
                    [
                        bottom + height / 2 + (250 - y) / scale / 1.8,
                        left + width / 2 + (x - 500) / scale,
                    ],
                    17,
                );
        };
        coords.forEach((p, i) => {
            dot(p, 17, "white");
            dot(p, 12, i ? "#fa3860" : "#0876dd");
        });
        c.fillStyle = "#455666";
        c.font = "23px sans-serif";
        c.fillText(
            line.length ? "Схема маршрута" : "Схема точек · путь не рассчитан",
            24,
            475,
        );
        return;
    }
    map.geoObjects.removeAll();
    for (const other of others)
        map.geoObjects.add(
            new ymaps.Polyline(
                other,
                {},
                {
                    strokeColor: "#97a8be",
                    strokeWidth: 5,
                    interactivityModel: "default#transparent",
                },
            ),
        );
    if (line.length)
        map.geoObjects.add(
            new ymaps.Polyline(
                line,
                {},
                {
                    strokeColor: "#0075e7",
                    strokeWidth: 6,
                    interactivityModel: "default#transparent",
                },
            ),
        );
    for (const part of stretches)
        map.geoObjects.add(
            new ymaps.Polyline(
                part.coords,
                {},
                {
                    strokeColor: part.color,
                    strokeWidth: 8,
                    interactivityModel: "default#transparent",
                },
            ),
        );
    coords.forEach((xy, i) =>
        map.geoObjects.add(
            new ymaps.Placemark(
                xy,
                { iconContent: String(i + 1) },
                { preset: "islands#blueCircleIcon" },
            ),
        ),
    );
    crossings.forEach((p) =>
        map.geoObjects.add(
            new ymaps.Placemark(
                p,
                {
                    iconContent: "!",
                    hintContent: "Возможное пересечение границы",
                },
                { preset: "islands#redCircleIcon", zIndex: 2000 },
            ),
        ),
    );
    if (fit && coords.length > 1)
        map.setBounds(map.geoObjects.getBounds(), {
            checkZoomRange: true,
            zoomMargin: 35,
        });
    const clusterLayout = ymaps.templateLayoutFactory.createClass('<div class="poiSymbol yandexGroup"></div>', {
        build() {
            clusterLayout.superclass.build.call(this);
            const members = this.getData().geoObject.getGeoObjects();
            const counts = {};
            for (const mark of members) {
                const kind = mark.properties.get("category");
                counts[kind] = (counts[kind] || 0) + 1;
            }
            const art = markerArt(counts, members.length);
            const node = this.getParentElement().querySelector(".yandexGroup");
            node.innerHTML = art.html;
            node.style.backgroundColor = art.color;
            node.title = art.label;
        },
    });
    const cluster = new ymaps.Clusterer({
        clusterIconLayout: clusterLayout,
        clusterIconShape: {type:"Circle", coordinates:[0,0], radius:23},
        gridSize: 64,
        clusterDisableClickZoom: false,
    });
    const styles = {
        АЗС: "orange",
        Магазины: "green",
        Отели: "violet",
        Еда: "red",
        Виды: "blue",
        Курорты: "darkGreen",
    };
    cluster.add(
        items.map((p, i) => {
            const mark = new ymaps.Placemark(
                [p.lat, p.lon],
                {
                    category: categoryOf(p),
                    iconContent: {
                        АЗС: "АЗС",
                        Магазины: "М",
                        Отели: "H",
                        Еда: "Е",
                        Виды: "В",
                        Курорты: "К",
                    }[p.kind],
                },
                { preset: "islands#" + styles[p.kind] + "StretchyIcon" },
            );
            mark.events.add("click", (e) => {
                e.stopPropagation();
                e.preventDefault();
                select(i);
            });
            return mark;
        }),
    );
    if (items.length) map.geoObjects.add(cluster);
}
