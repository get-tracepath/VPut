import { begin } from './activity.js';
import { $ } from "./app.js";
const host = $("#catalog"),
  form = host.closest("form"),
  f = form.elements,
  field = $("#carQuery"),
  menu = $("#carOptions"),
  state = $("#carState"),
  cycle = $("#cycle");
let selected,
  timer,
  seq = 0;
function show() {
  const litres =
    (Number(f.consumption.value) * (f.factor ? Number(f.factor.value) : 1)) /
    10;
  $("#tenLitres").textContent =
    litres > 0
      ? litres.toLocaleString("ru-RU", { maximumFractionDigits: 3 }) +
        " л на 10 км" +
        (f.price
          ? " · " + (litres * Number(f.price.value)).toFixed(2) + " ₽"
          : "")
      : "";
}
function rate() {
  f.consumption.value = selected[cycle.value];
  f.consumption.dispatchEvent(new Event("input", { bubbles: true }));
}
function pick(car) {
  selected = car;
  if (f.car_id) f.car_id.selectedIndex = 0;
  (f.vehicle || f.model).value = car.model;
  f.fuel.value = car.fuel;
  cycle.disabled = false;
  menu.replaceChildren();
  field.value = "";
  state.textContent =
    car.model +
    " · " +
    car.fuel +
    " · " +
    car.city +
    " город / " +
    car.highway +
    " трасса / " +
    car.mixed +
    " смешанный, л/100 км";
  rate();
}
cycle.onchange = rate;
field.onkeydown = (e) => {
  if (e.key === "Enter") {
    e.preventDefault();
    menu.querySelector("button")?.focus();
  }
};
field.oninput = () => {
  clearTimeout(timer);
  const q = field.value.trim(),
    id = ++seq;
  menu.replaceChildren();
  state.textContent = q.length < 2 ? "Введите хотя бы два символа" : "Ищем…";
  if (q.length < 2) return;
  timer = setTimeout(async () => {
    const done = begin("Ищем автомобили…");
    try {
      const res = await fetch(
        host.dataset.url + "?q=" + encodeURIComponent(q),
        { headers: { Accept: "application/json" } },
      );
      if (!res.ok) throw Error();
      const { items } = await res.json();
      if (id !== seq) return;
      state.textContent = items.length
        ? "Выберите версию · " +
          items.length +
          (items.length === 50 ? " или больше, уточните год" : "")
        : "Нет совпадения. Попробуйте латиницу или введите данные вручную.";
      for (const car of items) {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.className = "soft";
        btn.textContent =
          car.model + " · " + car.fuel + " · " + car.mixed + " л/100 км";
        btn.onclick = () => pick(car);
        menu.append(btn);
      }
    } catch {
      if (id === seq)
        state.textContent = "Каталог недоступен. Остался ручной ввод.";
    } finally { done(); }
  }, 300);
};
form.addEventListener("input", (e) => {
  if (
    [f.vehicle, f.model, f.fuel, f.car_id, f.consumption].includes(e.target) &&
    e.isTrusted
  ) {
    cycle.disabled = true;
    state.textContent = "Параметры автомобиля изменены";
    if (f.car_id && e.target !== f.car_id) f.car_id.selectedIndex = 0;
  }
  show();
});
form.addEventListener("change", () => queueMicrotask(show));
show();
