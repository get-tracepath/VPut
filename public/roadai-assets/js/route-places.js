// Keep successful sections visible during a retry. Replace stale sections as a unit.
export function routeResults(parts) {
    const sections = new Map();
    const pending = new Set(parts);
    return {
        pending,
        receive(part, data) {
            if (!data.offline) pending.delete(part);
            if (!data.offline || !sections.has(part) || data.items.length > sections.get(part).length)
                sections.set(part, data.items);
            const seen = new Map();
            for (const places of sections.values()) {
                for (const p of places) {
                    const key = [p.lat, p.lon, p.kind].join(":");
                    const old = seen.get(key);
                    if (!old || p.offset < old.offset) seen.set(key, p);
                }
            }
            return [...seen.values()].sort((a,b) => a.progress - b.progress);
        },
    };
}

export function placeCount(n) {
    const last = n % 10, teen = n % 100 >= 11 && n % 100 <= 14;
    if (!teen && last === 1) return "Найдено " + n + " место";
    return "Найдено " + n + (!teen && last >= 2 && last <= 4 ? " места" : " мест");
}
