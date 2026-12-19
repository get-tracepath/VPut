@php($trust->load(collect($rides->items())->pluck('owner')))
<section class="rail" data-grid aria-label="Опубликованные поездки">
<div class="row flow spread"><div><h2>Опубликованные поездки <span class="rideCount">· {{ $rides->total() }}</span></h2><p>Актуальные предложения с таймлайном и рейтингом водителей</p></div>
<a href="{{ route('ra.drivers') }}">Все поездки →</a></div>
<div class="railTrack">
@forelse($rides as $trip)
@include('roadai.parts.ride')
@empty<section class="card stack empty"><h2>Нет доступных поездок</h2><p>Измените дату или направление. Можно и самому предложить поездку.</p><div class="row flow"><a class="btn soft" href="{{ route('ra.drivers') }}">Сбросить фильтры</a><a href="{{ route('ra.plan') }}">Создать поездку →</a></div></section>
@endforelse
</div>
@include('roadai.parts.pages',['list'=>$rides])
</section>
