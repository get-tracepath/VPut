<?php

namespace App\RoadAI\Services;

use App\Models\Member;
use App\Models\Trip;
use App\RoadAI\Models\Identity;
use App\RoadAI\Models\InboxItem;

final class TripEvents
{
    public static function emit(Trip $trip, string $kind, int $recipient, ?Member $member = null): void
    {
        if ($member && $kind !== 'request') {
            InboxItem::where('member_id', $member->id)->where('kind', 'request')->whereNull('read_at')->update(['read_at' => now()]);
        }
        $prefs = Identity::find($recipient);
        if ($prefs && $kind !== 'cancelled' && ! ($kind === 'review' ? $prefs->reviews : $prefs->events)) {
            return;
        }
        InboxItem::create([
            'trip_id' => $trip->id, 'user_id' => $recipient, 'kind' => $kind,
            'sender_id' => auth()->id(), 'member_id' => $member?->id,
        ]);
    }
}
