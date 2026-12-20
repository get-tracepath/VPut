import { $, post } from "./app.js";
import { details } from "./navigation.js?v=10";
const node = (tag, text = "", cls = "") => {
    const n = document.createElement(tag);
    n.textContent = text;
    n.className = cls;
    return n;
};
function line(parent, label, value) {
    if (!value) return;
    const row = node("div", "", "infoRow");
    row.append(
        node("small", label),
        value instanceof Node ? value : node("span", value),
    );
    parent.append(row);
}
export function business(item) {
    const el = node("details", "", "business");
    const summary = node("summary");
    summary.append(
        node("strong", item.name),
        node(
            "small",
            [
                item.category,
                item.distance + " м от метки",
                item.rating ? "★ " + item.rating : "",
            ]
                .filter(Boolean)
                .join(" · "),
        ),
    );
    el.append(summary);
    const data = node("div", "", "facts");
    line(data, "Адрес", item.address);
    if (item.rating || item.count != null)
        line(
            data,
            "Отзывы",
            [
                item.rating ? "★ " + item.rating + " / 5" : "",
                item.count != null ? "Отзывов · " + item.count : "",
            ]
                .filter(Boolean)
                .join("   "),
        );
    line(data, "График", item.hours.join("\n"));
    for (const c of item.contacts) {
        const a = node("a");
        if (c.type === "phone") {
            const digits = c.value.replace(/[ ()-]/g, "");
            if (!/^\+?\d{6,16}$/.test(digits)) continue;
            a.textContent = c.value;
            a.href = "tel:" + digits;
            line(data, "Телефон", a);
        } else if (c.type === "site" && /^https?:\/\//i.test(c.value)) {
            a.textContent = "Открыть сайт ↗";
            a.href = c.value;
            a.target = "_blank";
            a.rel = "noopener noreferrer";
            line(data, "Сайт", a);
        }
    }
    if (item.fuels.length)
        line(
            data,
            "Топливо",
            item.fuels.join(" · ") + "\nНаличие и цены не проверены.",
        );
    if (item.services.length) {
        const chips = node("div", "", "facilities");
        for (const v of item.services) chips.append(node("span", v));
        line(data, "Услуги", chips);
    }
    if (!data.childElementCount)
        data.append(
            node("small", "Для этого филиала нет подробностей в ответе 2ГИС."),
        );
    if (/^\d{1,24}$/.test(item.id || "")) {
        const profile = node("a", "Фото, отзывы и полная карточка в 2ГИС ↗", "directoryLink");
        profile.href = "https://2gis.ru/firm/" + item.id;
        profile.target = "_blank";
        profile.rel = "noopener noreferrer";
        data.append(profile);
    }
    data.append(node("small", "Данные каталога 2ГИС"));
    el.append(data);
    return el;
}
let version = 0;
export function directory(p, custom, allowGis = true) {
    const id = ++version,
        root = $("#directory");
    const buttons = root.querySelector(".dirActions"),
        status = root.querySelector("small"),
        list = root.querySelector(".dirList");
    root.hidden = false;
    buttons.replaceChildren();
    list.replaceChildren();
    status.textContent = "";
    const enabled = root.dataset.gis === "1";
    const label = custom ? "Место" : p.kind;
    function action(source, title) {
        const b = node("button", title, "soft");
        b.type = "button";
        buttons.append(b);
        b.onclick = async () => {
            buttons
                .querySelectorAll("button")
                .forEach((x) => (x.disabled = true));
            status.textContent = "Запрашиваем справочник…";
            try {
                const { items } = await post("directory", {
                    source,
                    lat: p.lat,
                    lon: p.lon,
                    kind: label,
                    ref: p.ref ?? null,
                });
                if (id !== version || !$("#stopCard").open) return;
                if (source === "osm") {
                    if (!items.length) {
                        status.textContent =
                            "Обновить эту метку не удалось. Показаны сохранённые данные.";
                        return;
                    }
                    const fresh = items[0];
                    Object.assign(p, fresh, {
                        name: fresh.name || p.name,
                        snapshot: false,
                    });
                    $("#stopTitle").textContent = p.name;
                    details(p);
                    status.textContent =
                        "Проверена запись OpenStreetMap. Незаданные поля скрыты.";
                    b.remove();
                } else {
                    list.replaceChildren(...items.map(business));
                    status.textContent = items.length
                        ? "Организации 2ГИС рядом. Сверьте название и адрес перед поездкой."
                        : "2ГИС не нашёл подходящих организаций в радиусе 150 м.";
                    if (items.length === 1) list.firstChild.open = true;
                    if (items.length) b.remove();
                }
            } catch (e) {
                if (version === id) status.textContent = e.message;
            } finally {
                if (version === id)
                    buttons
                        .querySelectorAll("button")
                        .forEach((x) => (x.disabled = false));
            }
        };
    }
    if (enabled && allowGis) action("2gis", "Найти рядом в 2ГИС");
    if (!custom && p.ref && p.snapshot) action("osm", "Обновить из OSM");
    if (!enabled && !custom) {
        const link = node("a", "Поиск в 2ГИС ↗", "directoryLink");
        link.target = "_blank";
        link.rel = "noopener noreferrer";
        link.href =
            "https://2gis.ru/search/" +
            encodeURIComponent(p.name || label) +
            "/center/" +
            Number(p.lon).toFixed(5) +
            "%2C" +
            Number(p.lat).toFixed(5) +
            "/zoom/16";
        buttons.append(link);
    }
    root.hidden = !buttons.childElementCount;
}
