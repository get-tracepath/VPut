export function calculateBudget(n) {
    const litres = (n("km") * n("consumption") * n("factor")) / 100;
    const fuel = Math.round(litres * n("price") * 100);
    const hotel = n("rooms") * n("nights") * Math.round(n("night") * 100);
    const meals = n("days") * n("crew") * Math.round(100 * n("food"));
    const toll = Math.round(n("toll") * 100);
    const total = fuel + hotel + meals + toll + Math.round(n("extra") * 100);

    return { litres, fuel, hotel, meals, toll, total };
}

export const money = (n) =>
    (n / 100).toLocaleString("ru-RU", { maximumFractionDigits: 2 }) + " ₽";
