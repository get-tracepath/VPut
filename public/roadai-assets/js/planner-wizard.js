export function bindWizard(form, validPoints) {
    const steps = [...form.querySelectorAll("[data-stage]")];
    let current = 0;
    function step(i, scroll = true) {
        current = i;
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
    function move(target) {
        for (let j = 0; j < target; j++) {
            if (j === 0 && !validPoints()) {
                step(0);
                return;
            }
            const bad = steps[j].querySelector(
                "input:invalid, select:invalid, textarea:invalid",
            );
            if (bad) {
                step(j);
                bad.reportValidity();
                return;
            }
        }
        step(target);
    }
    form.querySelectorAll("[data-step-to]").forEach(
        (b) => (b.onclick = () => move(+b.dataset.stepTo)),
    );
    form.querySelectorAll("[data-next]").forEach(
        (b) => (b.onclick = () => move(current + 1)),
    );
    step(0, false);
}

