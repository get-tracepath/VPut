<form class="stack" method="post" action="{{ route('ra.publish',$trip) }}">@csrf
<p>Укажите для встречи общественное место. Не публикуйте домашний адрес. Пользователи увидят имя, описание профиля, дату, маршрут, машину и смету. Укажите дополнительные места сверх базового экипажа.</p>
<label>Свободных мест<input type="number" name="seats" min="1" max="12" placeholder="Количество" required></label>
<button>Опубликовать поездку</button></form>
