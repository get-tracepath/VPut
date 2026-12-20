<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_members', function (Blueprint $table) {
            $table->timestamp('withdrawn_at')->nullable();
        });
        Schema::table('ra_trips', function (Blueprint $table) {
            $table->uuid('request_id')->nullable();
            $table->string('request_hash', 64)->nullable();
            $table->unique(['user_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::table('ra_trips', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'request_id']);
            $table->dropColumn(['request_id', 'request_hash']);
        });
        Schema::table('ra_members', function (Blueprint $table) {
            $table->dropColumn('withdrawn_at');
        });
    }
};
