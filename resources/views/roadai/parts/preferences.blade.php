<dialog id="prefs" aria-labelledby="prefsTitle" @if(request('setup')) data-auto @endif>
<button class="x" data-close aria-label="Закрыть">×</button>
<form class="stack" action="{{ route('ra.profile') }}" method="post">@csrf
<input type="hidden" name="setup" value="{{ request()->boolean('setup')?1:0 }}">
@php($saved=$profile->preferences_saved??($profile->city!=='Тюмень'||$profile->budget!=15000||$profile->interests!==null))
<div class="prefsBody stack"><em class="kicker">Настройки поездок</em>
<div><h1 id="prefsTitle">Ваши интересы в дороге</h1><p>Подберём маршрут под ваши планы и бюджет.</p></div>
<div class="row flow">
@foreach(config('roadai.interests') as $i=>$tag)
<label class="choice"><input type="checkbox" name="interests[]" value="{{ $tag }}" @checked(in_array($tag,$profile->interests??[]))><span>{{ ['🏔️','🍔','🏛️','⛺','🏖️','📸'][$i] }} {{ $tag }}</span></label>
@endforeach
</div>
<div><h4>Темп путешествия</h4><div class="seg row">@foreach(['Спокойный','Комфортный','Активный'] as $v)
<label class="choice"><input type="radio" name="pace" required value="{{ $v }}" @checked($saved && $profile->pace===$v)><span>{{ $v }}</span></label>
@endforeach</div></div>
<div class="two">
<label>Город выезда<input name="city" required maxlength="100" placeholder="Ваш город" value="{{ old('city',$saved?$profile->city:'') }}"></label>
<label>Бюджет, ₽ (0 — любой)<input name="budget" type="number" min="0" max="10000000" required placeholder="0" value="{{ old('budget',$saved?$profile->budget:'') }}"></label>
<label>Ночлег<select name="lodging" required><option value="">Выберите ночлег</option>@foreach(['Отель','Кемпинг','Апартаменты','Без ночёвки'] as $v)<option @selected($saved && $profile->lodging===$v)>{{ $v }}</option>@endforeach</select></label>
<label class="row"><input type="checkbox" name="accessible" @checked($profile->accessible)> Только места с отметкой о доступности для колясок</label>
</div>
<label>О себе для попутчиков<textarea name="bio" maxlength="350">{{ $profile->bio }}</textarea></label>
</div><button>Применить профиль для ИИ</button>
</form></dialog>
