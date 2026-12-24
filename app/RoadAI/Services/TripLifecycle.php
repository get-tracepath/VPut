<?php

namespace App\RoadAI\Services;

use App\Models\Member;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class TripLifecycle
{
    public const CONFIRMATION_HOURS = 48;

    public static function record(Trip $trip, string $kind, ?Member $member = null): void
    {
        DB::table('ra_trip_events')->insert([
            'trip_id' => $trip->id, 'actor_id' => auth()->id(), 'member_id' => $member?->id,
            'kind' => $kind, 'created_at' => now(),
        ]);
    }

    public function start(Trip $trip): void
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            Gate::authorize('manage', $t);
            abort_if($t->state() !== 'active' || $t->started_at || $t->departureTime()->isAfter($t->departureTime()->nowWithSameTz()->endOfDay()), 409);
            $t->forceFill(['status' => 'closed', 'started_at' => now()])->save();
            foreach ($t->members as $member) {
                if ($member->status === 'pending') {
                    $member->update(['status' => 'declined']);
                    TripEvents::emit($t, 'closed', $member->user_id, $member);
                } elseif ($member->status === 'accepted') {
                    TripEvents::emit($t, 'trip_started', $member->user_id, $member);
                }
            }
            self::record($t, 'started');
        });
    }

    public function arrive(Trip $trip): void
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            Gate::authorize('manage', $t);
            abort_if($t->state() !== 'active' || ! $t->started_at || $t->arrival_requested_at, 409);
            $t->forceFill(['arrival_requested_at' => now(), 'confirmation_deadline_at' => now()->addHours(self::CONFIRMATION_HOURS)])->save();
            self::record($t, 'arrival_requested');
            if ($t->accepted()->isEmpty()) {
                $this->finish($t, 'solo');

                return;
            }
            foreach ($t->accepted() as $member) {
                TripEvents::emit($t, 'arrival_requested', $member->user_id, $member);
            }
        });
    }

    public function respond(Trip $trip, string $decision, ?string $reason): void
    {
        DB::transaction(function () use ($trip, $decision, $reason) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            $member = $t->members()->where('status', 'accepted')->where('user_id', auth()->id())->first();
            abort_unless($member, 403);
            abort_if($t->state() !== 'active' || ! $t->arrival_requested_at || ! $member->arrivalPending(), 409);
            if ($decision === 'confirmed') {
                $member->forceFill(['arrival_confirmed_at' => now()])->save();
                self::record($t, 'arrival_confirmed', $member);
                TripEvents::emit($t, 'arrival_confirmed', $t->user_id, $member);
            } else {
                $member->forceFill(['arrival_disputed_at' => now(), 'arrival_dispute_reason' => $reason])->save();
                self::record($t, 'arrival_disputed', $member);
                TripEvents::emit($t, 'arrival_disputed', $t->user_id, $member);
            }
            $this->finishIfReady($t);
        });
    }

    public function resolve(Trip $trip, int $memberId, string $decision): void
    {
        DB::transaction(function () use ($trip, $memberId, $decision) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            abort_if($t->state() !== 'active' || ! $t->arrival_requested_at, 409);
            $member = $t->members()->where('status', 'accepted')->findOrFail($memberId);
            abort_if(! $member->arrival_disputed_at || $member->arrival_resolved_at, 409);
            abort_if($t->user_id == auth()->id() || $t->accepted()->contains('user_id', auth()->id()), 403);
            $member->forceFill([
                'arrival_resolution' => $decision, 'arrival_resolved_at' => now(), 'arrival_resolved_by' => auth()->id(),
                'arrival_confirmed_at' => $decision === 'confirmed' ? now() : null,
            ])->save();
            self::record($t, 'arrival_'.$decision, $member);
            StaffAudit::record('arrival_resolved', 'trip', $t->id, ['member_id' => $member->id, 'decision' => $decision]);
            TripEvents::emit($t, 'arrival_resolved', $member->user_id, $member);
            TripEvents::emit($t, 'arrival_resolved', $t->user_id, $member);
            $this->finishIfReady($t);
        });
    }

    private function finishIfReady(Trip $trip): void
    {
        $trip->load('members');
        if ($trip->accepted()->every(fn ($m) => $m->arrival_confirmed_at || $m->arrival_resolved_at)) {
            $this->finish($trip, $trip->accepted()->contains(fn ($m) => $m->arrival_resolved_at !== null) ? 'moderated' : 'confirmed');
        }
    }

    private function finish(Trip $trip, string $method): void
    {
        $trip->forceFill(['completed_at' => now(), 'completion_method' => $method, 'status' => 'closed'])->save();
        self::record($trip, 'completed_'.$method);
        TripEvents::emit($trip, 'trip_completed', $trip->user_id);
        foreach ($trip->accepted() as $member) {
            TripEvents::emit($trip, 'trip_completed', $member->user_id, $member);
        }
    }

    public function monitor(): void
    {
        Trip::whereNull('cancelled_at')->whereNull('completed_at')->whereNull('arrival_requested_at')
            ->where(function ($q) {
                $q->where(fn ($p) => $p->where('status','open')->whereNot(fn ($a) => $a->upcoming()))
                  ->orWhere(fn ($p) => $p->whereNotNull('started_at')->whereNull('overdue_notice_at')
                    ->where('expected_utc','<=',now('UTC')->subHours(2)));
            })->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::transaction(function () use ($row) {
                        $trip = Trip::lockForUpdate()->find($row->id);
                        if (!$trip || $trip->state() !== 'active' || $trip->arrival_requested_at) {
                            return;
                        }
                        if ($trip->status === 'open' && !$trip->isUpcoming()) {
                            $trip->update(['status'=>'closed']);
                            foreach ($trip->members()->where('status','pending')->get() as $m) {
                                $m->update(['status'=>'declined']);
                                TripEvents::emit($trip,'closed',$m->user_id,$m);
                            }
                            TripEvents::emit($trip,'depart_due',$trip->user_id);
                            self::record($trip,'recruitment_expired');
                        } elseif ($trip->started_at && !$trip->overdue_notice_at && $trip->started_at->lte(now()->subHours(2))) {
                            $trip->forceFill(['overdue_notice_at'=>now()])->save();
                            TripEvents::emit($trip,'late_arrival',$trip->user_id);
                            self::record($trip,'late_arrival');
                        }
                    });
                }
            });
    }

    public function notifyDriver(Trip $trip): void
    {
        DB::transaction(function () use ($trip) {
            $t = Trip::lockForUpdate()->findOrFail($trip->id);
            $m = $t->accepted()->firstWhere('user_id',auth()->id());
            abort_unless($m,403);
            abort_if(!$t->started_at || $t->state() !== 'active' || $t->arrival_requested_at || $t->passenger_notice_at,409);
            $t->forceFill(['passenger_notice_at'=>now()])->save();
            self::record($t,'passenger_arrived',$m);
            TripEvents::emit($t,'passenger_arrived',$t->user_id,$m);
        });
    }

    public function remindPending(): void
    {
        Trip::whereNull('completed_at')->whereNull('cancelled_at')->whereNull('arrival_reminded_at')
            ->whereNotNull('arrival_requested_at')->where('arrival_requested_at', '<=', now()->subHours(24))
            ->where('confirmation_deadline_at', '>', now())->chunkById(100, function ($trips) {
                foreach ($trips as $trip) {
                    DB::transaction(function () use ($trip) {
                        $t = Trip::lockForUpdate()->find($trip->id);
                        if (! $t || $t->state() !== 'active' || $t->arrival_reminded_at || ! $t->confirmation_deadline_at?->isFuture()) {
                            return;
                        }
                        foreach ($t->accepted()->filter(fn ($m) => $m->arrivalPending()) as $member) {
                            TripEvents::emit($t, 'arrival_reminder', $member->user_id, $member);
                        }
                        $t->forceFill(['arrival_reminded_at' => now()])->save();
                    });
                }
            });
    }

    public function finalizeExpired(): int
    {
        $count = 0;
        Trip::whereNull('completed_at')->whereNull('cancelled_at')->whereNotNull('arrival_requested_at')
            ->where('confirmation_deadline_at', '<=', now())->chunkById(100, function ($trips) use (&$count) {
                foreach ($trips as $trip) {
                    $count += (int) DB::transaction(function () use ($trip) {
                        $t = Trip::lockForUpdate()->find($trip->id);
                        if (! $t || $t->state() !== 'active' || ! $t->confirmation_deadline_at || $t->confirmation_deadline_at->isFuture()
                            || $t->phase() === 'disputed' || DB::table('ra_distress')->where('trip_id', $t->id)->whereNull('resolved_at')->exists()) {
                            return false;
                        }
                        $this->finish($t, 'timeout');

                        return true;
                    });
                }
            });

        return $count;
    }
}

