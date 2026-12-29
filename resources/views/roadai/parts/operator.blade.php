<h2>Владелец сервиса и оператор данных</h2>
@if(config('vput_legal.operator'))
<p>{{ config('vput_legal.operator') }}<br>{{ config('vput_legal.registration') }}<br>{{ config('vput_legal.address') }}</p>
@else
<p>Реквизиты оператора пока не опубликованы.</p>
@endif
@if(filter_var(config('vput_legal.email'), FILTER_VALIDATE_EMAIL))
<p>Вопросы, исправление или удаление данных и отзыв согласия — <a href="mailto:{{ config('vput_legal.email') }}">{{ config('vput_legal.email') }}</a>. Не отправляйте пароль и коды из SMS.</p>
@else
<p>Контакт для обращений пока не указан. Настройки данных доступны в <a href="{{ route('ra.account') }}">личном кабинете</a>.</p>
@endif
<small>Редакция {{ config('vput_legal.version') }}</small>
