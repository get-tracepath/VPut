<?php

namespace App\RoadAI\Services;

use App\Models\Profile;
use App\Models\Review;
use App\Models\Trip;
use App\RoadAI\Models\Identity;
use Illuminate\Support\Facades\DB;

class Trust
{
    private array $cards = [];

    public static function excluded(?int $viewer = null)
    {
        $id = $viewer ?? auth()->id();

        return DB::table('ra_blocks')->where('user_id', $id)->pluck('target_id')->merge(DB::table('ra_blocks')->where('target_id', $id)->pluck('user_id'))->merge(Profile::whereNotNull('suspended_at')->pluck('user_id'))->unique()->all();
    }

    public static function blocked($id, ?int $viewer = null)
    {
        return in_array($id, self::excluded($viewer));
    }

    public function load($users): void
    {
        $users = collect($users)->filter()->keyBy('id')->except(array_keys($this->cards));
        if ($users->isEmpty()) {
            return;
        }
        $ids = $users->keys();
        $profiles = Profile::whereIn('user_id', $ids)->get()->keyBy('user_id');
        $checks = Identity::whereIn('user_id', $ids)->get()->keyBy('user_id');
        $ratings = Review::whereIn('target_id', $ids)->selectRaw('target_id,avg(rating) as score,count(*) as votes')->groupBy('target_id')->get()->keyBy('target_id');
        $done = Trip::whereNull('cancelled_at')->where('status', '!=', 'private')->whereNotNull('completed_at');
        $drivers = (clone $done)->whereIn('user_id', $ids)->selectRaw('user_id,count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        $riders = DB::table('ra_members')->where('status', 'accepted')->whereIn('user_id', $ids)->whereIn('trip_id', $done->select('id'))
            ->where(fn ($q) => $q->whereNotNull('arrival_confirmed_at')
                ->orWhereIn('trip_id', (clone $done)->whereNull('arrival_requested_at')->select('id')))
            ->selectRaw('user_id,count(*) as n')->groupBy('user_id')->pluck('n', 'user_id');
        foreach ($users as $id => $person) {
            $check = $checks->get($id);
            $profile = $profiles->get($id);
            $rating = $ratings->get($id);
            $completed = ($drivers[$id] ?? 0) + ($riders[$id] ?? 0);
            $this->cards[$id] = compact('person', 'check', 'profile', 'rating', 'completed');
        }
    }

    public function card($person)
    {
        $this->load([$person]);

        return $this->cards[$person->id];
    }
}
