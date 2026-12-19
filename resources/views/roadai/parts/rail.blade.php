@php($trust->load(collect($rides->items())->pluck('owner')))
<section class="rail" aria-label="Опубликованные поездки">
<div class="row flow spread"><div><h2>Опубликованные поездки · {{ $rides->total() }}</h2><p>Актуальные предложения водителей</p></div>
<div class="row railControls"><button class="soft" data-step="-1" aria-label="Назад">←</button><button class="soft" data-play>Пауза</button><button class="soft" data-step="1" aria-label="Далее">→</button></div></div>
<div class="railTrack" tabindex="0">
@forelse($rides as $trip)
@include('roadai.parts.ride')
@empty<section class="card stack empty"><h2>Нет доступных поездок</h2><p>Измените дату или направление. Можно и самому предложить поездку.</p><div class="row flow"><a class="btn soft" href="{{ route('ra.drivers') }}">Сбросить фильтры</a><a href="{{ route('ra.plan') }}">Создать поездку →</a></div></section>
@endforelse
</div>
@include('roadai.parts.pages',['list'=>$rides])
</section>
