<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_trips', function (Blueprint $t) {
            $t->timestamp('started_at')->nullable();
            $t->timestamp('arrival_requested_at')->nullable();
            $t->timestamp('confirmation_deadline_at')->nullable();
            $t->timestamp('arrival_reminded_at')->nullable();
            $t->string('completion_method', 16)->nullable();
            $t->index(['completed_at', 'cancelled_at', 'confirmation_deadline_at'], 'ra_trips_arrival_deadline');
        });
        Schema::table('ra_members', function (Blueprint $t) {
            $t->timestamp('arrival_confirmed_at')->nullable();
            $t->timestamp('arrival_disputed_at')->nullable();
            $t->text('arrival_dispute_reason')->nullable();
            $t->string('arrival_resolution', 16)->nullable();
            $t->timestamp('arrival_resolved_at')->nullable();
            $t->foreignId('arrival_resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['arrival_resolved_at', 'arrival_disputed_at'], 'ra_members_arrival_disputes');
        });
        Schema::table('ra_reviews', fn (Blueprint $t) => $t->json('tags')->nullable());
        Schema::create('ra_trip_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained('ra_trips')->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('ra_members')->nullOnDelete();
            $t->string('kind', 32);
            $t->timestamp('created_at');
            $t->index(['trip_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_trip_events');
        Schema::table('ra_reviews', fn (Blueprint $t) => $t->dropColumn('tags'));
        Schema::table('ra_members', function (Blueprint $t) {
            $t->dropConstrainedForeignId('arrival_resolved_by');
            $t->dropIndex('ra_members_arrival_disputes');
            $t->dropColumn(['arrival_confirmed_at', 'arrival_disputed_at', 'arrival_dispute_reason', 'arrival_resolution', 'arrival_resolved_at']);
        });
        Schema::table('ra_trips', function (Blueprint $t) {
            $t->dropIndex('ra_trips_arrival_deadline');
            $t->dropColumn(['started_at', 'arrival_requested_at', 'confirmation_deadline_at', 'arrival_reminded_at', 'completion_method']);
        });
    }
};
