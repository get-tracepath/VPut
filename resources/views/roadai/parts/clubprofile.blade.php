<section class="card stack" id="profile">
<div class="row spread flow"><h1>О себе</h1>
@if($profile->role==='admin')<a href="{{ route('ra.admin') }}">Администрирование</a>@endif
@if(config('roadai.auth'))<form method="post" action="{{ route('ra.logout') }}">@csrf<button class="soft">Выйти</button></form>@endif</div>
@include('roadai.parts.person',['traveller'=>auth()->user()])
<div class="row flow"><button class="soft" data-open="prefs">Интересы и темп</button><button class="soft" data-open="settings">Имя и пароль</button>
<small>Регистрация · {{ auth()->user()->created_at?->format('d.m.Y') }}</small></div>
<details open><summary>Изменить профиль</summary>
<form method="post" enctype="multipart/form-data" action="{{ route('ra.edit') }}" class="stack">@csrf
<label>Фото до 3 МБ<input type="file" name="picture" accept="image/jpeg,image/png,image/webp"></label>
@if($identity->photo)<label class="tick"><input type="checkbox" name="remove_photo" value="1"> Удалить фото</label>@endif
<div class="two"><label>Дата рождения<input type="date" name="birthday" value="{{ $identity->birthday?->format('Y-m-d') }}"></label>
<label>Пол<select name="gender"><option value="">Не указан</option>@foreach(['Женский','Мужской'] as $g)<option @selected($identity->gender===$g)>{{ $g }}</option>@endforeach</select></label></div>
<label>О себе<textarea name="bio" maxlength="350">{{ $profile->bio }}</textarea></label>
<small>Возраст, пол, фото, имя, описание и интересы видны участникам сервиса. Не указывайте контакты. Смена данных личности потребует повторной проверки.</small>
<button>Сохранить профиль</button></form></details>
</section>
