<section class="card stack" id="profile">
<div class="row spread flow profileHeading"><h1>О себе</h1><button type="button" class="soft" data-open="prefs">Ваши интересы</button></div>
<div>
<form method="post" enctype="multipart/form-data" action="{{ route('ra.edit') }}" class="stack">@csrf
@include('roadai.parts.photo',['field'=>'picture','remove'=>'remove_photo','url'=>$identity->photo?route('ra.avatar',auth()->user()):null,'caption'=>'Фотография профиля (до 3 МБ)','initials'=>mb_strtoupper(mb_substr(auth()->user()->name,0,1))])
@php([$given,$family]=array_pad(explode(' ', auth()->user()->name,2),2,''))
<div class="two"><label>Имя<input name="name" placeholder="Введите имя" maxlength="39" required value="{{ old('name',$given) }}"></label>
<label>Фамилия<input name="surname" placeholder="Введите фамилию" maxlength="39" required value="{{ old('surname',$family) }}"></label></div><div class="two"><label>Дата рождения<input type="date" min="1900-01-02" max="{{ today()->subDay()->toDateString() }}" name="birthday" value="{{ $identity->birthday?->format('Y-m-d') }}"></label>
<label>Пол<select name="gender"><option value="">Не указан</option>@foreach(['Женский','Мужской'] as $g)<option @selected($identity->gender===$g)>{{ $g }}</option>@endforeach</select></label></div>
<label>О себе<textarea name="bio" placeholder="Расскажите о себе для будущих попутчиков" maxlength="350">{{ $profile->bio }}</textarea></label>
<small>Возраст, пол, фото, имя, описание и интересы видны участникам сервиса. Не указывайте контакты. После изменения имени, даты рождения, пола или фото права нужно подтвердить заново.</small>
<button>Сохранить профиль</button></form></div>
<div class="row spread flow profileUtilities"><button type="button" class="soft" data-open="settings">Сменить пароль</button><small>Регистрация · {{ auth()->user()->created_at?->format('d.m.Y') }}</small>@if(config('roadai.auth'))<form method="post" action="{{ route('ra.logout') }}">@csrf<button class="soft">Выйти</button></form>@endif</div>
</section>
