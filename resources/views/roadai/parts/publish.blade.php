<form class="stack" method="post" action="{{ route('ra.publish',$trip) }}">@csrf
<p>Укажите для встречи общественное место. Не публикуйте домашний адрес. Пользователи увидят имя, описание профиля, дату, маршрут, машину и смету. Укажите дополнительные места сверх базового экипажа.</p>
<label>Фиксированная цена за место, ₽<input type="number" min="1" max="1000000" name="fixed_rubles" placeholder="Делить расходы" value="{{ $trip->seat_price ?? null ? $trip->seat_price / 100 : '' }}"></label>
<small>Оставьте поле пустым для разделения расходов. Цена за место действует на любом участке.</small>
<label>Свободных мест<input type="number" name="seats" min="1" max="12" placeholder="Количество" required></label>
<button>Опубликовать поездку</button></form>

