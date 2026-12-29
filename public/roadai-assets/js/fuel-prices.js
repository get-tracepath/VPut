import { electric } from "./energy.js";
import { begin } from './activity.js';
import { fuelGrade as grade } from "./fuel-grade.js";

for (const widget of document.querySelectorAll("[data-fuel-quote]")) {
    const scope = widget.closest("form") || widget.closest("section");
    const fuel = scope.querySelector('[name="' + widget.dataset.fuel + '"]');
    const price = scope.querySelector('[name="' + widget.dataset.price + '"]');
    const selector = widget.querySelector("[data-grade]");
    const region = widget.querySelector("[data-region]");
    const status = widget.querySelector('[role="status"]');
    const source = widget.querySelector("[data-source]");
    const button = widget.querySelector("[data-quote]");
    if (!fuel || !price) continue;
    let request = 0, automatic = null, previous = grade(fuel.value);
    let lastFuel = fuel.value, lastElectric = electric(fuel.value);
    let timer;
    function write(value) {
        price.value = value;
        price.dispatchEvent(new Event("input", { bubbles: true }));
    }
    async function refresh(force = false) {
        const id = ++request;
        const kind = grade(fuel.value);
        if (selector) selector.value = kind ?? "";

        if (!kind) {
            status.textContent = selector ? "Выберите рекомендованную производителем марку (АИ-92, АИ-95 и т. д.). Для другого топлива укажите свою цену." : "Для другого топлива укажите свою цену.";
            return;
        }
        status.textContent = "Загружаем цены…";
        source.href = "https://wherefuel.ru/news/ceny";
        const done = begin("Уточняем цену топлива…");
        try {
            const url = new URL(widget.dataset.url, location.href);
            url.searchParams.set("region", region.value);
            async function quote() {
                const response = await fetch(url, { headers: { Accept: "application/json" }, signal: AbortSignal.timeout(10000) });
                if (!response.ok) throw Error();
                return response.json();
            }
            let data = await quote().catch((error) => {
                if (region.value === "ru") throw error;
                return {};
            });
            if (id !== request) return;
            if (!data.prices?.[kind] && region.value !== "ru") {
                url.searchParams.set("region", "ru");
                data = await quote();
            }
            if (id !== request) return;
            const value = Number(data.prices?.[kind]);
            if (!Number.isFinite(value) || value <= 0 || !data.date) throw Error();
            source.href = data.url;
            status.textContent = (data.stale ? "Последняя известная цена · " : "Средняя цена · ") +
                data.region + " · " + value.toLocaleString("ru-RU") + " ₽/л · " + data.date + ". Не гарантирует цену на конкретной АЗС.";
            if (force || !price.value || price.value === automatic) {
                write(String(value));
                automatic = price.value;
            }
        } catch {
            if (id === request) status.textContent = "Нет подтверждённой цены. Введите стоимость вручную; сохранённое значение не изменено.";
        } finally { done(); }
    }
    function schedule() {
        request++;
        lastFuel = fuel.value;
        const kind = grade(fuel.value);
        const ev = electric(fuel.value);
        if (kind !== previous || ev !== lastElectric) {
            lastElectric = ev;
            previous = kind;
            automatic = null;
            lastFuel = fuel.value;
            write("");
        }
        if (selector) selector.value = kind ?? "";
        clearTimeout(timer);
        if (!ev) timer = setTimeout(() => refresh(), 250);
    }
    if (selector) selector.addEventListener("change", () => {
        fuel.value = selector.value === "diesel" ? "Дизель" : selector.value ? "АИ-" + selector.value : "";
        fuel.dispatchEvent(new Event("input", { bubbles: true }));
    });
    scope.addEventListener("restore-energy", () => {
        lastFuel = fuel.value;
        previous = grade(lastFuel);
        lastElectric = electric(lastFuel);
        schedule();
    });
    fuel.addEventListener("input", schedule);
    fuel.addEventListener("change", schedule);
    region.addEventListener("change", schedule);
    // Catalog and garage may update fuel programmatically, followed by a consumption event.
    scope.addEventListener("input", () => {
        if (fuel.value !== lastFuel) { lastFuel = fuel.value; schedule(); }
    });
    scope.addEventListener("change", () => {
        if (fuel.value !== lastFuel) { lastFuel = fuel.value; schedule(); }
    });
    button.addEventListener("click", () => { schedule(); clearTimeout(timer); refresh(true); });
    if (selector) selector.value = grade(fuel.value) ?? "";
    if (selector) {
        let manualRegion = false;
        region.addEventListener("change", () => { manualRegion = true; });
        function useOrigin() {
            if (manualRegion) return;
            const city = (scope.querySelector("#points input")?.value || scope.closest("#planner")?.dataset.city || "").trim();
            const match = [...region.options].find(o => o.textContent.trim().toLowerCase() === city.toLowerCase());
            region.value = match?.value || "ru";
            schedule();
        }
        scope.addEventListener("input", e => { if (e.target.matches('[data-route-index="0"]')) useOrigin(); });
        scope.addEventListener("route-origin", useOrigin);
        queueMicrotask(useOrigin);
    } else if (grade(fuel.value)) schedule();
}

