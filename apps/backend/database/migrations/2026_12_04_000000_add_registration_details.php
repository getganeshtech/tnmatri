<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_requests', function (Blueprint $table) {
            $table->text('registration_details')->nullable();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->text('mobile')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('mobile');
        });
        Schema::table('otp_requests', function (Blueprint $table) {
            $table->dropColumn('registration_details');
        });
    }
};
