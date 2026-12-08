<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hero_banners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('preset')->nullable();
            $table->string('image_path')->nullable();
            $table->string('title', 90);
            $table->string('description', 170)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['brand_id', 'preset']);
            $table->index(['brand_id', 'active', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hero_banners');
    }
};
