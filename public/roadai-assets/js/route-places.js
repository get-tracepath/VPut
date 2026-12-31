// Keep successful sections visible during a retry. Replace stale sections as a unit.
export function routeResults(parts) {
    const sections = new Map();
    const pending = new Set(parts);
    const stale = new Map();
    const identity = p => [p.lat, p.lon, p.kind].join(":");
    return {
        pending,
        get staleSince() {
            return [...stale.values()].sort()[0];
        },
        receive(part, data) {
            const partial = data.partial_update ?? data.offline;
            if (partial) {
                // Incomplete replies may cover different stops even with identical counts.
                const merged = new Map();
                for (const p of sections.get(part) || []) merged.set(identity(p), p);
                for (const p of data.items) merged.set(identity(p), p);
                sections.set(part, [...merged.values()]);
                if (data.stale_since && (!stale.has(part) || stale.get(part) > data.stale_since))
                    stale.set(part, data.stale_since);
            } else {
                pending.delete(part);
                stale.delete(part);
                sections.set(part, data.items);
            }
            const seen = new Map();
            for (const places of sections.values()) {
                for (const p of places) {
                    const key = identity(p);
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
