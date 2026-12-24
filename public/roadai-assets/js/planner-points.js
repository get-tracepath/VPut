import {$,post} from './app.js';

export function renderPoints({points,cities,city,selected,mode,clearSelection,rows,invalidate,build,calculate}) {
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
        let lookupRequest;
        name.oninput = () => {
            lookupRequest?.abort();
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
            lookupRequest=new AbortController();
            try {
                const {items} = await post("map-catalog", {action:"search", q:query, lat:+origin.lat, lon:+origin.lon},lookupRequest.signal);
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
                        clearSelection();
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
            if (selected !== i)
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
                clearSelection();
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
