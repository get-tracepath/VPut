import { begin } from './activity.js';
export const $ = (s) => document.querySelector(s);
export const root = document.body.dataset.root;
export async function post(url, data) {
  const done = begin(({
    path: "Строим маршрут…", places: "Ищем места…", trips: "Сохраняем поездку…",
    "toll-quote": "Проверяем стоимость проезда…", "budget-quote": "Считаем расходы…", "map-catalog": "Ищем на карте…",
    nearby: "Ищем рядом…", directory: "Загружаем сведения…",
  })[url] || "Обновляем карту…");
  const controller = new AbortController();
  // Never retry POST automatically: the server may already have saved a trip.
  const timer = setTimeout(() => controller.abort(), url === "ai" ? 150000 : 90000);
  try {
    const res = await fetch(root + "/" + url, {
      method: "POST",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/json",
        "X-CSRF-TOKEN": $("meta[name=csrf-token]").content,
      },
      body: JSON.stringify(data),
      signal: controller.signal,
    });
    const json = await res.json().catch(() => null);
    if (!res.ok)
      throw Object.assign(Error(res.status === 429 ? "Слишком много запросов. Повторите немного позже." : json?.message || "Сервер не подтвердил действие. Проверьте соединение и обновите страницу."), { fields: json?.errors, status: res.status, retryAfter: Number(res.headers.get("Retry-After")) || 60 });
    if (!json || typeof json !== "object")
      throw Error("Сервер вернул неполный ответ. Проверьте результат перед повтором.");
    return json;
  } catch (error) {
    if (error.name === "AbortError")
      throw Error("Сервер не ответил вовремя. Проверьте результат перед повтором.");
    throw error;
  } finally {
    done();
    clearTimeout(timer);
  }
}
document.addEventListener("click", (e) => {
  const b = e.target.closest("button");
  if (!b) return;
  if (b.dataset.open) document.getElementById(b.dataset.open).showModal();
  if (b.hasAttribute("data-close")) b.closest("dialog").close();
  if (b.hasAttribute("data-print")) window.print();
  if (b.dataset.copy)
    navigator.clipboard
      .writeText(b.dataset.copy)
      .then(() => (b.textContent = "Скопировано"))
      .catch(() => prompt("Ссылка", b.dataset.copy));
});
$("dialog[data-auto]")?.showModal();
