<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_packages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained();
            $table->string('kind', 20);
            $table->string('slug', 40);
            $table->string('name', 100);
            $table->unsignedInteger('amount_minor');
            $table->unsignedInteger('duration_hours');
            $table->unsignedInteger('contact_credits')->default(0);
            $table->unsignedInteger('boost_credits')->default(0);
            $table->string('description', 255)->nullable();
            $table->boolean('available')->default(false);
            $table->timestamps();
            $table->unique(['brand_id', 'kind', 'slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_packages');
    }
};
