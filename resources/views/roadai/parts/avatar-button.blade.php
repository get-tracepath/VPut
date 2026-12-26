@php
$hasPhoto = $identity->photo && \Illuminate\Support\Facades\Storage::disk('local')->exists($identity->photo);
$initial = mb_strtoupper(mb_substr(auth()->user()->name,0,1));
@endphp
<button type="button" class="cabinetAvatar" data-open="avatarDialog" aria-label="{{ $hasPhoto ? '' : $initial.' · ' }}Изменить фотографию профиля" title="Изменить фотографию">
@if($hasPhoto)
<img alt="" src="{{ route('ra.avatar',auth()->user()) }}?v={{ substr(hash('sha256',$identity->photo),0,16) }}">
@else<span>{{ $initial }}</span>@endif
<span class="avatarEdit" aria-hidden="true">✎</span>
</button>