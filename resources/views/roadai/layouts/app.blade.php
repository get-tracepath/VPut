<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}"><meta name="referrer" content="strict-origin-when-cross-origin">
<title>@yield('title','Планировщик') · RoadAI</title>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/base.css') }}?v=guide1">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/screens.css') }}?v=guide1">
<script type="module" src="{{ asset('roadai-assets/js/app.js') }}"></script>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/drive.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/inbox.css') }}?v=guide1">
@stack('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/club.css') }}?v=guide1">
<script type="module" src="{{ asset('roadai-assets/js/club.js') }}"></script>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/navigation.css') }}?v=guide1">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/guide.css') }}">
<link rel="stylesheet" href="{{ asset('roadai-assets/css/workspace.css') }}">
<script type="module" src="{{ asset('roadai-assets/js/forms.js') }}"></script>
<link rel="stylesheet" href="{{ asset('roadai-assets/css/design.css') }}">
<script type="module" src="{{ asset('roadai-assets/js/design.js') }}"></script>
</head>
<body class="club" data-page="{{ request()->route()?->getName() }}" data-root="{{ route('ra.plan') }}">
<header class="wrap bar row">
<a class="brand row" href="{{ route('ra.home') }}"><span class="logo"><svg width="26" height="26" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" fill="white"/><path d="M17 7l-3 7-7 3 3-7z" fill="#087666"/><circle cx="12" cy="12" r="1" fill="white"/></svg></span><strong>Road<em>AI</em></strong></a>
@if(isset($profile) && auth()->check() && !request()->routeIs('ra.shared'))
<nav class="row" aria-label="Основное меню">
@foreach(['plan'=>['＋','Создать поездку'],'drivers'=>['⌕','Найти поездку'],'people'=>['','Заявки и чаты'],'ai'=>['✦','ИИ-помощник']] as $key=>[$icon,$label])
<a class="{{ request()->routeIs('ra.'.$key)?'active':'' }}" @if(request()->routeIs('ra.'.$key)) aria-current="page" @endif href="{{ route('ra.'.$key) }}">{{ $label }}</a>
@endforeach
</nav>
<div class="row inboxTools">@include('roadai.inbox.tools')<a class="myAccount row" aria-label="Личный кабинет" title="Личный кабинет" href="{{ route('ra.account') }}"><span class="headerName">{{ auth()->user()->name }}</span><b class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</b></a></div>
@else
@if(request()->routeIs('ra.home'))
<div class="landnav row"><a href="#features">Возможности</a><a href="#split">Бюджет</a><a href="#faq">Вопросы</a></div>
@endif
@if(auth()->check() && request()->routeIs('ra.home'))
<div class="row inboxTools">@include('roadai.inbox.tools',['inbox'=>\App\RoadAI\Models\InboxItem::totals()])</div>
@endif
@if(request()->routeIs('ra.login','ra.signup','staff.login'))
<a class="entryBack" href="{{ route('ra.home') }}">← На главную</a>
@else
<a class="btn" href="{{ auth()->check()?route('ra.account'):(config('roadai.auth')?route('ra.login'):config('roadai.login')) }}">{{ auth()->check()?'Личный кабинет':'Войти' }}</a>
@endif
@endif
</header>
@if(isset($profile)&&!request()->routeIs('ra.home','ra.shared'))
@include('roadai.parts.preferences')
@endif
<main class="wrap stack">
@if($errors->any())<div class="notice trouble" role="alert">{{ $errors->first() }}</div>@endif
@if(session('ok'))<div class="notice">{{ session('ok') }}</div>@endif
@if($errors->any())<div hidden id="fieldErrors" data-fields="{{ json_encode($errors->getBag('default')->messages()) }}" data-action="{{ session('failedAction') }}"></div>@endif
@yield('content')
</main>
@if(auth()->check() && !request()->routeIs('ra.shared'))
<script type="module" src="{{ asset('roadai-assets/js/inbox.js') }}"></script>
@endif
@stack('scripts')
</body></html>
