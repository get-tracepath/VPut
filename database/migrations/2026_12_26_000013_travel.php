<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ra_saved', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind',16);
            $t->string('fingerprint',64);
            $t->text('payload');
            $t->unsignedBigInteger('cursor')->default(0);
            $t->unique(['user_id','kind','fingerprint']);
        });
        Schema::create('ra_publications',function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->unique()->constrained('ra_trips')->cascadeOnDelete();
        });
        Schema::create('ra_proposals',function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained('ra_trips')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind',20);
            $t->text('body');
            $t->unsignedInteger('amount')->nullable();
            $t->string('state',16)->default('pending');
            $t->timestamps();
        });
        Schema::create('ra_votes',function (Blueprint $t) {
            $t->foreignId('proposal_id')->constrained('ra_proposals')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['proposal_id','user_id']);
        });
    }

    public function down(): void
    {
        foreach (['ra_votes','ra_proposals','ra_publications','ra_saved'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
