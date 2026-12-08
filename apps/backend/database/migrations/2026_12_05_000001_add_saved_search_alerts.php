<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->timestamp('discoverable_since')->nullable();
            $table->index(['brand_id', 'status', 'discoverable', 'discoverable_since'], 'profiles_recent_discovery');
        });
        DB::table('profiles')->where('status', 'approved')->where('discoverable', true)
            ->update(['discoverable_since' => DB::raw('updated_at')]);
        Schema::table('saved_searches', function (Blueprint $table) {
            $table->timestamp('alerts_since')->nullable();
        });
        Schema::create('saved_search_alert_matches', function (Blueprint $table) {
            $table->foreignId('saved_search_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_id')->constrained()->cascadeOnDelete();
            $table->primary(['saved_search_id', 'profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_search_alert_matches');
        Schema::table('saved_searches', fn (Blueprint $table) => $table->dropColumn('alerts_since'));
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex('profiles_recent_discovery');
            $table->dropColumn('discoverable_since');
        });
    }
};
