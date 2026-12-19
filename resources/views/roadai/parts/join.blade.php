<form method="post" class="stack" action="{{ route('ra.join',$trip) }}">@csrf
<label>Сообщение водителю<textarea rows="2" name="passenger_note" maxlength="350" placeholder="Расскажите о себе и багаже"></textarea></label>
<button>Подать заявку</button></form>
