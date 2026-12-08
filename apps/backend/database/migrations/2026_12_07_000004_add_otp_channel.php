<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_requests', function (Blueprint $table) {
            $table->string('channel', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('otp_requests', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
    }
};
