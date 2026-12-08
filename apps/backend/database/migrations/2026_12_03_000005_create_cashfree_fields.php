<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('gateway_mode', 20)->nullable();
            $table->string('gateway_order_id', 80)->nullable();
            $table->text('gateway_phone')->nullable();
        });
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('provider', 30);
            $table->char('event_digest', 64)->unique();
            $table->timestamp('processed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['gateway_mode', 'gateway_order_id', 'gateway_phone']);
        });
    }
};
