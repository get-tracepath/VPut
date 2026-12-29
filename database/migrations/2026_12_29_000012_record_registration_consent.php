<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('personal_data_consent_at')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('legal_version', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['personal_data_consent_at', 'terms_accepted_at', 'legal_version']);
        });
    }
};
