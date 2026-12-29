<!doctype html>
<html lang="ru"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>{{ $code }} · {{ $title }} · VPut</title>
<link rel="stylesheet" href="/roadai-assets/css/site.css?v=1">
<link rel="stylesheet" href="/roadai-assets/css/error.css?v=2"></head>
<body class="errorPage"><main>
<div class="land" aria-hidden="true">
<svg preserveAspectRatio="xMidYMin slice" viewBox="0 0 460 352" width="460" height="352" fill="none">
<defs>
<pattern id="grid" width="94" height="76" patternUnits="userSpaceOnUse" patternTransform="rotate(-23)">
<path d="M0 0H94V76H0Z" stroke="#fff" stroke-width="8"/>
</pattern>
<path id="road" d="M-5 314Q79 215 160 257T265 205C278 154 144 192 155 115S269 57 350 97"/>
</defs>
<rect width="460" height="352" fill="#e1eee7"/>
<path d="M-5 84L149 12L181 81L62 136L70 159L0 188ZM323 352L278 257L460 174V352" fill="#b9e2c6"/>
<rect width="460" height="352" fill="url(#grid)"/>
<path d="M320 -20Q444 120 359 185T366 370" stroke="#a3d8e6" stroke-width="32"/>
<use href="#road" stroke="#fff" stroke-width="19"/><use href="#road" stroke="#05785c" stroke-width="11"/>
<use href="#road" stroke="#fff" stroke-width="2.5" stroke-dasharray="10 9" class="trail"/>
<circle cx="155" cy="115" r="10" fill="#047857" stroke="white" stroke-width="4"/>
<ellipse cx="350" cy="98" rx="18" ry="5" fill="#244e412e"/>
<path d="M350 98Q318 65 318 48a32 32 0 1 1 64 0Q382 65 350 98" fill="#f3a43e" stroke="white" stroke-width="4"/>
<path d="M350 34V51m0 11v1" stroke="#4d3410" stroke-width="7" stroke-linecap="round"/>
<g transform="translate(103 260) rotate(26)"><rect x="-24" y="-13" width="48" height="26" rx="10" fill="#fa7544" stroke="white" stroke-width="3"/><rect x="-13" y="-9" width="26" height="18" rx="5" fill="#143a39"/><path d="M-4 -9V9" stroke="#fa7544" stroke-width="9"/></g>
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
