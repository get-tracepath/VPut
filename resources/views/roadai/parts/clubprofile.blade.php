<section class="card stack" id="profile">
<div class="row spread flow"><h1>О себе</h1>
@if($profile->role==='admin')<a href="{{ route('staff.home') }}">Администрирование</a>@endif
@if(config('roadai.auth'))<form method="post" action="{{ route('ra.logout') }}">@csrf<button class="soft">Выйти</button></form>@endif</div>
@include('roadai.parts.person',['traveller'=>auth()->user()])
<div class="row flow"><button class="soft" data-open="prefs">Интересы и темп</button><button class="soft" data-open="settings">Имя и пароль</button>
<small>Регистрация · {{ auth()->user()->created_at?->format('d.m.Y') }}</small></div>
<details open><summary>Изменить профиль</summary>
<form method="post" enctype="multipart/form-data" action="{{ route('ra.edit') }}" class="stack">@csrf
@include('roadai.parts.photo',['field'=>'picture','remove'=>'remove_photo','url'=>$identity->photo?route('ra.avatar',auth()->user()):null,'caption'=>'Фото профиля'])
<div class="two"><label>Дата рождения<input type="date" min="1900-01-02" max="{{ today()->subDay()->toDateString() }}" name="birthday" value="{{ $identity->birthday?->format('Y-m-d') }}"></label>
<label>Пол<select name="gender"><option value="">Не указан</option>@foreach(['Женский','Мужской'] as $g)<option @selected($identity->gender===$g)>{{ $g }}</option>@endforeach</select></label></div>
<label>О себе<textarea name="bio" maxlength="350">{{ $profile->bio }}</textarea></label>
<small>Возраст, пол, фото, имя, описание и интересы видны участникам сервиса. Не указывайте контакты. Смена данных личности потребует повторной проверки.</small>
<button>Сохранить профиль</button></form></details>
</section>
