<label>Категория ТС
<select name="category" id="tollClass">
@foreach([1=>'I · Легковые',2=>'II · 2–2,6 м',3=>'III · 2 оси, выше 2,6 м',4=>'IV · 3+ оси, выше 2,6 м'] as $value=>$name)
<option value="{{ $value }}" @selected(old('category')==$value)>{{ $name }}</option>
@endforeach
</select></label>
<label>Оплата
<select name="payment" id="tollPayment">
@foreach(config('navigation.toll_payments') as $value=>$name)
<option value="{{ $value }}" @selected(old('payment')===$value)>{{ $name }}</option>
@endforeach
</select></label>
