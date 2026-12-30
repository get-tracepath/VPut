import { electric } from "./energy.js";
export function bindWizard(form, validPoints) {
    const steps = [...form.querySelectorAll("[data-stage]")];
    let current = 0;
    function step(i, scroll = true) {
        current = i;
        if (scroll || i) form.dispatchEvent(new CustomEvent("sheet-change", {bubbles:true,detail:i ? 2 : 1}));
        steps.forEach((s, j) => (s.hidden = i !== j));
        form.querySelectorAll(".stepNav button").forEach((b, j) =>
            b.setAttribute("aria-current", i === j ? "step" : "false"),
        );
        if (scroll) {
            form.scrollTop = 0;
            form.scrollIntoView({ block: matchMedia("(max-width: 980px)").matches ? "start" : "nearest" });
        }
    }
    form.addEventListener("road:show", (e) => {
        const el = e.target.closest("[data-stage]");
        if (el) step(+el.dataset.stage, false);
    });
    // Keep the original constraints even if a browser extension changes the form.
    // TripRequest validates the complete payload independently on the server.
    const controls = steps.map((stage) =>
        [...stage.querySelectorAll("input[name], select[name], textarea[name]")].map((field) => ({
            field,
            original: field.cloneNode(true),
            label: field.closest("fieldset")?.querySelector("legend")?.textContent ||
                field.closest("label")?.firstChild?.textContent?.trim() || field.name,
        })),
    );
    const warning = document.createElement("p");
    warning.className = "fieldIssue";
    warning.role = "alert";
    function validThrough(target) {
        warning.remove();
        for (let j = 0; j < target; j++) {
            for (const { field, original, label } of controls[j]) {
                if (field.form !== form || !steps[j].contains(field) || field.disabled ||
                    field.name !== original.name || field.type !== original.type ||
                    (original.required && !field.required)) {
                    step(j);
                    warning.textContent = "Поле «" + label + "» недоступно. Обновите страницу.";
                    form.querySelector(".stepNav").after(warning);
                    return false;
                }
                if (field.type === "number" || field.type === "date" || field.type === "time") {
                    if (field.name === "departure") original.min = field.min;
                    if (field.name === "price") original.min = electric(form.elements.fuel?.value) ? "0" : "0.01";
                    original.value = field.value;
                    if (!original.validity.valid && field.validity.valid) {
                        step(j);
                        const range = original.min && original.max
                            ? "Допустимый диапазон от " + original.min + " до " + original.max + "."
                            : "Проверьте значение.";
                        window.roadError(field, range);
                        return false;
                    }
                }
            }
            if (j === 0 && !validPoints()) {
                step(0);
                return false;
            }
            const bad = steps[j].querySelector("input:invalid, select:invalid, textarea:invalid");
            if (bad) {
                step(j);
                bad.reportValidity();
                return false;
            }
        }
        return true;
    }
    function move(target) {
        if (target < current || validThrough(target)) step(target);
    }
    form.addEventListener("submit", (event) => {
        if (!validThrough(steps.length)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);
    form.querySelectorAll("[data-step-to]").forEach(
        (b) => (b.onclick = () => move(+b.dataset.stepTo)),
    );
    form.querySelectorAll("[data-next]").forEach(
        (b) => (b.onclick = () => move(current + 1)),
    );
    step(0, false);
}

