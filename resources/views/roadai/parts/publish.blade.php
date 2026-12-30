@if($trip->capacity <= $trip->crew)
<p>В машине нет свободных мест. Откройте копию поездки, чтобы уточнить вместимость и состав экипажа.</p>
@else
<form class="stack" method="post" action="{{ route('ra.publish',$trip) }}">@csrf
<p>Укажите для встречи общественное место. Не публикуйте домашний адрес. Пользователи увидят имя, описание профиля, дату, маршрут, машину и смету. Укажите дополнительные места сверх базового экипажа.</p>
<label>Свободных мест<input type="number" name="seats" min="1" max="{{ min(12,$trip->capacity-$trip->crew) }}" placeholder="Количество" required></label>
<button>Опубликовать поездку</button></form>
@endif
