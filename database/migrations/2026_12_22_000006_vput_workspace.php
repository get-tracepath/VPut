<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_profiles', function (Blueprint $t) {
            $t->timestamp('suspended_at')->nullable()->index();
            $t->boolean('preferences_saved')->nullable();
        });
        Schema::create('ra_distress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('trip_id')->nullable()->constrained('ra_trips')->nullOnDelete();
            $t->timestamp('resolved_at')->nullable()->index();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_distress');
        Schema::table('ra_profiles', function (Blueprint $t) {
            $t->dropIndex(['suspended_at']);
            $t->dropColumn(['suspended_at', 'preferences_saved']);
        });
    }
};
