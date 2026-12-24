<form class="stack" method="post" action="{{ route('ra.publish',$trip) }}">@csrf
<p>Укажите для встречи общественное место. Не публикуйте домашний адрес. Пользователи увидят имя, описание профиля, дату, маршрут, машину и смету. Укажите дополнительные места сверх базового экипажа.</p>
<label>Фиксированная цена за место, ₽<input type="number" min="1" max="1000000" name="fixed_rubles" placeholder="Делить расходы" value="{{ $trip->seat_price ?? null ? $trip->seat_price / 100 : '' }}"></label>
<small>Оставьте поле пустым для разделения расходов. По умолчанию цена одинакова на всех участках.</small>
@if($trip->points->first()?->route_ppm!==null)<label class="tick"><input type="checkbox" name="by_distance" value="1" @checked(!empty($trip->by_distance))> Снизить фиксированную цену пропорционально длине участка</label>@endif
<label>Свободных мест<input type="number" name="seats" min="1" max="12" placeholder="Количество" required></label>
<button>Опубликовать поездку</button></form>

