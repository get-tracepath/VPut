<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_inbox', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('trip_id')->constrained('ra_trips')->cascadeOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('ra_members')->cascadeOnDelete();
            $t->string('kind', 24);
            $t->text('body')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'read_at', 'id']);
            $t->index(['member_id', 'kind', 'id']);
            $t->index(['user_id', 'kind', 'read_at']);
        });

        // Include pending requests made before this update, even if the driver already saw the old badge.
        DB::table('ra_inbox')->insertUsing(
            ['user_id', 'sender_id', 'trip_id', 'member_id', 'kind', 'created_at', 'updated_at'],
            DB::table('ra_members as m')->join('ra_trips as t', 't.id', '=', 'm.trip_id')
                ->where('m.status', 'pending')->where('t.status', 'open')->whereDate('t.departure', '>=', today())
                ->select('t.user_id', 'm.user_id', 'm.trip_id', 'm.id', DB::raw("'request'"), 'm.created_at', 'm.updated_at')
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_inbox');
    }
};
