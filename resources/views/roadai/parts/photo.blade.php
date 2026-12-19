<div class="photoBox" data-drop>
@if(isset($initials))<span class="profileInitial" aria-hidden="true">{{ $initials }}</span>@endif
<img width="78" height="78" @if($url) src="{{ $url }}" @else hidden @endif alt="Предпросмотр">
<div><strong>{{ $caption }}</strong><small>JPG, PNG, WebP · до 3 МБ · до 4096 × 4096</small>
<input hidden type="file" name="{{ $field }}" aria-label="{{ $caption }}" accept="image/jpeg,image/png,image/webp">
<input type="hidden" name="{{ $remove }}" value="0">
<div class="row flow"><button type="button" class="soft" data-select>Выбрать фото</button>
<button type="button" class="soft" data-clear @if(!$url) hidden @endif>Удалить</button></div>
<small role="status">Или перетащите файл сюда</small></div></div>
