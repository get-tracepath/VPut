export const $ = (s) => document.querySelector(s);
export const root = document.body.dataset.root;
export async function post(url, data) {
  const res = await fetch(root + "/" + url, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      "X-CSRF-TOKEN": $("meta[name=csrf-token]").content,
    },
    body: JSON.stringify(data),
  });
  const json = await res.json().catch(() => ({}));
  if (!res.ok)
    throw Object.assign(Error(json.message || "Ошибка соединения. Обновите страницу."),{fields:json.errors});
  return json;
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
