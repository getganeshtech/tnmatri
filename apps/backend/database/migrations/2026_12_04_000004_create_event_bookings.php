<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->ulid('public_id')->unique();
            $table->uuid('client_id');
            $table->string('kind', 20);
            $table->date('event_date')->nullable();
            $table->string('city', 80);
            $table->text('venue')->nullable();
            $table->unsignedSmallInteger('guest_count')->nullable();
            $table->unsignedInteger('budget_rupees')->nullable();
            $table->json('services');
            $table->text('contact_name');
            $table->text('contact_phone');
            $table->text('contact_email')->nullable();
            $table->text('request_notes')->nullable();
            $table->string('status', 20)->default('new');
            $table->unsignedInteger('quote_rupees')->nullable();
            $table->text('quote_notes')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamps();
            $table->unique(['brand_id', 'client_id']);
            $table->index(['brand_id', 'status', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_bookings');
    }
};
