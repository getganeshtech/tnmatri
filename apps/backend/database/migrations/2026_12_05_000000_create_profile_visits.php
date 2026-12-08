<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->boolean('share_visits')->default(false);
        });
        Schema::create('profile_views', function (Blueprint $table) {
            $table->foreignId('viewer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('viewed_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('visited_at')->index();
            $table->primary(['viewer_id', 'viewed_id']);
            $table->index(['viewed_id', 'visited_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_views');
        Schema::table('profiles', fn (Blueprint $table) => $table->dropColumn('share_visits'));
    }
};
