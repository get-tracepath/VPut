<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_cars',function (Blueprint $t) {
            $t->decimal('tank_capacity',6,2)->nullable();
            $t->decimal('fuel_reserve',6,2)->nullable();
            $t->unsignedTinyInteger('passenger_capacity')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ra_cars',fn (Blueprint $t)=>$t->dropColumn(['tank_capacity','fuel_reserve','passenger_capacity']));
    }
};
