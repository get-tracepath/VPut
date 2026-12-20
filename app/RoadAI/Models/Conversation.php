<?php

namespace App\RoadAI\Models;

use App\Models\Member;
use App\Models\Trip;
use App\RoadAI\Services\Trust;

class Conversation extends Member
{
    public function trip()
    {
        return $this->belongsTo(Trip::class);
    }

    public function messages()
    {
        return $this->hasMany(InboxItem::class, 'member_id')->where('kind', 'message');
    }

    public function latestMessage()
    {
        return $this->hasOne(InboxItem::class, 'member_id')->ofMany(['id' => 'max'], fn ($q) => $q->where('kind', 'message'));
    }

    public function scopeVisible($q, ?int $viewer = null)
    {
        $id = $viewer ?? auth()->id();

        $ids = Trust::excluded($id);

        return $q->whereNotIn('user_id', $ids)->whereHas('trip', fn ($t) => $t->whereNotIn('user_id', $ids))->where(fn ($w) => $w->where('user_id', $id)->orWhereHas('trip', fn ($t) => $t->where('user_id', $id)));
    }

    public function writable(): bool
    {
        return ! $this->trip->cancelled_at && ! $this->trip->completed_at && ($this->trip->started_at || $this->trip->departure >= today()->toDateString()) &&
            (($this->status === 'pending' && $this->trip->status === 'open') ||
            ($this->status === 'accepted' && in_array($this->trip->status, ['open', 'closed'], true)));
    }

    public function peer()
    {
        return $this->user_id == auth()->id() ? $this->trip->owner : $this->user;
    }

    public static function sidebar(string $search = '')
    {
        return static::visible()->with(['trip.points', 'trip.owner:id,name', 'user:id,name', 'latestMessage'])
            ->where(fn ($q) => $q->whereIn('status', ['pending', 'accepted'])->orWhereHas('messages'))
            ->when($search !== '', function ($q) use ($search) {
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
                $q->where(fn ($w) => $w->where(fn ($driver) => $driver->where('user_id', '!=', auth()->id())
                        ->whereHas('user', fn ($u) => $u->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])))
                    ->orWhere(fn ($passenger) => $passenger->where('user_id', auth()->id())
                        ->whereHas('trip.owner', fn ($u) => $u->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])))
                    ->orWhereHas('trip.points', fn ($p) => $p->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])));
            })
            ->withCount(['messages as unread' => fn ($q) => $q->mine()->whereNull('read_at')])
            ->withMax('messages', 'id')
            ->orderByDesc('messages_max_id')->orderByDesc('id')->paginate(20);
    }
}
