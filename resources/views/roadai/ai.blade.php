@extends('roadai.layouts.app')
@section('title','ИИ-Ассистент')
@section('content')
<section class="card aiHeader row spread flow"><div class="row"><span class="logo">✦</span><div><h1>ИИ-помощник VPut</h1><p><span id="originState" role="status">Старт · {{ $profile->city ?: "укажите город в сообщении" }}</span> · Погода автоматически</p></div></div><div class="row flow">
<form action="{{ route('ra.clear') }}" method="post" data-confirm="Очистить историю диалога с ИИ?">@csrf<button class="soft" id="clearChat">Очистить</button></form></div></section>
<section class="chat card aiConversation">
<div id="messages" aria-live="polite">
@forelse($history as $turn)
<div class="bubble me">{{ $turn['question'] }}</div>
<div class="bubble">{{ $turn['answer'] }}@php($savedRoute = count($turn['points'] ?? []) >= 2 ? $turn['points'] : ($turn['routeDraft'] ?? []))
@if(count($savedRoute) >= 2)<div class="aiSavedRoute"><p>{{ implode(' → ', array_column($savedRoute, 'name')) }}</p><button type="button" data-settings="{{ json_encode($turn['settings'] ?? []) }}" data-ai-points="{{ json_encode($savedRoute, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}">Открыть в планировщике →{{ empty($turn['points']) ? ' (уточнить точку)' : '' }}</button></div>@endif
@if(!empty($turn['searchUrl']))<p><a class="btn soft" href="{{ $turn['searchUrl'] }}">Проверить актуальные поездки</a></p>@endif
@if(!empty($turn['alternatives']))<div class="aiAlternatives"><strong>Другие варианты</strong>@foreach($turn['alternatives'] as $alternative)<button type="button" class="soft aiAlternative" data-ai-alternative="{{ $alternative['destination'] }}"><strong>{{ $alternative['destination'] }}</strong><small>{{ $alternative['reason'] }}</small></button>@endforeach</div>@endif</div>
@empty
<div class="bubble">Откуда и куда едем? Найду поездки с местами для вашей группы или помогу составить маршрут на своей машине. @if(!$aiConfigured)Alice AI не подключена. Поиск по базе и команды для планировщика доступны.@endif</div>
@endforelse
</div>
<div class="composer">
<div class="promptBar">
<div class="hints" aria-label="Готовые запросы" role="group" id="quickPrompts">
<div class="promptSet">
@foreach([
    'Тюмень → Екатеринбург',
    'Найди поездку из Тюмени в Екатеринбург завтра, нас двое',
    'Посчитай бензин из Тюмени в Тобольск на троих',
    'Куда поехать на выходные из Казани?',
    'Найди поездку из Москвы в Санкт-Петербург с собакой',
    'Что посмотреть по пути из Тюмени в Пермь?',
    'Сочи → Краснодар',
    'Как разделить расходы?',
    'Найди поездку из Уфы в Казань в пятницу утром',
    'Куда поехать к морю на пять дней?',
    'Посчитай бензин из Москвы в Казань на четверых',
    'Что взять в дорогу с ребёнком?',
    'Найди поездку из Тюмени в Тобольск до 900 ₽',
    'Где остановиться по дороге на Алтай?',
    'Екатеринбург → Челябинск',
    'Какая погода в Сочи?',
] as $hint)<button type="button" class="soft">{{ $hint }}</button>@endforeach
</div>
</div>
<button id="promptMotion" type="button" class="soft" aria-controls="quickPrompts" hidden></button>
</div>
<form id="ask" class="row"><input aria-label="Запрос" maxlength="1500" placeholder="Спросите про маршрут, бюджет или погоду…" required><button aria-label="Отправить">↑</button></form>
<details class="aiSettings"><summary>Настройки маршрута и конфиденциальность</summary><div class="row flow"><button type="button" class="soft" data-open="prefs">Анкета</button><button type="button" class="soft" id="geoSettings">Геолокация</button></div><small>При разрешении геолокации приблизительные координаты передаются в {{ $aiProvider }}, а для прогноза — в <a href="https://open-meteo.com/">Open-Meteo</a>. Иначе используем город анкеты.</small><small>В сессии остаются 8 последних обменов сообщениями и параметры текущего поиска или маршрута до очистки диалога. История, запрос, город, бюджет, интересы, темп, ночлег, доступность объектов и сведения об автомобилях из гаража (без личных данных) передаются {{ $aiProvider }} при подключённом ключе. Не вводите личные данные. Проверьте координаты перед выездом.</small><a href="{{ route('ra.privacy') }}">Политика конфиденциальности</a></details>
</div>
</section>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/ai.js?v=16') }}"></script>@endpush

