<form method="post" class="stack" action="{{ route('ra.join',$trip) }}" data-booking>@csrf
@php
$last=$trip->points->count()-1;
$legFree=[];
foreach(range(0,$last-1) as $i) $legFree[]=$trip->freeSeats($i,$i+1);
$totals=[];
foreach(range(1,$trip->seats) as $n) $totals[]=$trip->seat_price!==null?$n*$trip->seat_price:array_sum(array_slice($trip->cost($n)['shares'],0,$n));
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
<label>Количество мест<input type="number" name="seats_count" min="1" max="{{ $trip->seats }}" value="1" required></label>
<output data-fare="{{ $trip->by_distance?$trip->seat_price:0 }}" data-progress="{{ json_encode($trip->points->pluck('route_ppm')) }}" data-free="{{ json_encode($legFree) }}" data-prices="{{ json_encode($totals) }}" aria-live="polite"></output>
<small>{{ $trip->seat_price!==null?($trip->by_distance?'Цена за участок фиксируется при отправке заявки.':'Цена за место фиксирована для любого участка.'):'Доля общих расходов зависит от состава группы и может измениться. Учитывается весь маршрут.' }}</small>
<label>Сообщение водителю<textarea rows="2" name="passenger_note" maxlength="350" placeholder="Расскажите о попутчиках и багаже"></textarea></label>
<button>Подать заявку на место</button></form>
<script type="module" src="{{ asset('roadai-assets/js/booking.js') }}"></script>
