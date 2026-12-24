for (const form of document.querySelectorAll('[data-booking]')) {
    const output = form.querySelector('output');
    const prices = JSON.parse(output.dataset.prices);
    const shares = JSON.parse(output.dataset.shares);
    const quote = document.querySelector('[data-seat-quote]');
    const money = n => (n / 100).toLocaleString('ru-RU', {minimumFractionDigits:2});
    const free = JSON.parse(output.dataset.free);
    function refresh() {
        const {pickup, dropoff, seats_count: seats} = form.elements;
        const a = Number(pickup.value), b = Number(dropoff.value);
        const limit = a < b ? Math.min(...free.slice(a,b)) : 0;
        seats.max = String(limit);
        form.querySelector('button').disabled = !limit || !seats.validity.valid;
        const total = prices[seats.valueAsNumber-1];
        if (quote) {
            const range = shares[seats.valueAsNumber-1];
            quote.textContent = limit && seats.validity.valid && range
                ? [...new Set(range)].map(money).join('–') + ' ₽' : '—';
        }
        output.textContent = a >= b ? 'Выберите высадку после посадки.' :
            !limit ? 'На участке нет свободных мест.' :
            'Свободно мест · '+limit+(seats.validity.valid ? ' · За группу '+(total/100).toLocaleString('ru-RU')+' ₽' : '');
    }
    form.addEventListener('input',refresh);
    refresh();
}
