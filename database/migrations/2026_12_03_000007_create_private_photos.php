<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_photos', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('brand_id')->constrained();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('visibility', 20);
            $table->string('status', 20);
            $table->timestamps();
            $table->index(['brand_id', 'status', 'id']);
            $table->index(['user_id', 'visibility', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_photos');
    }
};
