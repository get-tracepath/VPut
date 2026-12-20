<section class="card stack" id="profile">
<div class="row spread flow profileHeading"><h1>О себе</h1><button type="button" class="soft" data-open="prefs">Ваши интересы</button></div>
<div class="row cabinetProfileIdentity">@include('roadai.parts.avatar-button')<div><strong>{{ auth()->user()->name }}</strong><small>Нажмите на фото, чтобы изменить его</small></div></div>
<form method="post" action="{{ route('ra.edit') }}" class="stack">@csrf
@php([$given,$family]=array_pad(explode(' ', auth()->user()->name,2),2,''))
<div class="two"><label>Имя<input name="name" placeholder="Введите имя" maxlength="39" required value="{{ old('name',$given) }}">@error('name')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror</label>
<label>Фамилия<input name="surname" placeholder="Введите фамилию" maxlength="39" required value="{{ old('surname',$family) }}">@error('surname')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror</label></div><div class="two"><label>Дата рождения<input type="date" min="1900-01-02" max="{{ today()->subDay()->toDateString() }}" name="birthday" value="{{ old('birthday',$identity->birthday?->format('Y-m-d')) }}">@error('birthday')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror</label>
<label>Пол<select name="gender"><option value="">Не указан</option>@foreach(['Женский','Мужской'] as $g)<option @selected(old('gender',$identity->gender)===$g)>{{ $g }}</option>@endforeach</select>@error('gender')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror</label></div>
<label>О себе<textarea name="bio" placeholder="Расскажите о себе для будущих попутчиков" maxlength="350">{{ old('bio',$profile->bio) }}</textarea>@error('bio')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror</label>
<small>Возраст, пол, фото, имя, описание и интересы видны участникам сервиса. Не указывайте контакты.</small>
<button>Сохранить профиль</button></form>
<div class="row spread flow profileUtilities"><small>Регистрация · {{ auth()->user()->created_at?->format('d.m.Y') }}</small>@if(config('roadai.auth'))<form method="post" action="{{ route('ra.logout') }}">@csrf<button class="soft">Выйти</button></form>@endif</div>
</section>

<dialog id="avatarDialog" aria-labelledby="avatarTitle" @if($errors->avatar->any()) data-auto @endif>
<div class="stack"><div class="row spread"><h2 id="avatarTitle">Фотография профиля</h2><button type="button" class="soft" data-close aria-label="Закрыть">✕</button></div>
<form method="post" enctype="multipart/form-data" action="{{ route('ra.avatar.update') }}" class="stack">@csrf
@include('roadai.parts.photo',['field'=>'picture','remove'=>'remove_photo','url'=>$identity->photo?route('ra.avatar',auth()->user()).'?v='.substr(hash('sha256',$identity->photo),0,16):null,'caption'=>'Фото профиля','initials'=>mb_strtoupper(mb_substr(auth()->user()->name,0,1))])
@error('picture','avatar')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror
@error('remove_photo','avatar')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror
<button>Сохранить фото</button></form></div></dialog>
