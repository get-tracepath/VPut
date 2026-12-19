const grade = (value) => {
    const v = value.toLowerCase().replace(/\s/g, "");
    if (v === "дт" || v.includes("дизел") || v === "diesel") return "diesel";
    const match = v.match(/^(?:аи[-–]?|ai[-–]?)?(92|95|98|100)$/);
    return match?.[1] ?? null;
};

for (const widget of document.querySelectorAll("[data-fuel-quote]")) {
    const scope = widget.closest("form") || widget.closest("section");
    const fuel = scope.querySelector('[name="' + widget.dataset.fuel + '"]');
    const price = scope.querySelector('[name="' + widget.dataset.price + '"]');
    const region = widget.querySelector("[data-region]");
    const status = widget.querySelector('[role="status"]');
    const source = widget.querySelector("[data-source]");
    const button = widget.querySelector("[data-quote]");
    if (!fuel || !price) continue;
    let request = 0, automatic = null, previous = grade(fuel.value);
    let timer;
    function write(value) {
        price.value = value;
        price.dispatchEvent(new Event("input", { bubbles: true }));
    }
    async function refresh(force = false) {
        const id = ++request;
        const kind = grade(fuel.value);
        if (kind !== previous && automatic !== null && price.value === automatic) {
            write("");
            automatic = null;
        }
        previous = kind;
        if (!kind) {
            status.textContent = "Для этой марки нет автоматической цены. Введите свою стоимость.";
            return;
        }
        status.textContent = "Загружаем цены…";
        try {
            const url = new URL(widget.dataset.url, location.href);
            url.searchParams.set("region", region.value);
            const response = await fetch(url, { headers: { Accept: "application/json" }, signal: AbortSignal.timeout(10000) });
            if (!response.ok) throw Error();
            const data = await response.json();
            if (id !== request) return;
            const value = Number(data.prices?.[kind]);
            if (!Number.isFinite(value) || value <= 0 || !data.date) throw Error();
            source.href = data.url;
            status.textContent = (data.stale ? "Последняя известная цена · " : "Средняя цена · ") +
                data.region + " · " + value.toLocaleString("ru-RU") + " ₽/л · " + data.date + ". Не гарантирует цену на конкретной АЗС.";
            if (force || (!data.stale && (!price.value || price.value === automatic))) {
                write(String(value));
                automatic = price.value;
            }
        } catch {
            if (id === request) status.textContent = "Нет подтверждённой цены. Введите стоимость вручную; сохранённое значение не изменено.";
        }
    }
    function schedule() {
        request++;
        clearTimeout(timer);
        timer = setTimeout(() => refresh(), 250);
    }
    fuel.addEventListener("input", schedule);
    fuel.addEventListener("change", schedule);
    region.addEventListener("change", schedule);
    // Catalog and garage may update fuel programmatically, followed by a consumption event.
    scope.addEventListener("input", () => {
        if (grade(fuel.value) !== previous) schedule();
    });
    scope.addEventListener("change", () => {
        if (grade(fuel.value) !== previous) schedule();
    });
    button.addEventListener("click", () => { clearTimeout(timer); refresh(true); });
    if (grade(fuel.value)) schedule();
}
