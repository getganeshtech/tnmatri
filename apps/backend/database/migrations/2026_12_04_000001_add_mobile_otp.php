<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('otp_requests', fn (Blueprint $table) => $table->char('sms_digest', 64)->nullable());
        Schema::table('users', fn (Blueprint $table) => $table->timestamp('mobile_verified_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('mobile_verified_at'));
        Schema::table('otp_requests', fn (Blueprint $table) => $table->dropColumn('sms_digest'));
    }
};
