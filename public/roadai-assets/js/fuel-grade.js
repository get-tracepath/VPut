export function fuelGrade(value) {
    const v = String(value).toLowerCase().replace(/ё/g, "е").replace(/[‑‐—−]/g, "-").replace(/\s+/g, " ").trim();
    if (/^(?:дт|дизель(?:ное топливо)?|diesel)(?:[\s-]+(?:летнее|зимнее|арктическое|к5))?$/.test(v)) return "diesel";
    const match = v.match(/^(?:бензин\s+)?(?:(?:аи|ai|а)\s*[-–]?\s*)?(92|95|98|100)(?:\s*[-–]?\s*к5)?$/);
    return match?.[1] ?? null;
}

