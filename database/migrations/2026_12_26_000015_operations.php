<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_reports',function (Blueprint $t) {
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('urgent')->default(false);
            $t->string('outcome',32)->nullable();
        });
        Schema::create('ra_metrics',function (Blueprint $t) {
            $t->date('day');
            $t->string('operation',32);
            $t->unsignedBigInteger('calls')->default(0);
            $t->unsignedBigInteger('errors')->default(0);
            $t->unsignedBigInteger('elapsed_ms')->default(0);
            $t->primary(['day','operation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_metrics');
        Schema::table('ra_reports',function (Blueprint $t) {
            $t->dropConstrainedForeignId('assigned_to');
            $t->dropColumn(['urgent','outcome']);
        });
    }
};
