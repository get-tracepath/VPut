for (const button of document.querySelectorAll(".entryField .eye")) {
    const input = document.getElementById(button.getAttribute("aria-controls"));
    button.hidden = false;
    button.addEventListener("click", () => {
        const show = input.type === "password";
        input.type = show ? "text" : "password";
        button.classList.toggle("revealed", show);
        button.setAttribute(
            "aria-label",
            show ? "Скрыть пароль" : "Показать пароль",
        );
    });
}
const form = document.querySelector(".entryForm");
const repeat = form.elements.password_confirmation;
if (repeat) {
    const check = () =>
        repeat.setCustomValidity(
            repeat.value && repeat.value !== form.elements.password.value
                ? "Пароли не совпадают"
                : "",
        );
    form.addEventListener("input", check);
}
