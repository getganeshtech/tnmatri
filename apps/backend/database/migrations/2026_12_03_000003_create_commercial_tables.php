<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_users', function (Blueprint $table) {
            $table->string('role', 20)->default('moderator');
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('brand_id')->constrained();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('client_id');
            $table->string('kind', 20);
            $table->string('product_slug', 40);
            $table->unsignedInteger('product_version');
            $table->string('product_name', 100);
            $table->unsignedInteger('amount_minor');
            $table->char('currency', 3);
            $table->unsignedInteger('duration_hours');
            $table->unsignedInteger('contact_credits')->default(0);
            $table->unsignedInteger('boost_credits')->default(0);
            $table->string('method', 20);
            $table->string('status', 20)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_id']);
            $table->index(['brand_id', 'status', 'created_at']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->longText('reference');
            $table->char('reference_digest', 64)->unique();
            $table->foreignId('reviewer_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('contact_remaining');
            $table->unsignedInteger('boost_remaining');
            $table->timestamps();
            $table->index(['user_id', 'starts_at', 'ends_at']);
        });

        Schema::create('boost_orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('order_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->uuid('client_id')->nullable();
            $table->unsignedInteger('duration_hours');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_id']);
            $table->index(['user_id', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boost_orders');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('orders');
        Schema::table('staff_users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
