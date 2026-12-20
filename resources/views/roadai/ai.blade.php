@extends('roadai.layouts.app')
@section('title','ИИ-Ассистент')
@section('content')
<section class="card aiHeader row spread flow"><div class="row"><span class="logo">✦</span><div><h1>ИИ-помощник VPut</h1><p>Персональный подбор маршрута</p></div></div><div class="row flow">
<label class="tick"><input type="checkbox" checked id="useWeather"> Учитывать погоду</label><form action="{{ route('ra.clear') }}" method="post" data-confirm="Очистить историю диалога с ИИ?">@csrf<button class="soft" id="clearChat">Очистить</button></form></div></section>
<section class="chat card aiConversation">
<div id="messages" aria-live="polite">
@forelse($history as $turn)
<div class="bubble me">{{ $turn['question'] }}</div>
<div class="bubble">{{ $turn['answer'] }}</div>
@empty
<div class="bubble">Привет! Я помощник VPut. Можем обсудить поездку или просто пообщаться. @if(!$aiConfigured)Сейчас доступны только встроенные ответы и справка по сервису.@endif</div>
@endforelse
</div>
<div class="row hints">@foreach(['Выходные до 15 000 ₽ с красивыми видами','В горы на 3 дня','Поездка на день до 7 000 ₽'] as $hint)<button class="soft">{{ $hint }}</button>@endforeach</div>
<form id="ask" class="row"><input aria-label="Запрос" maxlength="1500" placeholder="Спросите о маршруте…" required><button aria-label="Отправить">↑</button></form>
<details class="aiSettings"><summary>Настройки маршрута и конфиденциальность</summary><div class="row flow"><strong id="originState">Старт · {{ $profile->city?:'укажите город в анкете' }}</strong><button type="button" class="soft" id="locate">Моё местоположение</button><button type="button" class="soft" data-open="prefs">Анкета</button></div><small>Координаты передаются в {{ $aiProvider }} и <a href="https://open-meteo.com/">Open-Meteo</a> только после разрешения геолокации. Иначе используем город анкеты.</small><small>В сессии остаются 4 последних обмена сообщениями. История, запрос, город, бюджет, интересы, темп и ночлег передаются {{ $aiProvider }} при подключённом ключе. Не вводите личные данные. Проверьте координаты перед выездом.</small></details>
</section>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/ai.js?v=6') }}"></script>@endpush
