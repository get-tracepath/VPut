@extends('roadai.layouts.app')
@section('title','Личный кабинет')
@section('content')

@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/cabinet.js?v=4') }}"></script>@endpush
@php($summary=$trust->card(auth()->user()))
<div class="mySpace cabinet">
<div class="meTop">
    <div class="meIdentity">
        @include('roadai.parts.avatar-button')
        <div>
            <h1>{{ auth()->user()->name }}</h1>
            @if($profile->city)<span>{{ $profile->city }} · </span>@endif
            <a href="#security">{{ $identity->verified_at?'✓ Телефон подтверждён':'Подтвердите телефон →' }}</a>
        </div>
    </div>
    @if(config('roadai.auth'))
    <form method="post" class="meLogout" action="{{ route('ra.logout') }}">@csrf
        <button type="submit"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 4H4v16h6M10 12h11m-5-5 5 5-5 5"/></svg>Выйти</button>
    </form>
    @endif
</div>
<div class="meGrid">
<aside>
<button type="button" class="meSwitch" aria-expanded="false" aria-controls="meNav" hidden>
<span>Обзор</span><span>Все разделы ⌄</span>
</button>
<nav id="meNav" aria-label="Личный кабинет" class="deskMenu" data-open-tab="{{ $errors->hasAny(['model','image','body_type','fuel','consumption'])?'#garage':($errors->hasAny(['contact_name','contact_number','events','reviews'])?'#settings-panel':($errors->hasAny(['current_password','password','phone','otp','confirm_delete'])?'#security':(request('as')||request('state')||request('side')?'#rides':($errors->any() || request('setup')?'#profile':'#overview')))) }}">
@foreach(['overview'=>['Обзор','M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z'],'profile'=>['О себе','M16 8a4 4 0 1 1-8 0 4 4 0 1 1 8 0M4 21a8 7 0 0 1 16 0'],'garage'=>['Гараж','M3 16v-5l3-7h12l3 7v5H3M3 10h18M6 17v3m12-3v3M6 13h2m8 0h2'],'rides'=>['Мои поездки','M4 19h11a4 4 0 1 0 0-8H9a3 3 0 1 1 0-6h10M16 2l3 3-3 3'],'reviews'=>['Отзывы','M12 2l3 6 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z'],'security'=>['Безопасность','M12 2l8 3v6q0 7-8 11-8-4-8-11V5zM8 11l3 3 5-6'],'settings-panel'=>['Уведомления и SOS','M4 17h16l-2-4V9a6 6 0 0 0-12 0v4zM10 20h4']] as $anchor=>[$label,$path])
<a href="#{{ $anchor }}"><svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="{{ $path }}"/></svg>{{ $label }}</a>
@endforeach

</nav></aside>
<div class="deskBody">
<section id="overview">
<div class="meRoute">
<svg class="meRoad" viewBox="0 0 310 180" aria-hidden="true" fill="none">
<g stroke="#c3e6da" stroke-width="2"><path d="M25 0l256 180M68 0l242 150M133 0l177 106M212 0l98 62M36 180L176 0M97 180L238 0M168 180L304 0M235 180L310 82"/><path stroke-width="13" stroke="white" d="M8 175L137 38l94 72 92-91"/><path stroke="#059669" stroke-linecap="round" stroke-linejoin="round" stroke-width="5" d="M80 99l57-61 94 72 46-46"/><circle cx="80" cy="99" r="8" fill="white" stroke="#059669" stroke-width="5"/><path fill="#047857" stroke="white" d="M277 69q-19-20-19-32a19 19 0 1 1 38 0q0 12-19 32z"/><circle cx="277" cy="37" r="6" fill="white"/></g></svg>
@if($nextTrip)
<small>{{ $nextTrip->started_at?'Текущая поездка':'Ближайшая поездка' }} · {{ $nextTrip->user_id==auth()->id()?'Я водитель':'Я пассажир' }}</small>
<h2>{{ $nextTrip->title() }}</h2>
<p>@include('roadai.parts.chat-date',['trip'=>$nextTrip]) · {{ $nextTrip->vehicle }}</p>
<a class="btn" href="{{ route('ra.show',$nextTrip) }}">Открыть поездку →</a>
@else
<small>Мои поездки</small><h2>Куда поедем?</h2>
<p>Пока нет запланированных поездок.</p>
<div class="row flow"><a class="btn" href="{{ route('ra.drivers') }}">Найти поездку</a><a href="{{ route('ra.plan') }}">Создать маршрут</a></div>
@endif
</div>
<div class="meLinks">
<a href="{{ route('ra.people',$pending?['waiting'=>1]:[]) }}"><span><b>Заявки</b><small>{{ $pending?'Ждут ответа: '.$pending:'Входящие и исходящие' }}</small></span><i>›</i></a>
<a href="{{ route('ra.chats') }}"><span><b>Чаты</b><small>{{ $inbox['messages']?'Непрочитанных: '.$inbox['messages']:'Переписка с попутчиками' }}</small></span><i>›</i></a>
</div>
    <div class="meStats">
        <a href="{{ route('ra.account',['state'=>'done']) }}#rides"><strong>{{ $summary['completed'] }}</strong>Завершено</a>
        <a href="#reviews"><strong>{{ $summary['rating'] ? '★ '.number_format($summary['rating']->score,1,',','') : '—' }}</strong>Рейтинг</a>
        <a href="#garage"><strong>{{ $cars->count() }}</strong>В гараже</a>
    </div>
</section>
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
