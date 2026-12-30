const nav = document.querySelector(".deskMenu");
const links = [...nav.querySelectorAll("a")];
const panels = links.map((a) => document.getElementById(a.hash.slice(1)));
const switcher = document.querySelector(".meSwitch");
switcher.hidden = false;
function toggleMenu(show) {
    switcher.setAttribute("aria-expanded", String(show));
    switcher.lastElementChild.textContent = show ? "Закрыть ×" : "Все разделы ⌄";
}
switcher.onclick = () => toggleMenu(switcher.getAttribute("aria-expanded") !== "true");
nav.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && switcher.offsetWidth) {
        toggleMenu(false);
        switcher.focus();
    }
});
nav.addEventListener("click", (e) => {
    if (e.target.closest("a") && switcher.offsetWidth) {
        toggleMenu(false);
        switcher.focus();
    }
});
function openPanel() {
    const requested = location.hash === "#requests" ? "#rides" : location.hash;
    const current = links.findIndex((a) => a.hash === requested);
    const index =
        current < 0
            ? Math.max(
                  0,
                  links.findIndex((a) => a.hash === nav.dataset.openTab),
              )
            : current;
    links.forEach((a, i) => {
        panels[i].hidden = i !== index;
        if (i === index) a.setAttribute("aria-current", "page");
        else a.removeAttribute("aria-current");
    });
    switcher.firstElementChild.textContent = links[index].textContent.trim();
    toggleMenu(false);
}
openPanel();
window.addEventListener("hashchange", () => {
    openPanel();
    if (location.hash === "#requests") document.querySelector("#requests").scrollIntoView();
    else window.scrollTo(0, 0);
});
document.querySelector("#newVehicle")?.addEventListener("click", () => {
    const el = document.querySelector("#newCar");
    el.open = true;
    el.scrollIntoView({ block: "start" });
});
for (const form of document.querySelectorAll(".eraseCar"))
    form.onsubmit = () => confirm("Удалить автомобиль из гаража?");
for (const field of document.querySelectorAll(".uploadCar input"))
    field.onchange = () => {
        const box = field.parentElement;
        box.querySelector("img")?.remove();
        const file = field.files[0];
        field.setCustomValidity(
            file?.size > 4194304 ? "Выберите файл до 4 МБ" : "",
        );
        if (!file || !field.reportValidity()) return;
        const image = new Image();
        image.onload = image.onerror = () => URL.revokeObjectURL(image.src);
        image.src = URL.createObjectURL(file);
        box.append(image);
    };
