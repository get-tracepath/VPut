@extends('roadai.layouts.app')
@section('title','Личный кабинет')
@section('content')

@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/cabinet.js?v=2') }}"></script>@endpush
@php($summary=$trust->card(auth()->user()))
<div class="cabinet memberHome">
<header class="memberBanner">
    <div class="memberBio">
        @include('roadai.parts.avatar-button')
        <div>
            <h1>{{ auth()->user()->name }}</h1>
            <a href="#security">{{ $identity->verified_at?'✓ Телефон подтверждён':'Подтвердите телефон →' }}</a>
        </div>
    </div>
    <div class="memberCounts">
        <a href="{{ route('ra.account',['state'=>'done']) }}#rides"><strong>{{ $summary['completed'] }}</strong>Завершено</a>
        <a href="#reviews"><strong>{{ $summary['rating'] ? '★ '.number_format($summary['rating']->score,1,',','') : '—' }}</strong>Рейтинг</a>
        <a href="#garage"><strong>{{ $cars->count() }}</strong>В гараже</a>
    </div>
    @if(config('roadai.auth'))
    <form method="post" class="logOut" action="{{ route('ra.logout') }}">@csrf
        <button type="submit"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4H4v16h6M10 12h11m-5-5 5 5-5 5"/></svg>Выйти</button>
    </form>
    @endif
</header>
<div class="desk">
<aside class="deskLeft">
<nav aria-label="Личный кабинет" class="deskMenu" data-open-tab="{{ $errors->hasAny(['model','image','body_type','fuel','consumption'])?'#garage':($errors->hasAny(['contact_name','contact_number','events','reviews'])?'#settings-panel':($errors->hasAny(['current_password','password','phone','otp','confirm_delete'])?'#security':(request('as')||request('state')||request('side')?'#rides':'#profile'))) }}">
@foreach(['profile'=>['О себе','M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0'],'garage'=>['Гараж','M3 16v-5l3-7h12l3 7v5H3M3 10h18M6 17v3m12-3v3M6 13h2m8 0h2'],'rides'=>['Мои поездки','M4 19h11a4 4 0 1 0 0-8H9a3 3 0 1 1 0-6h10M16 2l3 3-3 3'],'reviews'=>['Отзывы','M12 2l3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z'],'security'=>['Безопасность','M12 2l8 3v6q0 7-8 11-8-4-8-11V5zM8 11l3 3 5-6'],'settings-panel'=>['Уведомления и SOS','M4 17h16l-2-4V9a6 6 0 0 0-12 0v4zM10 20h4']] as $anchor=>[$label,$path])
<a href="#{{ $anchor }}"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="{{ $path }}"/></svg>{{ $label }}</a>
@endforeach

</nav></aside>
<div class="deskBody">
@include('roadai.parts.clubprofile')
<dialog id="settings" @if($errors->has('password') || ($errors->has('current_password') && !$errors->has('confirm_delete') && !old('confirm_delete'))) data-auto @endif><button type="button" data-close class="x" aria-label="Закрыть">×</button>
<h2>Настройки аккаунта</h2><form method="post" class="stack" action="{{ route('ra.password') }}">@csrf
<h2>Смена пароля</h2>
<label>Текущий пароль<input name="current_password" type="password" autocomplete="current-password" required></label>
<label>Новый пароль от 10 символов<input name="password" type="password" minlength="10" autocomplete="new-password" required></label>
<label>Повторите пароль<input name="password_confirmation" type="password" autocomplete="new-password" required></label>
<button>Изменить пароль</button></form></dialog>


@include('roadai.parts.history')

@include('roadai.parts.security')
@include('roadai.parts.garage')
<section class="card stack" id="reviews"><h2>Отзывы обо мне</h2>@forelse($reviews as $item)<article class="tile"><b>★ {{ $item->rating }} · {{ $item->created_at->format('d.m.Y') }}</b>@if($item->tags)<div class="row flow">@foreach($item->tags as $tag)<span class="chip">{{ $tag }}</span>@endforeach</div>@endif @if($item->comment)<p>{{ $item->comment }}</p>@endif</article>@empty<p class="vacant">Здесь появятся отзывы участников поездок.</p>@endforelse</section>
</div></div></div>
@endsection
