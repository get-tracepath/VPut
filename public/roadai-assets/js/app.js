export const $ = (s) => document.querySelector(s);
export const root = document.body.dataset.root;
export async function post(url, data, signal) {
  const controller = new AbortController();
  const cancel = () => controller.abort();
  if (signal?.aborted) cancel();
  signal?.addEventListener('abort',cancel,{once:true});
  // Never retry POST automatically: the server may already have saved a trip.
  const timer = setTimeout(() => controller.abort(), url === "ai" ? 150000 : url === "path" ? 20500 : 90000);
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
      throw Object.assign(Error(res.status === 429 ? "Слишком много запросов. Повторите немного позже." : json?.message || "Ошибка соединения. Обновите страницу."), { fields: json?.errors, status: res.status, retryAfter: Number(res.headers.get("Retry-After")) || 60 });
    if (!json || typeof json !== "object")
      throw Error("Сервер вернул неполный ответ. Проверьте результат перед повтором.");
    return json;
  } catch (error) {
    if (error.name === "AbortError")
      throw Error("Сервер не ответил вовремя. Проверьте результат перед повтором.");
    throw error;
  } finally {
    signal?.removeEventListener('abort',cancel);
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

