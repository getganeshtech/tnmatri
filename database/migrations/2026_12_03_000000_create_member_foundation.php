<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('otp_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('brand_id')->constrained();
            $table->string('email', 190);
            $table->char('digest', 64);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('brand_id')->constrained();
            $table->foreignId('user_id')->unique();
            $table->foreign(['user_id', 'brand_id'])->references(['id', 'brand_id'])->on('users')->cascadeOnDelete();
            $table->string('status', 20)->default('draft');
            $table->unsignedTinyInteger('next_step')->default(1);
            $table->longText('answers');
            $table->boolean('discoverable')->default(false);
            $table->string('display_name', 50)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('education', 100)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->index(['brand_id', 'status', 'discoverable', 'city', 'id'], 'profiles_discovery');
        });

        Schema::create('blocked_users', function (Blueprint $table) {
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['blocker_id', 'blocked_id']);
            $table->index(['blocked_id', 'blocker_id']);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_users');
        Schema::dropIfExists('profiles');
        Schema::dropIfExists('otp_requests');
        Schema::dropIfExists('personal_access_tokens');
    }
};
