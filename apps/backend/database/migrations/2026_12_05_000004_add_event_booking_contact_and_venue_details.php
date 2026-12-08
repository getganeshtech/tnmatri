<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_bookings', function (Blueprint $table) {
            $table->string('venue_status', 20)->nullable();
            $table->text('alternate_phone')->nullable();
            $table->text('contact_address')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_bookings', function (Blueprint $table) {
            $table->dropColumn(['venue_status', 'alternate_phone', 'contact_address']);
        });
    }
};
