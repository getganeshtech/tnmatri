<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_channels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained();
            $table->string('name');
            $table->string('transport');
            $table->string('category');
            $table->string('from_address');
            $table->longText('credentials');
            $table->boolean('enabled')->default(false);
            $table->timestamps();
            $table->unique(['brand_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_channels');
    }
};
