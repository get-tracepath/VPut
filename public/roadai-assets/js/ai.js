import { $, root, post } from "./app.js";
const field = $("#ask input"),
    messages = $("#messages"),
    send = $("#ask button");
function say(text, me = false) {
    const el = document.createElement("div");
    el.className = "bubble" + (me ? " me" : "");
    el.textContent = text;
    messages.append(el);
    messages.scrollTop = messages.scrollHeight;
    return el;
}
document.querySelectorAll(".hints button").forEach(
    (btn) =>
        (btn.onclick = () => {
            field.value = btn.textContent;
            field.focus();
        }),
);
messages.scrollTop = messages.scrollHeight;
$("#ask").onsubmit = async (e) => {
    e.preventDefault();
    const prompt = field.value.trim();
    if (!prompt || send.disabled) return;
    say(prompt, true);
    field.value = "";
    send.disabled = true;
    $("#clearChat").disabled = true;
    const wait = say("Печатаю…");
    try {
        const data = await post("ai", {
            prompt,
            weather: $("#useWeather").checked,
            ...($("#useWeather").checked ? locationPoint : {}),
        });
        wait.textContent = data.answer;
        if (data.failure) {
            const retry = document.createElement("button");
            retry.textContent = "Повторить запрос";
            retry.onclick = () => {
                if (!send.disabled && !field.value) {
                    field.value = prompt;
                    retry.remove();
                    $("#ask").requestSubmit();
                } else field.focus();
            };
            wait.append(document.createElement("br"), retry);
        }
        if (data.points?.length >= 2) {
            const label = document.createElement("p");
            label.textContent = data.points.map((p) => p.name).join(" → ");
            const btn = document.createElement("button");
            btn.textContent = "+ Добавить маршрут";
            btn.onclick = () => {
                sessionStorage.setItem(
                    "roadAI.points",
                    JSON.stringify(data.points),
                );
                location.assign(root + "?ai=1");
            };
            wait.append(label, btn);
        }
    } catch (err) {
        wait.textContent =
            "Не удалось отправить сообщение. Проверь подключение или повтори через минуту.";
        if (!field.value) field.value = prompt;
    } finally {
        send.disabled = false;
        $("#clearChat").disabled = false;
        messages.scrollTop = messages.scrollHeight;
    }
};

let locationPoint = {};
const locate = $("#locate"),
    originState = $("#originState"),
    cityText = originState.textContent;
locate.onclick = () => {
    if (locationPoint.lat != null) {
        locationPoint = {};
        originState.textContent = cityText;
        locate.textContent = "Моё местоположение";
        return;
    }
    const failed = () => {
        locate.disabled = false;
        originState.textContent = "Геолокация недоступна · " + cityText;
    };
    if (!navigator.geolocation) return failed();
    locate.disabled = true;
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            locate.disabled = false;
            locationPoint = {
                lat: +coords.latitude.toFixed(2),
                lon: +coords.longitude.toFixed(2),
            };
            originState.textContent = "Старт · ваше местоположение";
            locate.textContent = "Сбросить геопозицию";
            $("#useWeather").checked = true;
        },
        failed,
        { timeout: 8000, maximumAge: 300000 },
    );
};
