// A missing quote is different from a confirmed zero.
export const tollKnown = (value) => value != null && String(value).trim() !== "" && Number.isFinite(Number(value)) && Number(value) >= 0;
export const routeToll = (route) => route.provider === "2ГИС" && Number.isFinite(route.toll_rub) && route.toll_rub >= 0
    ? String(route.toll_rub) : (
    (route.provider === "2ГИС" && route.avoid === true) ||
    (route.provider === "TomTom" && Array.isArray(route.segments) && route.segments.every(segment => segment.type === "traffic"))
) ? "0" : "";

