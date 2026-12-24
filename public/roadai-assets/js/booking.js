for (const form of document.querySelectorAll('[data-booking]')) {
    const output = form.querySelector('output');
    const prices = JSON.parse(output.dataset.prices);
    const free = JSON.parse(output.dataset.free);
    function refresh() {
        const {pickup, dropoff, seats_count: seats} = form.elements;
        const a = Number(pickup.value), b = Number(dropoff.value);
        const limit = a < b ? Math.min(...free.slice(a,b)) : 0;
        seats.max = String(limit);
        form.querySelector('button').disabled = !limit || !seats.validity.valid;
        const progress=JSON.parse(output.dataset.progress);
        const price=Number(output.dataset.fare);
        const total=price ? seats.valueAsNumber*Math.max(1,Math.round(price*(progress[b]-progress[a])/1e6)) : prices[seats.valueAsNumber-1];
        output.textContent = a >= b ? 'Выберите высадку после посадки.' :
            !limit ? 'На участке нет свободных мест.' :
            'Свободно мест · '+limit+(seats.validity.valid ? ' · За группу '+(total/100).toLocaleString('ru-RU')+' ₽' : '');
    }
    form.addEventListener('input',refresh);
    refresh();
}
