<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->boolean('contact_sharing')->default(false);
        });
        Schema::create('contact_unlocks', function (Blueprint $table) {
            $table->foreignId('viewer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained()->restrictOnDelete();
            $table->primary(['viewer_id', 'recipient_id', 'subscription_id'], 'contact_unlocks_primary');
            $table->timestamp('created_at');
        });
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('brand_id')->constrained();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 30);
            $table->text('subject');
            $table->text('body');
            $table->text('reply')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('staff_user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->index(['brand_id', 'status', 'id']);
        });
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('brand_id')->constrained();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('profiles')->cascadeOnDelete();
            $table->string('reason', 30);
            $table->text('details')->nullable();
            $table->text('outcome')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('staff_user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->unique(['reporter_id', 'subject_id', 'reason']);
            $table->index(['brand_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('contact_unlocks');
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('contact_sharing');
        });
    }
};
