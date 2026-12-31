<form method="post" class="stack" action="{{ route('ra.join',$trip) }}">@csrf
@php($limit=min(12,$trip->availableSeats()))
<label>Количество мест
<select name="seats" id="seatCount" required>
@if($requested>$limit)<option selected disabled value="">Осталось мест: {{ $limit }}. Выберите количество</option>@endif
@for($qty=1;$qty<=$limit;$qty++)
@php($option=$trip->bookingPrice($qty))
<option value="{{ $qty }}" data-price="{{ $option['seat'] }}" data-group="{{ $option['group'] }}" data-rounded="{{ (int)$option['rounded'] }}" @selected($requested===$qty)>{{ $qty }}</option>
@endfor
</select></label>
<small>Места резервируются до решения водителя. Цена за место зависит от итогового числа участников.</small>
@push('scripts')<script src="{{ asset('roadai-assets/js/seat-count.js?v=2') }}" defer></script>@endpush
<label>Сообщение водителю<textarea rows="2" name="passenger_note" maxlength="350" placeholder="Расскажите о себе и багаже"></textarea></label>
<button>Подать заявку</button></form>
