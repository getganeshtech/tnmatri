<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', fn (Blueprint $table) => $table->unsignedInteger('astrology_fee_minor')->nullable());
        Schema::create('astrology_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->longText('birth_details');
            $table->longText('report')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('astrology_requests');
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn('astrology_fee_minor'));
    }
};
