@extends('roadai.layouts.app')
@section('title','ИИ-Ассистент')
@section('content')
<section class="card row flow spread weatherBar"><div><strong id="originState">Старт · {{ $profile->city?:'укажите город в анкете' }}</strong><p>Для подбора поездок округлённые координаты передаются в Gemini и <a href="https://open-meteo.com/">Open-Meteo</a> только после разрешения геолокации. Иначе используем город анкеты.</p></div>
<button type="button" class="soft" id="locate">Моё местоположение</button><label class="tick"><input type="checkbox" checked id="useWeather"> Учитывать погоду</label></section>
<section class="chat card">
<div class="row chathead"><span class="logo">✦</span><div><h2>Помощник VPut</h2><p>Персональный подбор маршрутов</p></div><button class="link" data-open="prefs">Анкета</button><form action="{{ route('ra.clear') }}" method="post" data-confirm="Очистить историю диалога с ИИ?">@csrf<button class="soft" id="clearChat">Очистить</button></form></div>
<div id="messages" aria-live="polite">
@forelse($history as $turn)
<div class="bubble me">{{ $turn['question'] }}</div>
<div class="bubble">{{ $turn['answer'] }}</div>
@empty
<div class="bubble">Привет! Я помощник VPut. Можем обсудить поездку или просто пообщаться. @if(!config('roadai.key'))Сейчас доступны только встроенные ответы и справка по сервису.@endif</div>
@endforelse
</div>
<div class="row hints">@foreach(['Выходные до 15 000 ₽ с красивыми видами','В горы на 3 дня','Поездка на день до 7 000 ₽'] as $hint)<button class="soft">{{ $hint }}</button>@endforeach</div>
<form id="ask" class="row"><input aria-label="Запрос" maxlength="1500" placeholder="Есть 12 000 ₽ на выходные, хочу природу и вкусную еду…" required><button aria-label="Отправить">↑</button></form>
<small>В сессии остаются 4 последних обмена сообщениями. История, запрос, город, бюджет, интересы, темп и ночлег передаются Gemini при подключённом ключе. Не вводите личные данные. Проверьте координаты перед выездом.</small>
</section>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/ai.js?v=6') }}"></script>@endpush
