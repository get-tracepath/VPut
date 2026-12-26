const tabs = [...document.querySelectorAll(".staffNav a[href^='#']")];
if (tabs.length) {
    const select = () => {
        const selected = tabs.find(a => a.hash === location.hash) || tabs[0];
        for (const link of tabs) {
            document.getElementById(link.hash.slice(1)).hidden = link !== selected;
            if (link === selected) link.setAttribute("aria-current","page");
            else link.removeAttribute("aria-current");
        }
    };
    select();
    window.addEventListener("hashchange", select);
}

for (const form of document.querySelectorAll("form[data-confirm]")) {
    form.addEventListener("submit", event => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
}

const preferences = document.querySelector("#prefs");
if (preferences) {
    // Native dialog handles keyboard focus and Escape. Do not lose edits silently.
    const form = preferences.querySelector("form");
    let dirty = false;
    form.addEventListener("input", () => { dirty = true; });
    const canClose = () => !dirty || window.confirm("Закрыть без сохранения изменений?");
    preferences.addEventListener("close", () => { form.reset(); dirty = false; });
    preferences.addEventListener("cancel", event => {
        if (!canClose()) event.preventDefault();
    });
    preferences.addEventListener("click", event => {
        if (event.target.closest("[data-close]") && !canClose()) {
            event.stopImmediatePropagation();
            event.preventDefault();
        }
        if (event.target === preferences) {
            const rect = preferences.getBoundingClientRect();
            if ((event.clientX < rect.left || event.clientX > rect.right ||
                 event.clientY < rect.top || event.clientY > rect.bottom) && canClose()) {
                preferences.close();
            }
        }
    });
}

const ridePriceRange = document.querySelector("#ridePriceRange");
const ridePriceInput = document.querySelector("#ridePriceInput");
if (ridePriceRange && ridePriceInput) {
    ridePriceRange.addEventListener("input", () => { ridePriceInput.value = ridePriceRange.value; });
    ridePriceInput.addEventListener("input", () => {
        ridePriceRange.max = Math.max(2500, Number(ridePriceInput.value) || 0);
        ridePriceRange.value = ridePriceInput.value || ridePriceRange.max;
    });
}

const filters = document.querySelector(".filterToggle");
if (filters) {
    const options = document.getElementById("filterOptions");
    const compact = matchMedia("(max-width: 740px)");
    const expand = (open) => {
        filters.setAttribute("aria-expanded", String(open));
        options.hidden = !open;
    };
    const sync = () => {
        filters.hidden = !compact.matches;
        expand(!compact.matches || !!document.querySelector("#fieldErrors"));
    };
    filters.onclick = () => expand(options.hidden);
    compact.addEventListener("change", sync);
    sync();
}
