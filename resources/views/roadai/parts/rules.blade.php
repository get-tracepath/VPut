<div class="rules">
@foreach($trip->conditions??[] as $key=>$option)
@continue(!empty($compactRide) && !in_array($key,['ac','smoke','pets','luggage','seat']))
@continue(!empty($compactRide) && in_array($option,['Нет кондиционера','Без животных','Нет детского кресла']))
<span title="{{ $option }}">@if(!empty($compactRide))
<svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
<path d="{{ [
    'ac'=>'M12 2v20M3 7l18 10M3 17 21 7M9 4l3 3 3-3M9 20l3-3 3 3M4 10l4-1-1-4M17 19l-1-4 4-1M4 14l4 1-1 4M17 5l-1 4 4 1',
    'luggage'=>'M4 7h16v13H4zM9 7V4h6v3M8 11v5m8-5v5M7 20v1m10-1v1',
    'smoke'=>'M3 3l18 18M3 14h7l3 3H3zM17 14h4v3M16 3c-3 6 6 2 4 8',
    'seat'=>'M5 4v9a5 5 0 0 0 5 5h10M10 5v6l3 3h7M8 21h10',
    'pets'=>'M12 11c-2 0-7 5-6 8s5 0 6 0 5 3 6 0-4-8-6-8M4 9v1m5-6v2m6-2v2m5 3v1',
][$key] }}"/></svg>
@else<b aria-hidden="true">{{ ['pets'=>'🐾','smoke'=>'🚭','luggage'=>'🧳','talk'=>'💬','music'=>'♫','ac'=>'❄','seat'=>'🧸','company'=>'◎'][$key]??'' }}</b>@endif {{ !empty($compactRide) ? (['Есть кондиционер'=>'Кондиционер','Можно с животными'=>'Питомцы ок','Средний багаж'=>'Багаж','Большой багаж'=>'Большой багаж','Есть детское кресло'=>'Детское кресло'][$option]??$option) : $option }}</span>
@endforeach
</div>
@if($trip->driver_note)<p class="driverNote">{{ $trip->driver_note }}</p>@endif
