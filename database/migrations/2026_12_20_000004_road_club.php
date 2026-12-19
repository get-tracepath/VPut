<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_identities', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->string('phone_key', 64)->nullable()->unique();
            $t->text('phone')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->string('verified_email')->nullable();
            $t->date('birthday')->nullable();
            $t->string('gender', 24)->nullable();
            $t->string('photo')->nullable();
            $t->text('contact')->nullable();
            $t->boolean('events')->default(true);
            $t->boolean('reviews')->default(true);
            foreach (['passport', 'license'] as $k) {
                $t->string($k, 16)->default('none');
            }
            $t->timestamps();
        });
        foreach (['blocks', 'reports'] as $name) {
            Schema::create('ra_'.$name, function (Blueprint $t) use ($name) {
                $t->id();
                foreach (['user_id', 'target_id'] as $k) {
                    $t->foreignId($k)->constrained('users')->cascadeOnDelete();
                }
                if ($name === 'reports') {
                    $t->text('reason');
                    $t->timestamp('resolved_at')->nullable();
                } else {
                    $t->unique(['user_id', 'target_id']);
                }
                $t->timestamps();
            });
        }
        Schema::table('ra_trips', function (Blueprint $t) {
            $t->json('conditions')->nullable();
            $t->string('leave_time', 5)->nullable();
            $t->string('driver_note', 500)->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->boolean('crosses')->nullable();
        });
        Schema::table('ra_members', fn (Blueprint $t) => $t->string('passenger_note', 350)->nullable());
    }

    public function down(): void
    {
        Schema::table('ra_members', fn (Blueprint $t) => $t->dropColumn('passenger_note'));
        Schema::table('ra_trips', fn (Blueprint $t) => $t->dropColumn(['conditions', 'leave_time', 'driver_note', 'cancelled_at', 'crosses']));
        foreach (['blocks', 'reports', 'identities'] as $name) {
            Schema::dropIfExists('ra_'.$name);
        }
    }
};
