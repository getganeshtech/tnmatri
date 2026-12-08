<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('brand_id')->constrained();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('status', 20)->default('new');
            $table->timestamp('consent_at')->nullable();
            $table->timestamps();
            $table->index(['brand_id', 'status', 'id']);
        });
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_user_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->text('note');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamps();
        });
        Schema::create('curated_profiles', function (Blueprint $table) {
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('staff_user_id')->constrained()->restrictOnDelete();
            $table->primary(['lead_id', 'profile_id']);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curated_profiles');
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('leads');
    }
};
