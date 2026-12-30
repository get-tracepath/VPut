let serial = 0;
const selector = "input:not([type=hidden]),textarea,select";
const normalize = (s) =>
    s.toLowerCase().replaceAll("ё", "е").replace(/\s/g, "");
const tag = (f) => f.closest(".termGroup") || f.closest("[data-drop],.entryField,label") || f;
const messages = new WeakMap();
function clear(f) {
    messages.get(f)?.remove();
    messages.delete(f);
    f.removeAttribute("aria-invalid");
    if (f.getAttribute("aria-describedby")?.startsWith("warning-"))
        f.removeAttribute("aria-describedby");
    tag(f).classList.remove("hasIssue");
}
function error(f, message) {
    if (!f) return;
    clear(f);
    const box = document.createElement("span");
    box.id = "warning-" + ++serial;
    box.className = "fieldIssue";
    box.role = "alert";
    box.textContent = message;
    f.setAttribute("aria-invalid", "true");
    f.setAttribute("aria-describedby", box.id);
    const parent = tag(f);
    parent.classList.add("hasIssue");
    if (parent === f || parent.matches("[data-drop],.choice"))
        parent.after(box);
    else parent.append(box);
    messages.set(f, box);
}
function reveal(f) {
    f.dispatchEvent(new CustomEvent("road:show", { bubbles: true }));
    for (let p = f.parentElement; p; p = p.parentElement) {
        if (p.matches("details")) p.open = true;
        if (p.matches("dialog") && !p.open) p.showModal();
        if (p.matches(".deskBody > section[hidden]"))
            document
                .querySelector('.deskMenu a[href="#' + p.id + '"]')
                ?.click();
    }
    const target = f.hidden ? tag(f).querySelector("button") || tag(f) : f;
    target.focus({ preventScroll: true });
    target.scrollIntoView({ block: "center" });
}
function errors(form, fields) {
    let first;
    for (const [k, lines] of Object.entries(fields)) {
        const idx = k.match(/^points\.(\d+)/)?.[1];
        let f =
            idx != null
                ? form.querySelector('[data-route-index="' + idx + '"]')
                : k === "points"
                  ? form.querySelector("#points .way:last-child input")
                  : form.elements.namedItem(k) || form.elements.namedItem(k.split(".")[0] + "[]");
        if (!f) continue;
        if (!f.tagName) f = f[0];
        error(f, lines[0]);
        first ??= f;
    }
    if (first) reveal(first);
}
window.roadErrors = errors;
window.roadError = (f, m) => {
    if (!f) return;
    error(f, m);
    reveal(f);
};
function description(f) {
    const v = f.validity,
        k = f.name || f.id;
    if (v.customError) return f.validationMessage;
    if (v.badInput)
        return f.type === "date" ? "Неверный формат даты." : "Введите число.";
    if (v.valueMissing)
        return f.dataset.routeIndex === "0"
            ? "Укажите город отправления."
            : {
                  from: "Укажите город отправления.",
                  to: "Укажите город назначения.",
                  name: "Укажите имя.",
                  surname: "Укажите фамилию.",
                  email: "Введите почту.",
                  password: "Введите пароль.",
                  departure: "Выберите дату выезда.",
                  minutes: "Постройте путь или укажите время.",
                  leave_time: "Укажите время выезда.",
                  vehicle: "Укажите марку и модель автомобиля.",
                  model: "Укажите модель автомобиля.",
                  origin: "Укажите пункт въезда.",
                  destination: "Укажите пункт выезда.",
                  starts: "Укажите первый день действия тарифа.",
                  ends: "Укажите последний день действия тарифа.",
                  "prices[]": "Введите сумму в рублях. Для бесплатного проезда укажите 0.",
                  lat1: "Введите широту первой точки.",
                  lon1: "Введите долготу первой точки.",
                  lat2: "Введите широту второй точки.",
                  lon2: "Введите долготу второй точки.",
                  fuel: "Укажите топливо или выберите «Электро».",
                  consumption: "Введите расход на 100 км.",
                  price: f.min === "0" ? "Укажите тариф за кВт·ч. Бесплатная зарядка — 0." : "Укажите цену литра топлива.",
                  days: "Укажите длительность поездки в днях.",
                  rooms: "Укажите количество номеров.",
                  night: "Введите стоимость номера за ночь.",
                  crew: "Укажите число участников вместе с водителем.",
                  seats: "Укажите число мест.",
                  phone: "Введите телефон с кодом страны.",
                  otp: "Введите код подтверждения.",
                  current_password: "Введите текущий пароль.",
                  password_confirmation: "Повторите пароль.",
                  personal_data: "Для продолжения подтвердите согласие на обработку данных.",
                  terms: "Для регистрации примите соглашение.",
                  confirm_delete: "Подтвердите удаление аккаунта.",
                  km: "Постройте путь или укажите расстояние.",
              }[k] || "Заполните это поле.";
    if (v.typeMismatch) return "Проверьте адрес почты.";
    if (v.rangeUnderflow)
        return +f.value < 0
            ? "Значение не может быть отрицательным."
            : "Минимум — " + f.min;
    if (v.rangeOverflow) return "Максимум — " + f.max;
    if (v.stepMismatch)
        return f.step === "0.01" || f.step === ".01"
            ? "Укажите не более двух знаков после запятой."
            : "Проверьте точность числа.";
    if (f.name === "otp") return "Код состоит из шести цифр.";
    return "Проверьте значение.";
}
function extra(f) {
    const k = f.name,
        v = f.value.trim(),
        form = f.form;
    if (!form || !f.willValidate) return "";
    if (["from", "to", "city"].includes(k) && v && !/\p{L}/u.test(v))
        return "Укажите название города.";
    if (k === "phone" && v.length > 24) return "Слишком длинный номер.";
    if (!v && f.required && f.type !== "radio") return "Заполните это поле.";
    if (
        ["surname", "name"].includes(k) &&
        form.elements.surname &&
        !/^\p{L}+(?:[ ’'‐-]\p{L}+)*$/u.test(v)
    )
        return "Допустимы буквы, дефис, апостроф и пробел.";
    if (
        f.type === "tel" &&
        v &&
        !/^(?:8\d{10}|\+[1-9]\d{7,14})$/.test(v.replace(/[ ()-]/g, ""))
    )
        return "Введите телефон с кодом страны.";
    if (
        k === "password_confirmation" &&
        f.value !== form.elements.password?.value
    )
        return "Пароли не совпадают.";
    if (
        f.autocomplete === "new-password" &&
        new TextEncoder().encode(f.value).length > 72
    )
        return "Максимальная длина — 72 байта.";
    if (k === "to" && v && normalize(v) === normalize(form.elements.from?.value || ""))
        return "Выберите другой пункт назначения.";
    if (k === "contact_name" && !v && form.elements.contact_number?.value.trim())
        return "Укажите имя контакта.";
    if (k === "contact_number" && !v && form.elements.contact_name?.value.trim())
        return "Укажите телефон контакта.";
    return "";
}
let focusing = false;
document.addEventListener(
    "invalid",
    (e) => {
        const f = e.target;
        if (!f.matches(selector)) return;
        e.preventDefault();
        const group = f.closest(".termGroup");
        if (group && f !== group.querySelector("input")) return;
        error(f, group ? "Выберите один вариант." : description(f));
        if (!focusing) {
            focusing = true;
            reveal(f);
            setTimeout(() => (focusing = false), 0);
        }
    },
    true,
);
document.addEventListener(
    "input",
    (e) => {
        const f = e.target;
        if (!f.matches(selector)) return;
        clear(f);
        f.closest(".termGroup")?.querySelectorAll("input").forEach(clear);
        if (f.matches("#points input"))
            document.querySelectorAll("#points input").forEach(clear);
        if (f.name === "from" && f.form?.elements.to) clear(f.form.elements.to);
        if (f.closest(".fuelDemo") && !f.validity.valid)
            error(f, description(f));
    },
    true,
);
document.addEventListener("focusout", (e) => {
    const f = e.target;
    if (
        !f.matches(selector) ||
        !f.willValidate ||
        !f.value ||
        f.type === "file" || f.closest(".termGroup")
    )
        return;
    const issue = f.validity.valid ? extra(f) : description(f);
    if (issue) error(f, issue);
});
document.addEventListener(
    "submit",
    (e) => {
        const form = e.target;
        let first;
        for (const f of form.querySelectorAll(selector)) {
            const issue = extra(f);
            if (issue) {
                error(f, issue);
                first ??= f;
            }
        }
        if (first) {
            e.preventDefault();
            e.stopImmediatePropagation();
            reveal(first);
        }
    },
    true,
);
for (const box of document.querySelectorAll("[data-drop]")) {
    const input = box.querySelector("input[type=file]"),
        remove = box.querySelector("input[type=hidden]"),
        img = box.querySelector("img"),
        status = box.querySelector("small[role]"),
        reset = box.querySelector("[data-clear]");
    const previous = img.getAttribute("src");
    let blob;
    box.querySelector("[data-select]").onclick = () => input.click();
    function discard() {
        if (blob) URL.revokeObjectURL(blob);
        blob = null;
        input.value = "";
        input.setCustomValidity("");
        clear(input);
        img.hidden = !previous;
        if (previous) img.src = previous;
        else img.removeAttribute("src");
        reset.hidden = !previous;
        remove.value = "0";
    }
    reset.onclick = () => {
        const chosen = !!blob || !!input.validationMessage;
        discard();
        if (chosen) {
            status.textContent = "Выбор отменён.";
            return;
        }
        remove.value = "1";
        img.hidden = true;
        reset.hidden = true;
        status.textContent = "Фото удалится после сохранения.";
    };
    function rejectFile(message) {
        discard();
        input.setCustomValidity(message);
        error(input, message);
        reset.hidden = false;
        reset.textContent = "Сбросить выбор";
    }
    reset.addEventListener("click", () => (reset.textContent = "Удалить"));
    function pick(file) {
        if (!file) return;
        discard();
        if (
            !["image/png", "image/jpeg", "image/webp"].includes(file.type) ||
            file.size > 3145728 ||
            !file.size
        ) {
            rejectFile("Выберите JPG, PNG или WebP до 3 МБ.");
            return;
        }
        reset.textContent = "Удалить";
        const list = new DataTransfer();
        list.items.add(file);
        input.files = list.files;
        const url = (blob = URL.createObjectURL(file));
        const test = new Image();
        test.onload = () => {
            if (blob !== url) return;
            if (Math.max(test.width, test.height) > 4096) {
                discard();
                rejectFile("Максимум 4096 × 4096 пикселей.");
                return;
            }
            img.src = url;
            img.hidden = false;
            reset.hidden = false;
            status.textContent = "Сохраните изменения, чтобы обновить фото.";
        };
        test.onerror = () => {
            if (url === blob) {
                discard();
                rejectFile("Не удалось открыть изображение.");
            }
        };
        test.src = url;
    }
    input.onchange = () => pick(input.files[0]);
    box.ondragover = (e) => {
        e.preventDefault();
        box.classList.add("over");
    };
    box.ondragleave = () => box.classList.remove("over");
    box.ondrop = (e) => {
        e.preventDefault();
        box.classList.remove("over");
        pick(e.dataTransfer.files[0]);
    };
}
const server = document.querySelector("#fieldErrors");
if (server)
    window.addEventListener("load", () => {
        const form = [...document.forms].find(
            (f) => new URL(f.action).pathname === server.dataset.action,
        );
        if (form) errors(form, JSON.parse(server.dataset.fields));
    });
for (const f of document.querySelectorAll(
    ".entryField .auth-error,.otp .auth-error",
)) {
    const field =
        f.closest(".entryField")?.querySelector("input") ||
        f.closest("label")?.querySelector("input");
    field?.setAttribute("aria-invalid", "true");
}
