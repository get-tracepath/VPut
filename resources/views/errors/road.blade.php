<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>{{ $code }} · {{ $title }} · VPut</title>
<link rel="stylesheet" href="/roadai-assets/css/site.css?v=1">
<link rel="stylesheet" href="/roadai-assets/css/error.css?v=3"><link rel="stylesheet" href="/roadai-assets/css/finish.css?v=1"></head>
<body class="errorPage"><main>
<div class="land" aria-hidden="true">
<svg preserveAspectRatio="xMidYMid slice" viewBox="0 0 460 352" width="460" height="352" fill="none">
<defs>
<pattern id="grid" width="94" height="76" patternUnits="userSpaceOnUse" patternTransform="rotate(-23)">
<path d="M0 0H94V76H0Z" stroke="#fff" stroke-width="8"/>
</pattern>
<g id="car">
    <rect x="-19" y="-35" width="38" height="70" rx="13" fill="currentColor" stroke="white" stroke-width="3"/>
    <rect x="-15" y="-21" width="30" height="44" rx="8" fill="#163a39"/>
    <rect x="-13" y="-10" width="26" height="24" rx="5" fill="currentColor"/>
    <path d="M-12 -29h6m12 0h6" stroke="white" stroke-width="4" stroke-linecap="round"/>
</g>
<g id="barrier">
    <path d="M-85 0v42m170 0V0" stroke="#1b4446" stroke-width="12"/>
    <rect x="-104" y="-14" width="208" height="28" rx="6" fill="white" stroke="#153c40" stroke-width="3"/>
    <path d="M-90 12l18 -24m16 24l18 -24m16 24l18 -24m16 24l18 -24m16 24l18 -24m16 24l18 -24" stroke="#e84f35" stroke-width="13"/>
</g>
<g id="cone"><path d="M-16 0L-3 -45H3L16 0" fill="#ff803b" stroke="#fff" stroke-width="3"/><path d="M-10 -16H10" stroke="white" stroke-width="7"/><path d="M-19 0H19" stroke="#143f40" stroke-width="7" stroke-linecap="round"/></g>
<path id="road" d="{{ $code == 404 ? 'M230 370V212Q230 169 180 135L45 22M230 212Q230 169 280 135L415 22' : 'M230 360V-8' }}"/>
</defs>
<rect width="460" height="352" fill="#e1eee7"/>
<path d="M-5 84L149 12L181 81L62 136L70 159L0 188ZM323 352L278 257L460 174V352" fill="#b9e2c6"/>
<rect width="460" height="352" fill="url(#grid)"/>
<path d="M320 -20Q444 120 359 185T366 370" stroke="#a3d8e6" stroke-width="32"/>
<use href="#road" stroke="#fff" stroke-width="96"/><use href="#road" stroke="#126759" stroke-width="82"/>
<use href="#road" stroke="#ffffff99" stroke-width="4" stroke-dasharray="10 9" class="trail"/>
@if($code == 404)
    <use href="#car" x="230" y="238" color="#ff8143"/>
    <g class="float">
        <path d="M230 153Q187 111 187 86a43 43 0 1 1 86 0Q273 111 230 153" fill="#ffae37" stroke="white" stroke-width="5"/>
        <path d="M216 78a14 14 0 1 1 21 12q-7 3 -7 8m0 12v1" stroke="#163a39" stroke-width="8" stroke-linecap="round"/>
    </g>
@elseif($code == 403)
    <use href="#car" x="230" y="248" color="#ffb02d"/>
    <use href="#barrier" x="230" y="163"/>
    <g class="float"><circle cx="230" cy="90" r="44" fill="#db4239" stroke="white" stroke-width="6"/><path d="M203 90H257" stroke="white" stroke-width="15"/></g>
@elseif($code == 419)
    <rect x="101" y="110" width="128" height="158" rx="12" fill="#2f726b" stroke="white" stroke-width="6"/>
    <path d="M103 187H225" stroke="white" stroke-width="4"/>
    <use href="#car" transform="translate(166 228) rotate(90)" color="#ff9d30"/>
    <rect x="124" y="121" width="52" height="52" rx="9" fill="#2266cb" stroke="white" stroke-width="3"/>
    <path d="M143 162V134h9a9 9 0 1 1 0 18h-9" stroke="white" stroke-width="6"/>
    <circle cx="261" cy="145" r="65" fill="white" stroke="#173f42" stroke-width="9"/>
    <path d="M261 145l-26 -21" stroke="#173f42" stroke-linecap="round" stroke-width="10"/>
    <path d="M261 145v-48" stroke="#f57b34" stroke-linecap="round" stroke-width="7" class="minute"/>
@elseif($code == 429)
    <use href="#car" x="230" y="127" color="#ffad2a"/><use href="#car" x="230" y="209" color="#4bc5c2"/><use href="#car" x="230" y="291" color="#ff7948"/>
    <path d="M184 74H275M306 198V255" stroke="white" stroke-width="8"/>
    <rect x="271" y="47" width="70" height="164" rx="24" fill="#163941" stroke="white" stroke-width="5"/>
    <circle cx="306" cy="83" r="19" fill="#ff5742" class="signal"/><circle cx="306" cy="129" r="18" fill="#947739"/><circle cx="306" cy="175" r="18" fill="#307366"/>
@else
    <use href="#barrier" x="230" y="180"/>
    <g class="float"><path d="M230 50L172 148H288Z" fill="#ffc047" stroke="#183d40" stroke-width="10" stroke-linejoin="round"/>
    <path d="M230 89v19m0 18v1" stroke="#183d40" stroke-width="10" stroke-linecap="round"/></g>
    <use href="#cone" x="182" y="253"/><use href="#cone" x="268" y="266"/>
@endif
</svg></div>
<section><a class="brand" href="/">V<span>Put</span></a>
<p class="code">Ошибка {{ $code }} · {{ $title }}</p>
<h1>{{ match ((int)$code) {
    404 => 'Вы свернули не туда', 403, 401 => 'Проезд ограничен',
    419 => 'Сессия истекла', 422 => 'Проверьте данные', 429 => 'Время для остановки',
    default => 'Эта дорога перекрыта',
} }}</h1>
<p>{{ $messageText }}</p>
@foreach($otherIssues ?? [] as $issue)<p>{{ $issue }}</p>@endforeach
<nav><a href="/">На главную</a><a href="/roadai">В планировщик</a></nav>
</section></main></body></html>
