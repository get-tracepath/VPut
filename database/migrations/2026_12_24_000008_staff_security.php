<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_staff_totp', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->text('secret');
            $table->unsignedBigInteger('last_counter')->nullable();
            $table->uuid('version');
            $table->timestamps();
        });
        Schema::create('ra_staff_audit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 50);
            $table->string('target_type', 30);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('context');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_staff_audit');
        Schema::dropIfExists('ra_staff_totp');
    }
};
