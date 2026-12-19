<div class="rules">
@foreach($trip->conditions??[] as $key=>$option)
@continue(!empty($compactRide) && !in_array($key,['ac','smoke','pets','luggage','seat']))
@continue(!empty($compactRide) && in_array($option,['Нет кондиционера','Без животных','Нет детского кресла']))
<span title="{{ $option }}"><b aria-hidden="true">{{ ['pets'=>'🐾','smoke'=>'🚭','luggage'=>'🧳','talk'=>'💬','music'=>'♫','ac'=>'❄','seat'=>'🧸','company'=>'◎'][$key]??'' }}</b> {{ !empty($compactRide) ? (['Есть кондиционер'=>'Кондиционер','Можно с животными'=>'Питомцы ок','Средний багаж'=>'Багаж','Большой багаж'=>'Большой багаж','Есть детское кресло'=>'Детское кресло'][$option]??$option) : $option }}</span>
@endforeach
</div>
@if($trip->driver_note)<p class="driverNote">{{ $trip->driver_note }}</p>@endif
