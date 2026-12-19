<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ra_profiles', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->enum('role', ['user', 'admin'])->default('user');
            $t->json('interests')->nullable();
            $t->string('pace')->default('Комфортный');
            $t->unsignedInteger('budget')->default(15000);
            $t->string('lodging')->default('Отель');
            $t->boolean('accessible')->default(false);
            $t->string('city')->default('Тюмень');
            $t->text('bio')->nullable();
            $t->timestamps();
        });
        Schema::create('ra_cars', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('model');
            $t->string('fuel');
            $t->decimal('consumption', 5, 2);
            $t->timestamps();
            $t->index('user_id');
        });
        Schema::create('ra_trips', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('car_id')->nullable()->constrained('ra_cars')->nullOnDelete();
            $t->string('vehicle');
            $t->string('fuel');
            $t->unsignedInteger('meters');
            $t->unsignedInteger('minutes');
            $t->string('source');
            $t->date('departure');
            $t->unsignedSmallInteger('crew');
            $t->unsignedSmallInteger('seats')->default(0);
            $t->enum('status', ['private', 'open', 'closed'])->default('private');
            $t->string('share', 64)->nullable()->unique();
            $t->timestamps();
            $t->index(['status', 'departure']);
            $t->index(['user_id', 'id']);
        });
        Schema::create('ra_points', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained('ra_trips')->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->string('name');
            $t->decimal('lat', 9, 6);
            $t->decimal('lon', 9, 6);
            $t->unique(['trip_id', 'position']);
        });
        Schema::create('ra_estimates', function (Blueprint $t) {
            $t->foreignId('trip_id')->primary()->constrained('ra_trips')->cascadeOnDelete();
            $t->decimal('consumption', 5, 2);
            $t->decimal('factor', 4, 2);
            foreach (['days', 'nights', 'rooms'] as $field) {
                $t->unsignedSmallInteger($field);
            }
            foreach (['price', 'night', 'food', 'toll', 'extra'] as $field) {
                $t->unsignedBigInteger($field);
            }
        });
        Schema::create('ra_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained('ra_trips')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->enum('status', ['pending', 'accepted', 'declined']);
            $t->timestamps();
            $t->unique(['trip_id', 'user_id']);
            $t->index('user_id');
        });
        Schema::create('ra_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained('ra_trips')->cascadeOnDelete();
            foreach (['author_id', 'target_id'] as $key) {
                $t->foreignId($key)->constrained('users')->cascadeOnDelete();
            }
            $t->unsignedSmallInteger('rating');
            $t->text('comment');
            $t->timestamps();
            $t->unique(['trip_id', 'author_id', 'target_id']);
            $t->index('target_id');
        });
    }

    public function down(): void
    {
        foreach (['reviews', 'members', 'estimates', 'points', 'trips', 'cars', 'profiles'] as $name) {
            Schema::dropIfExists('ra_'.$name);
        }
    }
};
