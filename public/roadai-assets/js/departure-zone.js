const normalize = name => (name || "").toLowerCase().trim().replace(/^г\.?\s+/, "").replaceAll("ё", "е");

export function departureResolver(groups, cities, profile) {
    const zones = new Map(), locations = [];
    for (const [zone, names] of Object.entries(groups)) {
        for (const name of names) {
            zones.set(normalize(name), zone);
            if (cities[name]) locations.push([...cities[name], zone]);
        }
    }
    const home = zones.get(normalize(profile));
    return (point, device) => {
        const city = zones.get(normalize(point.name));
        if (city) return {zone: city, source: "по городу выезда"};
        // For a pin or an address only use nearby cities. Avoid guessing across zone boundaries.
        if (point.lat !== "" && point.lon !== "" && point.lat != null && point.lon != null) {
            const scale = Math.cos(point.lat * Math.PI / 180);
            const nearby = new Set();
            for (const [lat, lon, zone] of locations) {
                if (Math.hypot(lat - point.lat, (lon - point.lon) * scale) * 111 <= 25) nearby.add(zone);
            }
            if (nearby.size === 1) return {zone: [...nearby][0], source: "по точке выезда"};
        }
        return home ? {zone: home, source: "по профилю"} : {zone: device, source: "по устройству"};
    };
}
