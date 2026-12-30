<?php

use App\RoadAI\Services\TripSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EVENTS = [
        'started_at', 'arrival_requested_at', 'arrival_reminded_at',
        'confirmation_deadline_at', 'cancelled_at', 'completed_at',
    ];

    private function convertEvents(object $row, string $from, string $to): array
    {
        $values = [];
        foreach (self::EVENTS as $field) {
            if ($row->$field !== null) {
                $values[$field] = CarbonImmutable::parse($row->$field, $from)->setTimezone($to)->toDateTimeString();
            }
        }

        return $values;
    }

    public function up(): void
    {
        Schema::table('ra_members', function (Blueprint $t) {
            $t->unsignedTinyInteger('seats')->default(1);
            $t->index(['user_id', 'status', 'trip_id']);
        });
        $zone = config('app.timezone');
        Schema::table('ra_trips', function (Blueprint $t) use ($zone) {
            $t->unsignedTinyInteger('capacity')->default(5);
            $t->string('departure_zone', 64)->default($zone);
            $t->dateTime('departure_utc')->nullable();
            $t->dateTime('arrival_utc')->nullable();
            $t->dateTime('departure_day_end_utc')->nullable();
            $t->index(['user_id', 'departure_utc']);
            $t->index(['status', 'departure_utc']);
        });
        DB::table('ra_trips')->select(['id', 'departure', 'leave_time', 'minutes', ...self::EVENTS])
            ->chunkById(250, function ($rows) use ($zone) {
                foreach ($rows as $row) {
                    DB::table('ra_trips')->where('id', $row->id)->update(
                        TripSchedule::interval($row->departure, $row->leave_time, $zone, $row->minutes)
                        + $this->convertEvents($row, $zone, 'UTC')
                    );
                }
            });
    }

    public function down(): void
    {
        DB::table('ra_trips')->select(['id', ...self::EVENTS])->chunkById(250, function ($rows) {
            foreach ($rows as $row) {
                $values = $this->convertEvents($row, 'UTC', config('app.timezone'));
                if ($values) {
                    DB::table('ra_trips')->where('id', $row->id)->update($values);
                }
            }
        });
        Schema::table('ra_trips', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'departure_utc']);
            $t->dropIndex(['status', 'departure_utc']);
            $t->dropColumn(['capacity', 'departure_zone', 'departure_utc', 'arrival_utc', 'departure_day_end_utc']);
        });
        Schema::table('ra_members', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'status', 'trip_id']);
            $t->dropColumn('seats');
        });
    }
};
