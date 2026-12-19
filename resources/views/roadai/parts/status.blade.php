@if(isset($trip)&&$trip->cancelled_at)<b class="chip">Отменена</b>
@else
<b class="chip">{{ ['pending'=>'Заявка на рассмотрении','accepted'=>'Вы в поездке','declined'=>'Заявка отклонена'][$me->status] }}</b>
@endif
