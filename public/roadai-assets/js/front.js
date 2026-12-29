import { begin, navigating } from './activity.js';
import { $ } from "./app.js";
const towns = [...$("#towns").options].map((o) => o.value);
const a = $("#from"),
  b = $("#to");
$("#reverse").onclick = () => {
  [a.value, b.value] = [b.value, a.value];
  a.setCustomValidity("");
  b.setCustomValidity("");
};
for (const i of [a, b]) {
  i.onfocus = () => i.select();
  i.oninput = () => {
    a.setCustomValidity("");
    b.setCustomValidity("");
  };
}
let ownRoute=false;
for(const link of document.querySelectorAll('[data-own]'))link.onclick=e=>{
 if(!a.value&&!b.value)return;
 e.preventDefault();ownRoute=true;$("#departure").requestSubmit();ownRoute=false;
};
$("#departure").onsubmit = (e) => {
  e.preventDefault();
  for (const i of [a, b]) {
    const norm = (s) => s.trim().toLowerCase().replaceAll("ё", "е");
    const found = towns.find((v) => norm(v) === norm(i.value));
    if (!found) {
      i.setCustomValidity(
        "Выберите город из списка. Другую точку можно задать на карте в планировщике.",
      );
      i.reportValidity();
      return;
    }
    i.value = found;
  }
  if (a.value === b.value) {
    b.setCustomValidity("Выберите другой город");
    b.reportValidity();
    return;
  }
  const date=$("#startDate").value;
  if(!ownRoute){
    const link=new URL(e.target.action);
    link.searchParams.set("from",a.value); link.searchParams.set("to",b.value);
    if(date)link.searchParams.set("date",date);
    if($("#heroSeats").value)link.searchParams.set("seats",$("#heroSeats").value);
    navigating(link);
    location.assign(link);return;
  }
  sessionStorage.setItem(
    "atlas.start",
    JSON.stringify([a.value, b.value, Date.now() + 1800000,date]),
  );
  navigating(new URL(e.target.dataset.plan, location.href));
  location.assign(e.target.dataset.plan);
};
function split() {
  const ev = $("#fuelGrade").value === "ev";
  $("#rateLabel").textContent = ev ? "кВт·ч/100 км" : "Л/100 км";
  $("#costLabel").textContent = ev ? "₽/кВт·ч" : "₽/л";
  $("#cost").min = ev ? "0" : "0.01";
  $("#split [data-fuel-quote]").hidden = ev;
  const inputs = [...document.querySelectorAll(".fuelDemo input")];
  const [km, rate, cost, pax] = inputs.map((i) => i.valueAsNumber);
  const valid = inputs.every((i) => i.validity.valid);
  const total = valid ? km * rate * cost / 100 : null;
  const rub = (value) => value === null ? "—" : value.toLocaleString("ru-RU", { maximumFractionDigits: 2 }) + " ₽";
  $("#part").textContent = rub(valid ? total / pax : null);
  $("#fuelTotal").textContent = rub(total);
}
$("#split").oninput = split;
split();

// Draft first, replace with road geometry only after a successful response.
const demo = $("#routeDemo"),
  cities = JSON.parse(demo.dataset.towns),
  drawing = $("#demoLine"),
  status = $("#previewStatus");
const lookup = new Map(
  Object.keys(cities).map((k) => [k.toLowerCase().replaceAll("ё", "е"), k]),
);
let timer, controller;
const recent = new Map();
function paint(line, names, draft) {
  const mid = (line[0][0] + line.at(-1)[0]) / 2;
  const xy = line.map(([lat, lon]) => [
    lon * Math.cos((mid * Math.PI) / 180),
    -lat,
  ]);
  const xs = xy.map((v) => v[0]),
    ys = xy.map((v) => v[1]);
  const x = Math.min(...xs),
    y = Math.min(...ys),
    w = Math.max(...xs) - x,
    h = Math.max(...ys) - y;
  const k = Math.min(480 / (w || 0.00001), 230 / (h || 0.00001));
  const coords = xy.map(([i, j]) => [
    345 + (i - x - w / 2) * k,
    251 + (j - y - h / 2) * k,
  ]);
  const d = "M" + coords.map((p) => p.join(",")).join(" ");
  drawing.replaceChildren();
  function svg(tag, attrs, label = "") {
    const e = document.createElementNS("http://www.w3.org/2000/svg", tag);
    for (const [key, value] of Object.entries(attrs))
      e.setAttribute(key, value);
    e.textContent = label;
    drawing.append(e);
    return e;
  }
  for (const [color, size] of [
    ["#0a403b", 13],
    ["#bbff98", 7],
  ])
    svg("path", {
      d,
      fill: "none",
      stroke: color,
      "stroke-width": size,
      "stroke-linecap": "round",
      "stroke-linejoin": "round",
      "stroke-dasharray": draft ? "10 14" : "none",
    });
  const ends = [coords[0], coords.at(-1)];
  ends.forEach(([x, y], i) => {
    svg("circle", {
      cx: x,
      cy: y,
      r: 13,
      stroke: "#0a403b",
      "stroke-width": 5,
      fill: i ? "#bbff98" : "white",
    });
    const label = (i ? "Б · " : "А · ") + names[i];
    const ty =
      y < ends[1 - i][1] || (y === ends[1 - i][1] && !i) ? y - 27 : y + 43;
    const title = svg(
      "text",
      {
        x: 345,
        y: ty,
        fill: "white",
        stroke: "#12594f",
        "stroke-width": 5,
        "paint-order": "stroke",
        "font-size": Math.min(28, 510 / label.length),
        "font-weight": "bold",
        "text-anchor": "middle",
      },
      label,
    );
    const half = title.getComputedTextLength() / 2 + 18;
    title.setAttribute("x", Math.max(half, Math.min(690 - half, x)));
  });
}
function preview() {
  clearTimeout(timer);
  controller?.abort();
  const names = [a, b].map((el) =>
    lookup.get(el.value.trim().toLowerCase().replaceAll("ё", "е")),
  );
  $("#demoEmpty").style.display=names.every(Boolean)&&names[0]!==names[1]?"none":"";
  if (!names.every(Boolean) || names[0] === names[1]) {
    drawing.replaceChildren();
    status.textContent = "Выберите два разных города";
    return;
  }
  const ends = names.map((n) => cities[n]);
  paint(ends, names, true);
  status.textContent = "Расчёт пути…";
  const coords = ends.map(([lat, lon]) => lon + "," + lat).join(";");
  const current = new AbortController();
  controller = current;
  timer = setTimeout(async () => {
    const stop = setTimeout(() => {
      current.abort();
    }, 13000);
    const done = begin("Строим маршрут…");
    try {
      let data = recent.get(coords);
      if (!data) {
        const res = await fetch(
          demo.dataset.router +
            "/route/v1/driving/" +
            coords +
            "?overview=simplified&geometries=geojson",
          {
            signal: current.signal,
            credentials: "omit",
            referrerPolicy: "no-referrer",
          },
        );
        if (!res.ok) throw Error();
        const r = (await res.json()).routes[0];
        if (!r.distance || !r.duration || r.geometry.coordinates.length < 2)
          throw Error();
        data = {
          line: r.geometry.coordinates.map(([lon, lat]) => [lat, lon]),
          km: Math.round(r.distance / 1000),
          mins: Math.ceil(r.duration / 60),
        };
        recent.set(coords, data);
      }
      if (controller !== current) return;
      paint(data.line, names, false);
      status.textContent =
        data.km +
        " км · " +
        Math.floor(data.mins / 60) +
        " ч " +
        (data.mins % 60) +
        " мин";
      $("#distance").value = data.km;
      split();
    } catch {
      if (controller === current)
        status.textContent = "По прямой · автопуть пока недоступен";
    } finally {
      done();
      clearTimeout(stop);
    }
  }, 650);
}
for (const input of [a, b]) input.addEventListener("input", preview);
$("#reverse").addEventListener("click", preview);
preview();

const carousel = $(".journeys");
if (carousel) {
  const track = carousel.querySelector(".journeyTrack");
  const controls = carousel.querySelector(".journeyNav");
  const play = controls.querySelector("[data-play]");
  const motion = matchMedia("(prefers-reduced-motion: reduce)");
  let playing = !motion.matches, visible = false, hovering = false;
  let frame, last, position, velocity = 0, direction = 1;
  function tick(now) {
    const dt = Math.min(50, now - last);
    last = now;
    const max = track.scrollWidth - track.clientWidth;
    velocity += ((hovering ? 0 : 32) - velocity) * (1 - Math.exp(-dt / 110));
    position += direction * velocity * dt / 1000;
    if (position >= max || position <= 0) direction = position >= max ? -1 : 1;
    position = Math.max(0, Math.min(max, position));
    track.scrollLeft = position;
    if (!hovering || velocity > 0.5) frame = requestAnimationFrame(tick);
  }
  function schedule() {
    cancelAnimationFrame(frame);
    play.querySelector("path").setAttribute("d", playing ? "M3 2h3v12H3zm7 0h3v12h-3z" : "M3 1l11 7-11 7Z");
    play.setAttribute("aria-label", playing ? "Остановить прокрутку" : "Включить прокрутку");
    if (playing && visible && !document.hidden) {
      position = track.scrollLeft;
      last = performance.now();
      frame = requestAnimationFrame(tick);
    } else velocity = 0;
  }
  function pause() { playing = false; schedule(); }
  controls.hidden = false;
  play.onclick = () => { playing = !playing; schedule(); };
  for (const button of controls.querySelectorAll("[data-step]")) {
    button.onclick = () => {
      pause();
      const step = Number(button.dataset.step);
      const max = track.scrollWidth - track.clientWidth;
      const next = track.scrollLeft + step * (track.children[1].offsetLeft - track.children[0].offsetLeft);
      const wrap = step < 0 ? track.scrollLeft < 2 : track.scrollLeft >= max - 2;
      track.scrollTo({left:wrap ? (step < 0 ? max : 0) : next, behavior:motion.matches ? "instant" : "smooth"});
    };
  }
  for (const event of ["focusin", "pointerdown", "wheel"])
    track.addEventListener(event, pause, {passive:true});
  track.onmouseenter = () => {hovering = true; schedule()};
  track.onmouseleave = () => {hovering = false; schedule()};
  motion.addEventListener("change", pause);
  document.addEventListener("visibilitychange", schedule);
  schedule();
  new IntersectionObserver(([entry]) => {
    visible = entry.isIntersecting;
    schedule();
  }).observe(track);
}
