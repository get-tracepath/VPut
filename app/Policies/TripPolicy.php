<?php

namespace App\Policies;

use App\Models\Profile;
use App\Models\Trip;
use App\Models\User;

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

    private function staff(User $user): bool
    {
        return session('staff_id') === $user->id
            && Profile::whereKey($user->id)->where('role', 'admin')->whereNull('suspended_at')->exists();
    }
}
