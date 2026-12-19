<h2>Условия и публикация</h2>
<label>Свободных мест<input type="number" name="publish_seats" min="1" max="12" value="1"></label>
<div class="row flow termChips" aria-label="Быстрые условия">
@foreach(['ac'=>['❄ Кондиционер','Есть кондиционер'],'smoke'=>['🚭 Не курить','Не курить'],'pets'=>['🐾 Питомцы ок','Можно с животными'],'luggage'=>['🧳 Багаж','Большой багаж']] as $key=>[$title,$choice])
<button type="button" class="soft" data-term="{{ $key }}" data-choice="{{ $choice }}" aria-pressed="false">{{ $title }}</button>
@endforeach
</div>
<details class="termOptions" open><summary>Все условия поездки</summary><div class="two">
@foreach(config('roadclub.options') as $key=>[$label,$choices])
<label>{{ $label }}<select name="{{ $key }}" required><option value="">Выберите условие</option>@foreach($choices as $choice)<option @selected(($copy?->conditions[$key]??null)===$choice)>{{ $choice }}</option>@endforeach</select></label>
@endforeach
</div></details>
<label>Комментарий водителя<textarea name="driver_note" maxlength="500" placeholder="Например, встречаемся у главного входа на вокзал">{{ $copy?->driver_note }}</textarea></label>
<small>После публикации пассажиры увидят ваше имя, маршрут, дату, машину и смету. Укажите общественное место встречи; не публикуйте личные данные.</small>

