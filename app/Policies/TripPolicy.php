<?php

namespace App\Policies;

use App\Models\Profile;
use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Services\Trust;

final class TripPolicy
{
    public function manage(User $user, Trip $trip): bool
    {
        return (int) $trip->user_id === (int) $user->id;
    }

    public function close(User $user, Trip $trip): bool
    {
        return $this->manage($user, $trip) || $this->staff($user);
    }

    public function view(User $user, Trip $trip): bool
    {
        return $this->manage($user, $trip)
            || $trip->members->contains(fn ($member) => (int) $member->user_id === (int) $user->id && $member->status === 'accepted')
            || ($trip->status === 'open' && $trip->departure >= today()->toDateString())
            || ($trip->status !== 'private' && $this->staff($user));
    }

    public function join(User $user, Trip $trip): bool
    {
        return ! $this->manage($user, $trip) && ! Trust::blocked($trip->user_id, $user->id);
    }

    public function review(User $user, Trip $trip, int $target): bool
    {
        $group = $trip->accepted()->pluck('user_id')->push($trip->user_id);

        return ! $trip->cancelled_at && $trip->completed_at && $group->contains($user->id)
            && $group->contains($target) && $target !== (int) $user->id;
    }

    public function signal(User $user, Trip $trip): bool
    {
        return ! $trip->cancelled_at && ! $trip->completed_at
            && ($this->manage($user, $trip) || $trip->members()->where('user_id', $user->id)->where('status', 'accepted')->exists());
    }

    private function staff(User $user): bool
    {
        return \App\RoadAI\Services\StaffTotp::authorized((int) $user->id)
            && Profile::whereKey($user->id)->where('role', 'admin')->whereNull('suspended_at')->exists();
    }
}
