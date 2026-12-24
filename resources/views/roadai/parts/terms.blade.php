<h2>Условия и публикация</h2>
<small>Расходы на весь маршрут делятся поровну между всеми, включая водителя. Доля меняется вместе с составом поездки.</small>
<label>Свободных мест для публикации<input type="number" name="publish_seats" min="1" max="12" placeholder="От 1 до 12"></label>
<div class="termGroups">
@foreach(['ac'=>'❄','smoke'=>'🚭','pets'=>'🐾','luggage'=>'🧳','seat'=>'🧸','talk'=>'💬','music'=>'♫','company'=>'◎'] as $key=>$icon)
@php([$label,$choices]=config('roadclub.options')[$key])
<fieldset class="termGroup"><legend>{{ $label }}</legend><div class="row flow termChips">
@foreach($choices as $choice)
<label class="termChip"><input type="radio" name="{{ $key }}" value="{{ $choice }}" required @checked(($copy?->conditions[$key]??null)===$choice)>
<span>{{ $icon }} {{ ['Есть кондиционер'=>'Кондиционер','Можно с животными'=>'Питомцы ок','Большой багаж'=>'Большой багаж','Есть детское кресло'=>'Детское кресло'][$choice]??$choice }}</span></label>
@endforeach
</div></fieldset>
@endforeach
</div>
<label>Комментарий водителя<textarea name="driver_note" maxlength="500" placeholder="Например, встречаемся у главного входа на вокзал">{{ $copy?->driver_note }}</textarea></label>
<small>После публикации пассажиры увидят ваше имя, маршрут, дату, машину и смету. Укажите общественное место встречи; не публикуйте личные данные.</small>

