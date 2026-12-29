@if(!empty($photos[$peer->id]))
    <img width="44" height="44" class="msAvatar" src="{{ route('ra.avatar',$peer) }}" alt="" loading="lazy">
@else
    <span class="msAvatar tint{{ $peer->id % 6 }}" aria-hidden="true">{{ collect(preg_split('/\s+/u',trim($peer->name)))->take(2)->map(fn($part)=>mb_strtoupper(mb_substr($part,0,1)))->implode('') }}</span>
@endif
