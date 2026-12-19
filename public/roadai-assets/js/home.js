const range = document.getElementById("amount");
const rub = n => n.toLocaleString("ru-RU") + " ₽";
function split() {
    const n = Number(range.value);
    document.getElementById("riders").textContent = n;
    document.getElementById("eat").textContent = rub(1400 * n);
    document.getElementById("pay").textContent = rub(6600 / n + 1400);
}
range.addEventListener("input",split);
split();
