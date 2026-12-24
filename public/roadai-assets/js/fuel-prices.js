import { fuelGrade as grade } from "./fuel-grade.js?v=2";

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
    // A generic petrol label does not identify a manufacturer's fuel requirement.
    const estimate = () => selector && /^бензин(?: regular| premium)?$/i.test(fuel.value.trim());
    const kindOfFuel = () => grade(fuel.value) ?? (estimate() ? "95" : null);
    let request = 0, automatic = null, previous = kindOfFuel(), manualRegion = false;
    function origin() {
        if (manualRegion) return;
        const city = (scope.dataset.origin || scope.closest("#planner")?.dataset.city || "").split(",")[0].trim().toLowerCase();
        const match = [...region.options].find(o => o.textContent.trim().toLowerCase() === city);
        const next = match?.value || "ru";
        if (region.value !== next) {
            region.value = next;
            schedule();
        }
    }
    scope.addEventListener("routeorigin", origin);
    let lastFuel = fuel.value;
    let timer;
    function write(value) {
        price.value = value;
        price.dispatchEvent(new Event("input", { bubbles: true }));
    }
    async function refresh(force = false) {
        const id = ++request, before = price.value;
        const kind = kindOfFuel();
        if (selector) selector.value = kind ?? "";

        if (!kind) {
            status.textContent = selector ? "Выберите рекомендованную производителем марку (АИ-92, АИ-95 и т. д.). Для другого топлива укажите свою цену." : "Для другого топлива укажите свою цену.";
            return;
        }
        status.textContent = "Загружаем цены…";
        source.href = "https://wherefuel.ru/news/ceny";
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
            const use = price.value === before && (force || !price.value || price.value === automatic);
            const label = kind === "diesel" ? "ДТ" : "АИ-" + kind;
            status.textContent = (estimate() ? "Для оценки выбран АИ-95. Уточните марку. " : "") +
                (use ? "" : "Сохранена ваша цена. ") + (data.stale ? "Последняя цена" : "Средняя") +
                " · " + label + " · " + data.region + " · " + value.toLocaleString("ru-RU") + " ₽/л · " + data.date;
            if (use) {
                write(String(value));
                automatic = price.value;
                widget.dataset.quotedRegion = region.value;
            }
        } catch {
            if (id === request) status.textContent = "Нет свежей цены для этой марки. Можно указать свою.";
        }
    }
    function schedule() {
        request++;
        const kind = kindOfFuel();
        if (price.value === automatic && (kind !== previous || region.value !== widget.dataset.quotedRegion)) {
            automatic = null;
            write("");
        }
        if (kind !== previous) {
            previous = kind;
            automatic = null;
            lastFuel = fuel.value;
        }
        if (selector) selector.value = kind ?? "";
        clearTimeout(timer);
        timer = setTimeout(() => refresh(), 250);
    }
    if (selector) selector.addEventListener("change", () => {
        fuel.value = selector.value === "diesel" ? "Дизель" : selector.value ? "АИ-" + selector.value : "";
        fuel.dispatchEvent(new Event("input", { bubbles: true }));
    });
    fuel.addEventListener("input", schedule);
    fuel.addEventListener("change", schedule);
    region.addEventListener("change", () => { manualRegion = true; schedule(); });
    price.addEventListener("input", () => { automatic = null; });
    // Catalog and garage may update fuel programmatically, followed by a consumption event.
    scope.addEventListener("input", () => {
        if (fuel.value !== lastFuel) { lastFuel = fuel.value; schedule(); }
    });
    scope.addEventListener("change", () => {
        if (fuel.value !== lastFuel) { lastFuel = fuel.value; schedule(); }
    });
    button.addEventListener("click", () => { schedule(); clearTimeout(timer); refresh(true); });
    origin();
    if (kindOfFuel()) schedule();
}


