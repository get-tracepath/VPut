import { begin } from './activity.js';
for (const button of document.querySelectorAll(".sendCode")) {
    const box = button.closest(".otp"),
        status = box.querySelector("small"),
        phone = box.querySelector("[name=phone]");
    button.addEventListener("click", async () => {
        const consent = button.form?.elements.personal_data;
        if (!phone.reportValidity() || (consent && !consent.reportValidity())) return;
        button.disabled = true;
        status.textContent = "Отправляем код…";
        const done = begin("Отправляем код…");
        try {
            const response = await fetch(box.dataset.url, {
                method: "POST",
                headers: {
                    "X-CSRF-TOKEN": document.querySelector(
                        "meta[name=csrf-token]",
                    ).content,
                    Accept: "application/json",
                    "Content-Type": "application/json",
                },
                body: JSON.stringify({ phone: phone.value, personal_data: consent?.checked }),
            });
            const data = await response.json();
            if (!response.ok) {
                status.textContent =
                    response.status === 429
                        ? "Слишком много попыток. Попробуйте позже."
                        : data.errors?.personal_data?.[0] || data.errors?.phone?.[0] ||
                          "Обновите страницу и повторите попытку.";
                button.disabled = false;
                return;
            }
            status.textContent = data.message;
            box.querySelector("[name=otp]").focus();
            let t = 60;
            const timer = setInterval(() => {
                button.textContent = "Повторить через " + --t + " с";
                if (!t) {
                    clearInterval(timer);
                    button.disabled = false;
                    button.textContent = "Отправить ещё раз";
                }
            }, 1000);
        } catch {
            status.textContent = "Не удалось связаться с сервером.";
            button.disabled = false;
        } finally { done(); }
    });
}
for (const rail of document.querySelectorAll(".rail:not([data-grid])")) {
    const track = rail.querySelector(".railTrack"),
        play = rail.querySelector("[data-play]"),
        reduce = matchMedia("(prefers-reduced-motion: reduce)");
    let active = !reduce.matches;
    function toggle(value) {
        active = value;
        play.textContent = value ? "Пауза" : "Автопрокрутка";
        play.setAttribute("aria-pressed", String(value));
    }
    toggle(active);
    const observer = new ResizeObserver(() => {
        rail.querySelector(".railControls").hidden =
            track.scrollWidth <= track.clientWidth + 1;
    });
    observer.observe(track);
    function move(direction) {
        const max = track.scrollWidth - track.clientWidth;
        if (max <= 1) return;
        const step =
            track.children[1].offsetLeft - track.children[0].offsetLeft;
        const x = track.scrollLeft;
        track.scrollTo({
            left:
                direction === 1 && x >= max - 2
                    ? 0
                    : direction === -1 && x <= 2
                      ? max
                      : x + direction * step,
            behavior: reduce.matches ? "instant" : "smooth",
        });
    }
    for (const a of rail.querySelectorAll("[data-step]"))
        a.onclick = () => {
            toggle(false);
            move(Number(a.dataset.step));
        };
    play.onclick = () => toggle(!active);
    track.addEventListener("keydown", (e) => {
        if (e.target === track && ["ArrowLeft", "ArrowRight"].includes(e.key)) {
            e.preventDefault();
            toggle(false);
            move(e.key === "ArrowRight" ? 1 : -1);
        }
    });
    for (const event of ["pointerdown", "wheel", "input"])
        track.addEventListener(event, () => toggle(false), { passive: true });
    setInterval(() => {
        const rect = track.getBoundingClientRect();
        if (
            active &&
            !document.hidden &&
            !rail.matches(":hover") &&
            !track.matches(":focus-within") &&
            rect.top < innerHeight &&
            rect.bottom > 0
        )
            move(1);
    }, 7000);
}
document.querySelectorAll(".confirmCancel").forEach(
    (form) =>
        (form.onsubmit = (e) => {
            if (!confirm("Отменить поездку и уведомить участников?"))
                e.preventDefault();
        }),
);
