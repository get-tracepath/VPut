<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ra_trips',fn (Blueprint $t)=>$t->boolean('by_distance')->default(false));
        Schema::table('ra_points',fn (Blueprint $t)=>$t->unsignedInteger('route_ppm')->nullable());
    }

    public function down(): void
    {
        Schema::table('ra_trips',fn (Blueprint $t)=>$t->dropColumn('by_distance'));
        Schema::table('ra_points',fn (Blueprint $t)=>$t->dropColumn('route_ppm'));
    }
};
