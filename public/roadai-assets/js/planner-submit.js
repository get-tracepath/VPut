import {$,post} from './app.js';
import {tollKnown} from './planner-toll.js?v=2';

export function bindSubmit({form,fields,defaults,n,text,basket,validPoints,current}) {
    let lastSavePayload = '', lastSaveId = null;
    form.onsubmit = async (e) => {
        e.preventDefault();
        const {points,key}=current();
        if (!validPoints()) return;
        if ($("#avoid").checked && !key) {
            text("error", "Сначала постройте маршрут с объездом.");
            return;
        }
        if (basket.size) {
            $("#applyStops").focus();
            return;
        }
        const publish = e.submitter?.id === "publishTrip";
        if (publish && !fields.publish_seats.value) {
            fields.publish_seats.focus();
            text("error", "Укажите число свободных мест.");
            return;
        }
        const input = Object.fromEntries(new FormData(form));
        if (!publish) delete input.publish_seats;
        $("#save").disabled = $("#publishTrip").disabled = true;
        try {
            const payload = {
                ...input,
                ...Object.fromEntries(Object.keys(defaults).map((k) => [k, n(k)])),
                points,
                key,
                toll_known: tollKnown(fields.toll.value),
            };
            const signature = JSON.stringify(payload);
            if (signature !== lastSavePayload) {
                lastSavePayload = signature;
                lastSaveId = crypto.randomUUID();
            }
            const result = await post("trips", {...payload, request_id: lastSaveId});
            location.href = result.url;
        } catch (err) {
            text("error", err.message);
            if (err.fields) window.roadErrors(form, err.fields);
            $("#save").disabled = $("#publishTrip").disabled = false;
        }
    };
}
