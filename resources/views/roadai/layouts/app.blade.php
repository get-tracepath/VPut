<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}"><meta name="referrer" content="strict-origin-when-cross-origin">
<meta name="theme-color" content="#087666">
<meta name="description" content="VPut — планирование автопутешествий, расчёт бюджета и поиск попутчиков.">
@if(!request()->routeIs('ra.home','ra.privacy'))<meta name="robots" content="noindex,nofollow">@else
<meta property="og:type" content="website"><meta property="og:title" content="@yield('title','VPut')"><meta property="og:description" content="Планирование автопутешествий, расчёт бюджета и поиск попутчиков."><meta property="og:url" content="{{ url()->current() }}">
@endif
<link rel="icon" href="{{ asset('favicon-vput.svg') }}" type="image/svg+xml">
<link rel="manifest" href="{{ asset('vput.webmanifest') }}">
<link rel="apple-touch-icon" href="{{ asset('vput-192.png') }}">
<script type="module" src="{{ asset('roadai-assets/js/pwa.js') }}"></script>
<title>@yield('title','Планировщик') · VPut</title>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/base.css') }}?v=guide1">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/screens.css') }}?v=guide1">
<script type="module" src="{{ asset('roadai-assets/js/app.js') }}"></script>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/drive.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/inbox.css') }}?v=guide1">
@stack('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/club.css') }}?v=guide1">
<script type="module" src="{{ asset('roadai-assets/js/club.js') }}?v=2"></script>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/navigation.css') }}?v=guide1">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/guide.css') }}">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/workspace.css') }}">
<script type="module" src="{{ asset('roadai-assets/js/forms.js') }}?v=2"></script>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/design.css') }}">
<script type="module" src="{{ asset('roadai-assets/js/design.js') }}?v=5"></script>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/vput-ui.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/mockup.css') }}?v=7">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/communication-map.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/cabinet-place.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/travel.css') }}">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/adaptive.css') }}">
</head>
<body class="club" data-page="{{ request()->route()?->getName() }}" data-root="{{ route('ra.plan') }}">
<header class="siteHeader"><div class="wrap bar row">
<a class="brand row" href="{{ route('ra.home') }}"><span class="logo"><svg width="26" height="26" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="white"/><path d="M17 7l-3 7-7 3 3-7z" fill="#087666"/><circle cx="12" cy="12" r="1" fill="white"/></svg></span><strong>V<em>Put</em></strong></a>
@if(!request()->routeIs('ra.shared','staff.login','staff.home','ra.admin'))
<nav class="row primaryNav" aria-label="Основное меню">
<a href="{{ route('ra.home') }}" class="mobileHome {{ request()->routeIs('ra.home')?'active':'' }}" @if(request()->routeIs('ra.home')) aria-current="page" @endif>
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true"><path d="M3 10 12 3l9 7v11h-6v-7H9v7H3z"/></svg>
    <span class="navShort">Главная</span>
</a>
@foreach([
    'plan'=>['Планировщик','Маршрут','M4 19h11a4 4 0 1 0 0-8H9a3 3 0 1 1 0-6h10M16 2l3 3-3 3'],
    'drivers'=>['Найти поездку','Поиск','M10 3a7 7 0 1 0 0 14 7 7 0 0 0 0-14M15 15l6 6'],
    'people'=>['Чаты и заявки','Чаты','M3 5h18v13H9l-6 4zM7 10h10M7 14h6'],
    'ai'=>['ИИ-помощник','ИИ','M12 2l3 7 7 3-7 3-3 7-3-7-7-3 7-3z'],
] as $key=>[$label,$short,$path])
@php($selected=request()->routeIs('ra.'.$key) || ($key==='people' && request()->routeIs('ra.chat','ra.chats')) || ($key==='drivers' && request()->routeIs('ra.show')))
<a @class(['active'=>$selected]) @if($selected) aria-current="page" @endif href="{{ route($key==='people'?'ra.chats':'ra.'.$key) }}">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg>
    <span class="navLong">{{ $label }}</span><span class="navShort">{{ $short }}</span>
    @if($key==='people' && auth()->check())<span class="counter mobileUnread" @if(empty($inbox['messages'])) hidden @endif data-unread="messages">{{ $inbox['messages']??0 }}</span>@endif
</a>
@endforeach
<a class="howNav" href="{{ route('ra.home') }}#how-it-works">Как это работает</a>
</nav>
@endif
@if(auth()->check() && !request()->routeIs('ra.shared'))
<div class="row inboxTools">
@include('roadai.inbox.tools',['inbox'=>$inbox??\App\RoadAI\Models\InboxItem::totals()])
<a class="myAccount row" aria-label="Личный кабинет" title="Личный кабинет" href="{{ route('ra.account') }}"><span class="headerName">{{ auth()->user()->name }}</span>
@php($headerPhoto = \App\RoadAI\Models\Identity::whereKey(auth()->id())->value('photo'))
@if($headerPhoto && \Illuminate\Support\Facades\Storage::disk('local')->exists($headerPhoto))
<img class="headerAvatar" alt="" src="{{ route('ra.avatar',auth()->user()) }}?v={{ substr(hash('sha256',$headerPhoto),0,16) }}">
@else
<b class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</b>
@endif
</a></div>
@elseif(request()->routeIs('ra.login','ra.signup','ra.forgot','ra.reset','staff.login'))
<a class="entryBack" href="{{ route('ra.home') }}">← На главную</a>
@else
<div class="row authLinks"><a class="loginLink" href="{{ config('roadai.auth')?route('ra.login'):config('roadai.login') }}">Войти</a>@if(config('roadai.auth'))<a class="btn" href="{{ route('ra.signup') }}">Регистрация</a>@endif</div>
@endif
</div></header>
@if(isset($profile)&&!request()->routeIs('ra.home','ra.shared'))
@include('roadai.parts.preferences')
@endif
<main class="wrap stack">
@if($errors->any())<div class="notice trouble" role="alert">{{ $errors->first() }}</div>@endif
@if(session('ok'))<div class="notice" role="status">{{ session('ok') }}</div>@endif
@if($errors->any())<div hidden id="fieldErrors" data-fields="{{ json_encode($errors->getBag('default')->messages()) }}" data-action="{{ session('failedAction') }}"></div>@endif
@yield('content')
</main>
@if(auth()->check() && !request()->routeIs('ra.shared'))
<script type="module" src="{{ asset('roadai-assets/js/inbox.js?v=2') }}"></script>
@endif
@if(!request()->routeIs('ra.plan','staff.login','staff.home','ra.admin'))<footer class="wrap"><a href="{{ route('ra.privacy') }}">Конфиденциальность</a></footer>@endif
<script type="module" src="{{ asset('roadai-assets/js/viewport.js') }}"></script>
@stack('scripts')
<script type="module" src="{{ asset('roadai-assets/js/fuel-prices.js') }}?v=2"></script>
</body></html>

