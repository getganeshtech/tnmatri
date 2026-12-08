<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['boost_impressions', 'boost_clicks'] as $metric) {
            Schema::create($metric, function (Blueprint $table) {
                $table->foreignId('boost_order_id')->constrained()->cascadeOnDelete();
                $table->foreignId('viewer_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('created_at');
                $table->primary(['boost_order_id', 'viewer_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('boost_clicks');
        Schema::dropIfExists('boost_impressions');
    }
};
