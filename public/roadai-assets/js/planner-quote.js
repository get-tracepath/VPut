import {post} from './app.js';
import {money} from './planner-budget.js';
import {tollKnown} from './planner-toll.js?v=2';

export function budgetPreview({fields,n,text,config,same,current}) {
    let quoteTimer, quoteSequence = 0, quoteSignature = "", quoteResult = null;
    function renderQuote(result) {
        const { litres, fuel, hotel, meals, toll, total, shares } = result || {};
        text("gasLabel", litres ? "Топливо (" + litres.toFixed(1) + " л)" : "Топливо");
        for (const [id, value] of Object.entries({
            gas: fuel, roads: toll, hotel, meals, total, share: shares?.[0],
        })) {
            text(id, id === "roads" && !tollKnown(fields.toll.value) ? "Не учтены" : Number.isFinite(value) ? money(value) : "—");
        }
        text("limit", !result ? "Заполните данные для расчёта" :
            +config.limit && total > config.limit * 100 ? "Выше бюджета" :
            tollKnown(fields.toll.value) ? "С учётом прочих трат" : "Тариф не включён");
    }
    return function calculate() {
        const {points,key}=current();
        const payload = Object.fromEntries(["km","crew","consumption","factor","price","days","rooms","nights","night","food","toll","extra"].map(k => [k,n(k)]));
        payload.key = key;
        const signature = JSON.stringify(payload);
        if (signature !== quoteSignature) {
            quoteSignature = signature;
            clearTimeout(quoteTimer);
            const sequence = ++quoteSequence;
            quoteResult = null;
            renderQuote(null);
            if (payload.km > 0 && payload.crew > 0 && payload.days > 0 && payload.price > 0 && payload.consumption > 0 && payload.rooms > 0) {
                text("limit", "Расчёт бюджета…");
                quoteTimer = setTimeout(async () => {
                    try {
                        const result = await post("budget-quote", payload);
                        if (sequence !== quoteSequence) return;
                        quoteResult = result;
                        renderQuote(result);
                    } catch {
                        if (sequence !== quoteSequence) return;
                        quoteSignature = "";
                        text("limit", "Не удалось рассчитать бюджет. Проверьте данные.");
                    }
                }, 300);
            }
        } else if (quoteResult) {
            renderQuote(quoteResult);
        }
        text(
            "direction",
            points[0].name && points.at(-1).name && !same()
                ? points[0].name + " → " + points.at(-1).name
                : "Новая поездка",
        );
        text(
            "summary",
            [
                n("km") ? n("km") + " км" : "",
                n("minutes")
                    ? Math.floor(n("minutes") / 60) +
                      " ч " +
                      (n("minutes") % 60) +
                      " мин"
                    : "",
                fields.vehicle.value,
            ]
                .filter(Boolean)
                .join(" · "),
        );
        text("routeKm", n("km") ? " · " + n("km").toLocaleString("ru-RU") + " км" : "");
        text("crew", n("crew") ? "На " + n("crew") + " чел." : "");
        text("totalLabel", tollKnown(fields.toll.value) ? "Весь бюджет" : "Без платных участков");
    }
}
