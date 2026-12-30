// No tariff is supplied by the routing providers. An empty field is not a zero tariff.
export const tollKnown = (value) => value != null && String(value).trim() !== "" && Number.isFinite(Number(value)) && Number(value) >= 0;
export const routeToll = (route) => (
    (route.provider === "2ГИС" && route.avoid === true) ||
    (route.provider === "TomTom" && Array.isArray(route.segments) && route.segments.length > 0 && route.segments.every(segment => segment.type === "traffic"))
) ? "0" : "";

export function tollStatus(value, hasPaidSections = false) {
    if (!tollKnown(value)) return "Стоимость неизвестна";
    return Number(value) === 0 && !hasPaidSections ? "Бесплатная дорога" : "Платная дорога (цена рассчитана)";
}
