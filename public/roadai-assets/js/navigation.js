import { $, post } from "./app.js";
const tag = (name, value, cls = "") => {
    let node = document.createElement(name);
    node.textContent = value;
    node.className = cls;
    return node;
};
const time = (m) =>
    m >= 60
        ? Math.floor(m / 60) + " ч " + (m % 60 ? (m % 60) + " мин" : "")
        : m + " мин";
export function navigation(routes, active, choose) {
    const root = $("#variants"),
        current = routes[active];
    root.replaceChildren();
    const shortest = Math.min(...routes.map((r) => r.meters));
    routes.forEach((r, i) => {
        const b = tag("button", "", "routeChoice");
        b.type = "button";
        b.setAttribute("aria-pressed", String(i === active));
        const diff = r.minutes - routes[0].minutes;
        const paid = r.segments?.some((s) => s.type !== "traffic");
        const title =
            routes.length === 1
                ? "Доступный путь"
                : i === 0
                  ? "Быстрее"
                  : r.meters === shortest && r.meters < routes[0].meters
                    ? "Короче"
                    : "Вариант " + (i + 1);
        b.append(
            tag("span", title),
            tag("strong", time(r.minutes)),
            tag(
                "span",
                (r.meters / 1000).toFixed(1) +
                    " км" +
                    (diff ? " · +" + diff + " мин" : ""),
            ),
        );
        if (r.provider === "TomTom") {
            b.append(
                tag(
                    "small",
                    r.delay == null
                        ? "Задержка неизвестна"
                        : r.delay
                          ? "Пробки +" + r.delay + " мин"
                          : "Без задержек",
                    r.delay ? "traffic" : "",
                ),
                tag(
                    "small",
                    paid ? "Есть платные участки" : "Платные не отмечены",
                    paid ? "paid" : "",
                ),
            );
        }
        b.onclick = () => {
            if (i !== active) choose(i);
        };
        root.append(b);
    });
    const source = $("#routeState"),
        tt = current.provider === "TomTom";
    source.textContent =
        (current.fallback ? "TomTom недоступен. " : "") +
        (tt
            ? "TomTom · оценка для выезда сейчас, на " +
              new Date(current.asof).toLocaleTimeString("ru-RU", {
                  hour: "2-digit",
                  minute: "2-digit",
              }) +
              ". Цена проезда вводится вручную."
            : "OSRM · без данных о пробках и платных участках.") +
        (routes.length === 1 ? " Других путей не найдено." : "");
    const box = $("#sections");
    box.replaceChildren();
    for (const s of current.segments ?? []) {
        const traffic = s.type === "traffic";
        box.append(
            tag(
                "div",
                (traffic
                    ? "Затруднение"
                    : s.type === "vignette"
                      ? "Виньетка"
                      : "Платный участок") +
                    " · " +
                    s.from +
                    "–" +
                    s.to +
                    " км" +
                    (traffic && s.delay ? " · +" + s.delay + " мин" : ""),
                traffic ? "traffic" : "paid",
            ),
        );
    }
}
export function details(p) {
    const box = $("#features");
    box.replaceChildren();
    function field(label, v) {
        if (!v) return;
        const row = tag("div", "", "infoRow");
        row.append(tag("small", label), v instanceof Node ? v : tag("span", v));
        box.append(row);
    }
    field("Адрес", p.address);
    field("Режим работы", p.hours === "24/7" ? "Круглосуточно" : p.hours);
    if (p.brand !== p.name) field("Сеть", p.brand);
    field("Описание", p.about);
    if (p.phone) {
        const phone = p.phone.split(";")[0].replace(/[ ()-]/g, "");
        if (/^\+?\d{6,16}$/.test(phone)) {
            const link = tag("a", p.phone.split(";")[0]);
            link.href = "tel:" + phone;
            field("Телефон", link);
        } else field("Телефон", p.phone);
    }
    function external(url, label) {
        if (!/^https?:\/\//i.test(url)) return;
        const a = tag("a", label + " ↗");
        a.href = url;
        a.target = "_blank";
        a.rel = "noopener noreferrer";
        return a;
    }
    if (p.site) field("Сайт", external(p.site, "Открыть сайт"));
    if (/^([1-5])$/.test(p.stars) && p.kind.startsWith("Отел"))
        field("Класс отеля", "★".repeat(+p.stars));
    field("Номеров", p.rooms);
    field("Кухня", p.cuisine?.replaceAll(";", ", "));
    if (p.kind === "АЗС" || p.fuels?.length) {
        const section = tag("section", "", "fuelInfo");
        section.append(tag("strong", "Топливо по справочнику"));
        if (p.fuels?.length)
            for (const fuel of p.fuels) section.append(tag("b", fuel));
        else section.append(tag("span", "Виды топлива не указаны."));
        section.append(
            tag("small", "Остатки и цены в реальном времени неизвестны."),
        );
        box.append(section);
    }
    const amenities =
        p.amenities?.filter(
            (a) => !(p.kind.startsWith("Магазин") && a === "Магазин"),
        ) ?? [];
    if (amenities.length) {
        const chips = tag("div", "", "facilities");
        amenities.forEach((v) => chips.append(tag("span", v)));
        field("Удобства", chips);
    }
    if (!p.address && !p.hours && !p.phone && !p.site)
        box.append(
            tag(
                "small",
                "Адрес, часы и контакты не указаны в этой записи.",
                "sparse",
            ),
        );
    if (p.ref)
        field(
            "Источник",
            external(
                p.ref,
                p.snapshot
                    ? "Архив OpenStreetMap · 17.12.2026"
                    : "OpenStreetMap",
            ),
        );
}
let sequence = 0;
export async function nearby(p, choose) {
    const block = $("#neighbors"),
        id = ++sequence;
    block.replaceChildren(tag("small", "Ищем объекты рядом…"));
    try {
        const { items } = await post("nearby", { lat: p.lat, lon: p.lon });
        if (sequence !== id || !$("#stopCard").open) return;
        block.replaceChildren(
            tag(
                "small",
                items.length
                    ? "Рядом с выбранной точкой · выберите объект"
                    : "Нет сведений о зданиях рядом",
            ),
        );
        for (const item of items) {
            const b = tag(
                "button",
                item.name + " · " + item.distance + " м",
                "soft",
            );
            b.type = "button";
            b.onclick = () => choose(item);
            block.append(b);
        }
    } catch {
        if (sequence === id)
            block.replaceChildren(
                tag("small", "Справочник временно недоступен."),
            );
    }
}
export function clearNearby() {
    sequence++;
    $("#neighbors").replaceChildren();
}
