<form method="post" class="stack" action="{{ route('ra.join',$trip) }}">@csrf
<div class="tripQuantity"><small>Количество мест</small><strong>1 место</strong></div>
<label>Сообщение водителю<textarea rows="2" name="passenger_note" maxlength="350" placeholder="Расскажите о себе и багаже"></textarea></label>
<button>Подать заявку на место</button></form>
