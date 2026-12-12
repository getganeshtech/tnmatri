<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mail_channel_categories', function (Blueprint $table): void {
            $table->foreignId('mail_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('category', 24);
            $table->unique(['brand_id', 'category']);
            $table->index('mail_channel_id');
        });

        DB::table('mail_channel_categories')->insertUsing(['mail_channel_id', 'brand_id', 'category'],
            DB::table('mail_channels')->select('id', 'brand_id', 'category'));
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_channel_categories');
    }
};
