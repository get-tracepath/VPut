@extends('roadai.layouts.app')
@section('title','Личный кабинет')
@section('content')

@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/cabinet.js') }}"></script>@endpush
<div class="desk">
<aside class="deskLeft">
<div class="row who">
@if($identity->photo)<img alt="" class="face" src="{{ route('ra.avatar',auth()->user()) }}">@else<span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span>@endif
<div><strong>{{ auth()->user()->name }}</strong><small>{{ $identity->verified_at?'Телефон подтверждён':'Подтвердите телефон' }}</small></div></div>
<nav aria-label="Личный кабинет" class="deskMenu" data-open-tab="{{ $errors->hasAny(['model','image','body_type','fuel','consumption'])?'#garage':(request('side')?'#requests':(request('as')?'#rides':'#profile')) }}">
@foreach(['profile'=>['О себе','M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0'],'garage'=>['Гараж','M3 16v-5l3-7h12l3 7v5H3M3 10h18M6 17v3m12-3v3M6 13h2m8 0h2'],'rides'=>['Мои поездки','M4 19h11a4 4 0 1 0 0-8H9a3 3 0 1 1 0-6h10M16 2l3 3-3 3'],'requests'=>['Заявки','M3 5h18v14H3zM3 6l9 7 9-7'],'reviews'=>['Отзывы','M12 2l3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z'],'security'=>['Безопасность','M12 2l8 3v6q0 7-8 11-8-4-8-11V5zM8 11l3 3 5-6'],'settings-panel'=>['Уведомления и SOS','M4 17h16l-2-4V9a6 6 0 0 0-12 0v4zM10 20h4']] as $anchor=>[$label,$path])
<a href="#{{ $anchor }}"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="{{ $path }}"/></svg>{{ $label }}</a>
@endforeach
</nav></aside>
<div class="deskBody">
@include('roadai.parts.clubprofile')
<dialog id="settings"><button data-close class="x" aria-label="Закрыть">×</button>
<h2>Настройки аккаунта</h2><hr>
<form method="post" class="stack" action="{{ route('ra.name') }}">@csrf
@php([$given,$family]=array_pad(explode(' ', auth()->user()->name,2),2,''))
<div class="two"><label>Имя<input name="name" maxlength="39" required value="{{ old('name',$given) }}"></label>
<label>Фамилия<input name="surname" maxlength="39" required value="{{ old('surname',$family) }}"></label></div><button>Сохранить имя</button></form>
<hr><form method="post" class="stack" action="{{ route('ra.password') }}">@csrf
<h2>Смена пароля</h2>
<label>Текущий пароль<input name="current_password" type="password" autocomplete="current-password" required></label>
<label>Новый пароль от 10 символов<input name="password" type="password" minlength="10" autocomplete="new-password" required></label>
<label>Повторите пароль<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
<button>Изменить пароль</button></form></dialog>


@include('roadai.parts.history')
@include('roadai.parts.requests')
@include('roadai.parts.security')
@include('roadai.parts.garage')
<section class="card stack" id="reviews"><h2>Отзывы обо мне</h2>@forelse($reviews as $item)<article class="tile"><b>★ {{ $item->rating }} · {{ $item->created_at->format('d.m.Y') }}</b><p>{{ $item->comment }}</p></article>@empty<p class="vacant">Здесь появятся отзывы участников поездок.</p>@endforelse</section>
</div></div>
@endsection
