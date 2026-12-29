@php
    $secret = str_starts_with($field, 'password');
    $hint = match($field) {
        'name'=>'Имя','surname'=>'Фамилия',
        'email'=>'name@example.ru',
        'password_confirmation'=>'Ещё раз',
        default=>$bag==='login'?'Введите пароль':'От 10 символов'
    };
@endphp
<div class="entryField">
    <label for="entry-{{ $field }}">{{ $title }}</label>
    <div>
        <input id="entry-{{ $field }}" name="{{ $field }}" placeholder="{{ $hint }}" required
        @if($secret)
            type="password" autocomplete="{{ $bag==='login'?'current-password':'new-password' }}" @if($bag==='register') minlength="10" @endif
        @else
            type="{{ $field==='email'?'email':'text' }}" autocomplete="{{ ['name'=>'given-name','surname'=>'family-name'][$field]??'email' }}" maxlength="{{ $field==='email'?200:39 }}" value="{{ session('form')===$bag ? old($field) : '' }}"
        @endif
        @error($field,$bag) aria-invalid="true" aria-describedby="error-{{ $field }}" @enderror>
        @if($secret)
        <button type="button" class="eye" aria-controls="entry-{{ $field }}" aria-label="Показать пароль" hidden>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 12Q12 -3 22 12Q12 27 2 12Z"/><circle cx="12" cy="12" r="3"/><path class="slash" d="M3 3L21 21"/></svg>
        </button>
        @endif
    </div>
    @error($field,$bag)<span id="error-{{ $field }}" class="auth-error" role="alert">{{ $message }}</span>@enderror
</div>
