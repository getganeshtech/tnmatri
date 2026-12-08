<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_subscriptions', function (Blueprint $table) {
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('email', 190);
            $table->timestamp('subscribed_at');
            $table->primary(['brand_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_subscriptions');
    }
};
