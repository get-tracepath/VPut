<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ra_cars', function (Blueprint $t) {
            $t->string('body_type', 16)->nullable();
            $t->string('image_path')->nullable();
        });
        Schema::table('ra_trips', fn (Blueprint $t) => $t->json('navigation')->nullable());
    }

    public function down(): void
    {
        Schema::table('ra_trips', fn (Blueprint $t) => $t->dropColumn('navigation'));
        Schema::table('ra_cars', fn (Blueprint $t) => $t->dropColumn(['body_type', 'image_path']));
    }
};
