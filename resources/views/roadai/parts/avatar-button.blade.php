<button type="button" class="cabinetAvatar" data-open="avatarDialog" aria-label="Изменить фотографию профиля" title="Изменить фотографию">
@if($identity->photo && \Illuminate\Support\Facades\Storage::disk('local')->exists($identity->photo))
<img alt="" src="{{ route('ra.avatar',auth()->user()) }}?v={{ substr(hash('sha256',$identity->photo),0,16) }}">
@else<span>{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span>@endif
<span class="avatarEdit" aria-hidden="true">✎</span>
</button>