@extends('roadai.layouts.app')
@section('title','ИИ-Ассистент')
@section('content')
<section class="card aiHeader row spread flow"><div class="row"><span class="logo">✦</span><div><h1>ИИ-помощник VPut</h1><p>Персональный подбор маршрута · Alice AI</p></div></div><div class="row flow">
<label class="tick"><input type="checkbox" checked id="useWeather"> Учитывать погоду</label><form action="{{ route('ra.clear') }}" method="post" data-confirm="Очистить историю диалога с ИИ?">@csrf<button class="soft" id="clearChat">Очистить</button></form></div></section>
<section class="card aiLocation row spread flow" aria-labelledby="originState">
<div><strong id="originState" role="status">Старт · {{ $profile->city?:'укажите город в анкете' }}</strong><small id="locationHelp">При разрешении приблизительные координаты будут переданы {{ $aiProvider }} и погодному сервису (если включена погода). Можно продолжить без геолокации.</small></div>
<div class="row flow"><button type="button" class="soft" id="locate" data-user="{{ auth()->id() }}">Разрешить геолокацию</button><button type="button" class="soft" id="skipLocation">Без геолокации</button></div>
</section>
<section class="chat card aiConversation">
<div id="messages" aria-live="polite">
@forelse($history as $turn)
<div class="bubble me">{{ $turn['question'] }}</div>
<div class="bubble">{{ $turn['answer'] }}@php($savedRoute = count($turn['points'] ?? []) >= 2 ? $turn['points'] : ($turn['routeDraft'] ?? []))
@if(count($savedRoute) >= 2)<div class="aiSavedRoute"><p>{{ implode(' → ', array_column($savedRoute, 'name')) }}</p><button type="button" data-ai-points="{{ json_encode($savedRoute, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}">+ Добавить маршрут{{ empty($turn['points']) ? ' (уточнить точку)' : '' }}</button></div>@endif
@if(!empty($turn['alternatives']))<div class="aiAlternatives"><strong>Другие варианты</strong>@foreach($turn['alternatives'] as $alternative)<button type="button" class="soft aiAlternative" data-ai-alternative="{{ $alternative['destination'] }}"><strong>{{ $alternative['destination'] }}</strong><small>{{ $alternative['reason'] }}</small></button>@endforeach</div>@endif</div>
@empty
<div class="bubble">Привет! Я помощник VPut. Можем обсудить поездку или просто пообщаться. @if(!$aiConfigured)Сейчас доступны только встроенные ответы и справка по сервису.@endif</div>
@endforelse
</div>
<div class="row hints">@foreach(['Выходные до 15 000 ₽ с красивыми видами','В горы на 3 дня','Поездка на день до 7 000 ₽'] as $hint)<button class="soft">{{ $hint }}</button>@endforeach</div>
<form id="ask" class="row"><input aria-label="Запрос" maxlength="1500" placeholder="Спросите о маршруте…" required><button aria-label="Отправить">↑</button></form>
<details class="aiSettings"><summary>Настройки маршрута и конфиденциальность</summary><div class="row flow"><button type="button" class="soft" data-open="prefs">Анкета</button></div><small>При разрешении геолокации приблизительные координаты передаются в {{ $aiProvider }}, а при включённой погоде — также в <a href="https://open-meteo.com/">Open-Meteo</a>. Иначе используем город анкеты.</small><small>В сессии остаются 8 последних обменов сообщениями. История, запрос, город, бюджет, интересы, темп, ночлег, доступность объектов и сведения об автомобилях из гаража (без личных данных) передаются {{ $aiProvider }} при подключённом ключе. Не вводите личные данные. Проверьте координаты перед выездом.</small></details>
</section>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/ai.js?v=10') }}"></script>@endpush
