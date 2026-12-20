<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_api_usage', function (Blueprint $table) {
            $table->date('day');
            $table->string('service', 30);
            $table->unsignedBigInteger('requests')->default(0);
            $table->unsignedBigInteger('tokens')->default(0);
            $table->primary(['day', 'service']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ra_api_usage');
    }
};
