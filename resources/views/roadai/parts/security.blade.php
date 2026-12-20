<section class="card stack" id="security">
<div class="row spread flow"><h2>Безопасность</h2><button class="soft" data-open="settings">Сменить пароль</button></div>
<p>Статус доверия · {{ ($identity->verified_at?'Телефон подтверждён':'Ожидает проверки') }}</p>
<div class="duo">
<div class="tile stack"><h3>Телефон</h3>
@if($identity->verified_at)<strong>Подтверждён · ••• {{ substr($identity->phone,-4) }}</strong>
@else<form class="stack" action="{{ route('ra.verify') }}" method="post">@csrf
@include('roadai.parts.otp')
<button>Подтвердить телефон</button></form>@endif
</div>
<div class="tile stack"><h3>Почта</h3><span>{{ auth()->user()->email }}</span>
@if($identity->verified_email===auth()->user()->email)<b>Почта подтверждена</b>
@else<form method="post" action="{{ route('ra.email') }}">@csrf<button>Отправить ссылку</button></form>@endif
</div>
</div>
<h3>Заблокированные пользователи</h3>
@forelse($blocks as $u)<form method="post" class="row spread" action="{{ route('ra.safety',$u) }}">@csrf<strong>{{ $u->name }}</strong><button name="action" value="unblock" class="soft">Разблокировать</button></form>@empty<p class="vacant">Заблокированных пользователей нет.</p>@endforelse
<div class="stack cabinetDelete"><h2>Удаление аккаунта</h2>
<p>Данные входа и профиля будут обезличены. История общих поездок и переписка могут сохраниться. Действие необратимо. <a href="{{ route('ra.privacy') }}">Подробнее о конфиденциальности</a>.</p>
<details><summary>Закрыть аккаунт</summary>
<form method="post" action="{{ route('ra.account.delete') }}" class="stack">@csrf @method('DELETE')
<label>Текущий пароль<input type="password" name="current_password" required autocomplete="current-password"></label>
<label class="tick"><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю закрытие аккаунта</label>
<button class="soft">Закрыть аккаунт</button></form></details></div>

</section>
<section class="card stack" id="settings-panel"><h2>Уведомления и SOS</h2>
<form method="post" action="{{ route('ra.settings') }}" class="stack">@csrf
<label class="tick"><input type="checkbox" name="events" value="1" @checked($identity->events)> Заявки и решения в центре уведомлений</label>
<label class="tick"><input type="checkbox" name="reviews" value="1" @checked($identity->reviews)> Новые отзывы</label>
<small>Отмена поездки и личные сообщения приходят всегда.</small>
<h3>Доверенный контакт</h3><p>Кнопка SOS в поездке откроет SMS с маршрутом. Подтвердите отправку на телефоне. Экстренные службы не вызываются.</p>
<div class="two"><label>Имя<input name="contact_name" value="{{ old('contact_name',$identity->contact['name']??'') }}" maxlength="60">@error('contact_name')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror</label>
<label>Телефон<input type="tel" name="contact_number" placeholder="+7…" value="{{ old('contact_number',$identity->contact['phone']??'') }}">@error('contact_number')<small class="cabinetError" role="alert">{{ $message }}</small>@enderror</label></div>
<button>Сохранить настройки</button></form></section>

