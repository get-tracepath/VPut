export function initialRoute({points,copy,cities,city,fields,text}) {
    let aiImported=false;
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
                const settings = JSON.parse(sessionStorage.getItem('roadAI.settings') || '{}');
                if (Number.isInteger(settings?.crew) && settings.crew >= 1 && settings.crew <= 20) fields.crew.value = settings.crew;
                if (/^\d{4}-\d\d-\d\d$/.test(settings?.departure) && settings.departure >= fields.departure.min) {
                    fields.departure.value = settings.departure;
                }
                const avoid = document.getElementById('avoid');
                if (settings?.avoid && avoid) {
                    if (avoid.disabled) {
                        const warning = document.createElement('p');
                        warning.className = 'notice';
                        warning.textContent = 'Объезд платных дорог недоступен. Проверьте маршрут перед выездом.';
                        avoid.closest('label').after(warning);
                    } else avoid.checked = true;
                }
            }
        } catch { /* Invalid draft: leave the normal planner available. */ }
        finally { sessionStorage.removeItem("roadAI.settings"); sessionStorage.removeItem("roadAI.points"); }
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
                {points = [city(from), city(to)]; if(date && date>=fields.departure.min)fields.departure.value=date;}
        } catch { /* Discard malformed landing-page state. */ } finally {
            sessionStorage.removeItem("atlas.start");
        }
    }
    return {points,aiImported};
}
