<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('payment_mode', 20)->nullable();
            $table->text('transaction_number')->nullable();
            $table->date('transaction_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn([
            'payment_mode', 'transaction_number', 'transaction_date',
        ]));
    }
};
