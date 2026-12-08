<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->timestamp('reviewed_at')->nullable();
            $table->string('restricted_from', 20)->nullable();
            $table->string('deleted_from', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn(['reviewed_at', 'restricted_from', 'deleted_from']);
        });
    }
};
