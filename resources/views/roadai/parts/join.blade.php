<form method="post" class="stack" action="{{ route('ra.join',$trip) }}" data-booking>@csrf
@php
$last=$trip->points->count()-1;
$legFree=[];
foreach(range(0,$last-1) as $i) $legFree[]=$trip->freeSeats($i,$i+1);
$totals=[];
$perPerson=[];
foreach(range(1,$trip->seats) as $n) {
    $shares=array_slice($trip->cost($n)['shares'], -$n);
    $totals[]=array_sum($shares);
    $perPerson[]=[min($shares),max($shares)];
}
@endphp
<div @if($last===1) hidden @endif>
@foreach(['pickup'=>'Посадка','dropoff'=>'Высадка'] as $key=>$label)
<label>{{ $label }}<select name="{{ $key }}">
@foreach($trip->points as $i=>$point)
<option value="{{ $i }}" @selected(request()->integer($key,$key==='pickup'?0:$last)===$i)>{{ $point->name }}</option>
@endforeach
</select></label>
@endforeach
</div>
<label>Количество мест<input type="number" name="seats_count" min="1" max="{{ $trip->seats }}" value="{{ max(1,min($trip->seats,request()->integer('seats_count',1))) }}" required></label>
<output data-shares="{{ json_encode($perPerson) }}" data-free="{{ json_encode($legFree) }}" data-prices="{{ json_encode($totals) }}" aria-live="polite"></output>
<small>Расходы на весь маршрут делятся поровну между всеми, включая водителя. Доля меняется вместе с составом поездки.</small>
<label>Сообщение водителю<textarea rows="2" name="passenger_note" maxlength="350" placeholder="Расскажите о попутчиках и багаже"></textarea></label>
<button>Подать заявку на место</button></form>
<script type="module" src="{{ asset('roadai-assets/js/booking.js?v=3') }}"></script>
