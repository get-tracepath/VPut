@if(isset($trip)&&$trip->cancelled_at)<b class="chip">Отменена</b>
@elseif(isset($trip)&&$me->status==='accepted'&&($trip->started_at||$trip->completed_at))
<b class="chip green">{{ $trip->phaseLabel() }}</b>
@elseif($me->withdrawn_at)
<b class="chip">Заявка отозвана</b>
@else
<b class="chip">{{ ['pending'=>'Заявка на рассмотрении','accepted'=>'Вы в поездке','declined'=>'Заявка отклонена'][$me->status] }}</b>
@endif
