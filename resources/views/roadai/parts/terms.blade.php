<hr><h2>Время и условия поездки</h2>
<label>Выезд по местному времени<input type="time" required name="leave_time" value="{{ $copy?->leave_time??'' }}"></label>
<div class="two">
@foreach(config('roadclub.options') as $key=>[$label,$choices])
<label>{{ $label }}<select name="{{ $key }}" required><option value="">Выберите условие</option>@foreach($choices as $choice)<option @selected(($copy?->conditions[$key]??null)===$choice)>{{ $choice }}</option>@endforeach</select></label>
@endforeach
</div>
<label>Комментарий водителя<textarea name="driver_note" maxlength="500" placeholder="Например, встречаемся у главного входа на вокзал">{{ $copy?->driver_note }}</textarea></label>
<small>Условия увидят пассажиры. Не указывайте личные данные и домашний адрес.</small>
