@extends('roadai.layouts.app')
@section('title','Вход администратора')
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/entry.js') }}"></script>@endpush
@section('content')
<section class="staffGate card stack">
<div class="guardIcon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M12 2 3 6v5q0 7 9 11 9-4 9-11V6Z"/><rect x="9" y="10" width="6" height="5" rx="1"/><path d="M10 10V8a2 2 0 0 1 4 0v2"/></svg></div>
<div><small>VPUT · УПРАВЛЕНИЕ</small><h1>Вход в админ-панель</h1><p>Введите почту и пароль администратора.</p></div>
<form method="post" class="entryForm stack" action="{{ route('staff.auth') }}">@csrf
<label>Почта администратора<input type="email" name="email" required maxlength="200" value="{{ is_string(old('email'))?old('email'):(auth()->user()?->email??'') }}" placeholder="name@example.ru" autocomplete="username"></label>
<div class="entryField"><label for="staffSecret">Пароль</label><div><input id="staffSecret" type="password" name="password" placeholder="Введите пароль" required maxlength="256" autocomplete="current-password">
<button type="button" class="eye" aria-controls="staffSecret" aria-label="Показать пароль" hidden><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M3 3L21 21"/></svg></button></div></div>
@if(config('roadai.staff_totp'))
<label>Код приложения-аутентификатора<input name="otp" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required></label>
@endif
<button type="submit">Войти</button><small><a target="_blank" rel="noopener" href="/privacy">Как защищены ваши данные</a></small></form>
<a href="{{ route('ra.login') }}">Вход для путешественников</a>
</section>
@endsection
