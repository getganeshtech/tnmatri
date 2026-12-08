<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->timestamp('search_listing_opted_in_at')->nullable();
            $table->index(['brand_id', 'status', 'discoverable', 'search_listing_opted_in_at'], 'profiles_search_listing_index');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropIndex('profiles_search_listing_index');
            $table->dropColumn('search_listing_opted_in_at');
        });
    }
};
