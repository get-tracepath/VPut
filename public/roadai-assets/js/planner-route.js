export const sameEnds = (points) => {
    const a = points[0],
        b = points.at(-1),
        norm = (v) => v.toLowerCase().replaceAll("ё", "е").replace(/\s/g, "");
    return (
        a.name &&
        b.name &&
        (norm(a.name) === norm(b.name) ||
            (a.lat !== "" &&
                b.lat !== "" &&
                Math.abs(a.lat - b.lat) <= 0.000001 &&
                Math.abs(a.lon - b.lon) <= 0.000001))
    );
};

export const nearestPointIndex = (line, p) => {
    let best = Infinity,
        index = 0;
    line.forEach(([lat, lon], i) => {
        const d =
            (lat - p.lat) ** 2 +
            ((lon - p.lon) * Math.cos((lat * Math.PI) / 180)) ** 2;
        if (d < best) {
            best = d;
            index = i;
        }
    });
    return index;
};

export function scanParts(km, section) {
    const parts = [];
    if (section !== "") parts.push([+section, 1]);
    else if (km <= 300) parts.push([null, 1]);
    else {
        for (let i = 0; i < km / 50; i += 6) parts.push([i, 6]);
        // Start near the midpoint and alternate towards the ends.
        const middle = (parts.length - 1) / 2;
        parts.sort(
            (a, b) =>
                Math.abs(a[0] / 6 - middle) - Math.abs(b[0] / 6 - middle) ||
                b[0] - a[0],
        );
    }
    return parts;
}
