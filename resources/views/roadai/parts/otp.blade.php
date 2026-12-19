<div class="stack otp" data-url="{{ route('ra.sms') }}">
<label>Мобильный телефон<input type="tel" name="phone" placeholder="+7 999 123-45-67" autocomplete="tel" required maxlength="24" value="{{ old('phone') }}">@error('phone','register')<span class="auth-error" role="alert">{{ $message }}</span>@enderror</label>
<button type="button" class="soft sendCode">Получить код</button>
<small role="status">@if(config('roadclub.sms')==='file' && app()->environment('local'))Локальный режим · код сохраняется на сервере, SMS не отправляется.@else Код действует 5 минут. @endif</small>
<label>Код из SMS<input name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code">@error('otp','register')<span class="auth-error" role="alert">{{ $message }}</span>@enderror</label>

</div>
