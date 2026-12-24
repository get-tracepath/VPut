<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_trips', function (Blueprint $t) {
            $t->unsignedInteger('seat_price')->nullable();
            $t->string('departure_timezone', 64)->nullable();
            $t->string('arrival_timezone', 64)->nullable();
            $t->dateTime('depart_utc')->nullable();
            $t->dateTime('expected_utc')->nullable();
            $t->dateTime('overdue_notice_at')->nullable();
            $t->dateTime('passenger_notice_at')->nullable();
            $t->index(['status','depart_utc']);
        });
        Schema::table('ra_members', function (Blueprint $t) {
            $t->unsignedTinyInteger('seats_count')->default(1);
            $t->unsignedBigInteger('agreed_price')->nullable();
            $t->unsignedTinyInteger('pickup')->default(0);
            $t->unsignedTinyInteger('dropoff')->default(255);
            $t->index(['trip_id','status','pickup','dropoff']);
        });
    }

    public function down(): void
    {
        Schema::table('ra_members', function (Blueprint $t) {
            $t->dropIndex(['trip_id','status','pickup','dropoff']);
            $t->dropColumn(['seats_count','agreed_price','pickup','dropoff']);
        });
        Schema::table('ra_trips', function (Blueprint $t) {
            $t->dropIndex(['status','depart_utc']);
            $t->dropColumn(['seat_price','departure_timezone','arrival_timezone','depart_utc','expected_utc','overdue_notice_at','passenger_notice_at']);
        });
    }
};
