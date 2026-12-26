@extends('roadai.layouts.app')
@section('title','ИИ-Ассистент')
@section('content')
<section class="aiDesk">
<header class="aiTop">
    <span class="aiStar" aria-hidden="true">✦</span>
    <h1>ИИ-помощник VPut</h1>
    <form action="{{ route('ra.clear') }}" method="post" data-confirm="Очистить историю диалога с ИИ?">@csrf<button class="soft" id="clearChat" aria-label="Очистить историю" title="Очистить историю"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3m-10 0 1 15h12l1-15m-9 4v7m4-7v7"/></svg></button></form>
</header>
<details class="originPicker">
    <summary><strong id="originState" role="status">Старт · {{ $profile->city?:'укажите город в анкете' }}</strong></summary>
    <div class="stack">
        <label class="tick"><input type="checkbox" checked id="useWeather"> Учитывать погоду</label>
        <small id="locationHelp">При разрешении приблизительные координаты будут переданы {{ $aiProvider }} и погодному сервису (если включена погода). Можно продолжить без геолокации.</small>
        <div class="row flow"><button type="button" class="soft" id="locate" data-user="{{ auth()->id() }}">Разрешить геолокацию</button><button type="button" class="soft" id="skipLocation">Без геолокации</button></div>
    </div>
</details>
<section class="chat card aiConversation">
<div id="messages" aria-live="polite">
@forelse($history as $turn)
<div class="bubble me">{{ $turn['question'] }}</div>
<div class="bubble">{{ $turn['answer'] }}@php($savedRoute = count($turn['points'] ?? []) >= 2 ? $turn['points'] : ($turn['routeDraft'] ?? []))
@if(count($savedRoute) >= 2)<div class="aiSavedRoute"><p>{{ implode(' → ', array_column($savedRoute, 'name')) }}</p><button type="button" data-ai-points="{{ json_encode($savedRoute, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) }}">+ Добавить маршрут{{ empty($turn['points']) ? ' (уточнить точку)' : '' }}</button></div>@endif</div>
@empty
<div class="bubble">@if($aiConfigured)Куда хотите поехать? Расскажите, сколько у вас дней и какой бюджет. Я предложу маршрут.@elseСейчас я могу подсказать, как найти попутчиков или спланировать поездку в VPut. Подбор маршрута с ИИ временно недоступен.@endif</div>
@endforelse
</div>
<div class="row hints">@foreach(($aiConfigured ? ['Выходные до 15 000 ₽','В горы на 3 дня','На день до 7 000 ₽'] : ['Как найти попутчиков?', 'Как создать поездку?']) as $hint)<button class="soft">{{ $hint }}</button>@endforeach</div>
<form id="ask" class="row"><input aria-label="Запрос" maxlength="1500" placeholder="Спросите о маршруте…" required><button aria-label="Отправить">↑</button></form>
<details class="aiSettings"><summary>Анкета и конфиденциальность</summary><div class="row flow"><button type="button" class="soft" data-open="prefs">Анкета</button></div><small>При разрешении геолокации приблизительные координаты передаются в {{ $aiProvider }}, а при включённой погоде — также в <a href="https://open-meteo.com/">Open-Meteo</a>. Иначе используем город анкеты.</small><small>В сессии остаются 4 последних обмена сообщениями. История, запрос, город, бюджет, интересы, темп и ночлег передаются {{ $aiProvider }} при подключённом ключе. Не вводите личные данные. Проверьте координаты перед выездом.</small></details>
</section>
</section>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/ai.js?v=8') }}"></script>@endpush
